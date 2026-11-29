<?php

namespace App\Services\Voice;

use App\Enums\LeadActivityType;
use App\Enums\LeadStatus;
use App\Enums\UsageMetric;
use App\Mail\OutreachEmail;
use App\Mail\VoiceFollowUpMail;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use App\Models\VoiceCallSession;
use App\Services\Billing\UsageMeter;
use App\Services\Mail\OutboundThreadRecorder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * What happens after a call. Each action is recorded on the session ("followups")
 * so repeated or reordered webhooks never act twice.
 *
 *  every call            -> the lead's timeline, stage, follow-up date and any email address heard
 *  asked for the preview -> the website link is emailed to them (if the agent allows it)
 *  every finished call   -> email to the person who started it, only if they switched these emails on
 *  opted_out / wrong_number / not_interested -> nothing is sent to the business
 */
class VoiceFollowUpService
{
    /** Outcomes where someone was actually spoken with. */
    private const SPOKE = ['interested', 'callback', 'not_interested', 'completed'];

    public function __construct(
        private readonly VoiceCallContext $context,
        private readonly VoiceAudit $audit,
        private readonly UsageMeter $usage,
        private readonly OutboundThreadRecorder $threads,
    ) {}

    /** The call was analysed: record it on the lead, send what they asked for and tell the owner. */
    public function run(VoiceCallSession $session): void
    {
        $this->updateLead($session);
        $this->sendPreview($session);
        $this->emailOwner($session);
    }

    /** Nobody spoke, so no analysis will follow. */
    public function unanswered(VoiceCallSession $session): void
    {
        $this->updateLead($session);
        $this->emailOwner($session);
    }

    private function updateLead(VoiceCallSession $session): void
    {
        $lead = $session->contact?->lead;
        $outcome = (string) $session->outcome;
        if (! $lead || $outcome === '') {
            return;
        }

        $this->once($session, 'lead', function () use ($session, $lead, $outcome) {
            $spoke = in_array($outcome, self::SPOKE, true) && (int) $session->duration_seconds > 0;
            $wantsPreview = (bool) data_get($session->analysis, 'wants_preview') && ! in_array($outcome, ['opted_out', 'wrong_number', 'not_interested'], true);
            $email = in_array($outcome, ['opted_out', 'wrong_number'], true) ? null : $this->heardEmail($session);
            $changes = [];

            if ($email !== null && blank($lead->email)) {
                $changes += ['email' => $email, 'email_lookup_empty' => false];
            }

            $open = [LeadStatus::New, LeadStatus::SiteGenerated, LeadStatus::Contacted];
            if (($outcome === 'interested' || $wantsPreview) && in_array($lead->status, $open, true)) {
                $changes['status'] = LeadStatus::Interested;
            } elseif ($spoke && in_array($lead->status, [LeadStatus::New, LeadStatus::SiteGenerated], true)) {
                $changes['status'] = LeadStatus::Contacted;
            }

            if ($spoke) {
                $changes['last_contacted_at'] = $session->ended_at ?? now();
                $due = match (true) {
                    $outcome === 'interested' || $wantsPreview => today(),
                    $outcome === 'callback' => today()->addDay(),
                    $outcome === 'completed' => today()->addDays((int) config('prospecting.follow_up_days_after_contact')),
                    default => null,
                };
                if ($due !== null) {
                    $changes['next_follow_up_at'] = $due;
                }
            }

            if ($changes !== []) {
                $lead->update($changes);
            }

            $lead->recordActivity(
                LeadActivityType::AiCall,
                Str::limit(trim('AI call: '.self::label($outcome).($session->summary ? '. '.$session->summary : '')), 240),
                [
                    'session_id' => $session->id,
                    'outcome' => $outcome,
                    'duration_seconds' => $session->duration_seconds,
                    'interest_score' => $session->interest_score,
                    'summary' => $session->summary,
                    'next_action' => data_get($session->analysis, 'next_action'),
                    'callback_time' => data_get($session->analysis, 'callback_time'),
                    'email' => $email,
                ],
                $session->ownerId(),
            );
        });
    }

    /** Email the website preview to a business that asked for it on the call. */
    private function sendPreview(VoiceCallSession $session): void
    {
        $lead = $session->contact?->lead?->fresh(['site', 'team']);
        if (! $lead || ! data_get($session->analysis, 'wants_preview') || ! $session->agent?->send_preview_email
            || in_array($session->outcome, ['opted_out', 'wrong_number', 'not_interested'], true)) {
            return;
        }

        $to = $this->heardEmail($session) ?? $lead->email;
        $url = $this->context->previewUrl($lead);
        if (blank($to) || $url === null) {
            $this->once($session, 'preview_missing', fn () => $this->audit->forSession(
                $session,
                'preview_not_sent',
                $url === null
                    ? "{$lead->name} asked to see the website, but none is built yet."
                    : "{$lead->name} asked for the preview, but no email address was captured.",
                ['lead_id' => $lead->id],
                'warning',
            ));

            return;
        }

        $this->once($session, 'preview_email', function () use ($session, $lead, $to, $url) {
            /** @var Team $team */
            $team = $lead->team;
            $owner = $team->owner();
            $senderName = (string) (($session->agent->business_name ?? null) ?: $team->brand()['name']);
            $replyTo = $team->contactEmail() ?? ($owner instanceof User ? $owner->email : null);
            if ($replyTo === null) {
                return;
            }

            $this->usage->consume($team, UsageMetric::Emails);

            $subject = "Your website preview from {$senderName}";
            $body = "Hi {$lead->name},\n\nThanks for taking our call. Here is the website preview we mentioned:\n\n{$url}\n\nJust reply to this email with any questions or changes you would like.\n\n{$senderName}";
            $messageId = $this->threads->generateMessageId();
            $this->threads->record($lead, $subject, $messageId);

            Mail::to($to)->queue(new OutreachEmail($subject, $body, $senderName, $replyTo, $messageId));
            // Only now: the claim above exists even when sending fails.
            $this->once($session, 'preview_sent', fn () => null);

            $lead->recordActivity(LeadActivityType::EmailSent, "Email sent: {$subject}", ['subject' => $subject, 'body' => $body], $session->ownerId());
            $this->audit->forSession($session, 'preview_sent', "Website preview emailed to {$lead->name}", ['lead_id' => $lead->id]);
        });
    }

    /** One email to the owner per finished call, only if they switched these emails on. */
    public function emailOwner(VoiceCallSession $session): void
    {
        $outcome = (string) $session->outcome;
        $owner = User::query()->find($session->ownerId());
        $team = Team::query()->find($session->team_id);
        if ($outcome === '' || ! $team || ! $owner?->ai_call_emails || blank($owner->email)) {
            return;
        }

        $closed = in_array($outcome, ['opted_out', 'wrong_number'], true);
        $who = $session->contact?->name ?: $session->to_number;

        $this->once($session, 'owner_alert', fn () => Mail::to($owner->email)->send(new VoiceFollowUpMail(
            'AI call: '.self::label($outcome).' ('.$who.')',
            'Hi '.($owner->name ?: 'there').',',
            array_values(array_filter([
                'Business: '.$who.' ('.$session->to_number.')',
                $session->interest_score !== null ? 'Interest score: '.$session->interest_score.'/100' : null,
                $session->summary ? 'Summary: '.$session->summary : null,
                ! $closed && data_get($session->analysis, 'callback_time') ? 'Best time to call back: '.data_get($session->analysis, 'callback_time') : null,
                ! $closed && data_get($session->analysis, 'next_action') ? 'Recommended next step: '.data_get($session->analysis, 'next_action') : null,
                'Review the call: '.route('ai-calling.history', ['current_team' => $team->slug]),
                'To stop these emails, turn them off on the AI Calling overview page.',
            ])),
        )));
    }

    public static function label(string $outcome): string
    {
        return match ($outcome) {
            'interested' => 'Interested',
            'callback' => 'Asked for a callback',
            'not_interested' => 'Not interested',
            'no_answer' => 'No answer',
            'voicemail' => 'Reached voicemail',
            'opted_out' => 'Asked not to be called again',
            'wrong_number' => 'Wrong number',
            'failed' => 'Did not connect',
            default => 'Call finished',
        };
    }

    /** The email address given on the call, if it is a usable one. */
    private function heardEmail(VoiceCallSession $session): ?string
    {
        $email = strtolower(trim((string) data_get($session->analysis, 'email_address')));

        return filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 191 ? $email : null;
    }

    private function once(VoiceCallSession $session, string $key, callable $action): void
    {
        $done = (array) VoiceCallSession::query()->whereKey($session->id)->value('followups');
        if (isset($done[$key])) {
            return;
        }

        // Claim before acting: a lost email beats a duplicate email to a business.
        $done[$key] = now()->toIso8601String();
        VoiceCallSession::query()->whereKey($session->id)->update(['followups' => json_encode($done)]);
        $session->setAttribute('followups', $done)->syncOriginalAttribute('followups');

        try {
            $action();
        } catch (Throwable $e) {
            Log::channel('ai_calling')->warning('Follow-up failed', ['session' => $session->id, 'action' => $key, 'error' => $e->getMessage()]);
            $this->audit->forSession($session, 'followup_failed', 'A follow-up after the call could not be completed', ['step' => $key, 'error' => mb_substr($e->getMessage(), 0, 300)], 'error');
        }
    }
}

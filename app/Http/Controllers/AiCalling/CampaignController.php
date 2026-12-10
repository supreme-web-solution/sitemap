<?php

namespace App\Http\Controllers\AiCalling;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\Team;
use App\Models\VoiceCampaign;
use App\Models\VoicePhoneNumber;
use App\Services\Voice\VoiceCampaignService;
use App\Services\Voice\VoiceLeadSource;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CampaignController extends AiCallingController
{
    public function __construct(
        private readonly VoiceCampaignService $campaigns,
        private readonly VoiceLeadSource $leads,
    ) {}

    public function index(Request $request, Team $currentTeam): Response
    {
        $campaigns = VoiceCampaign::query()
            ->where('team_id', $currentTeam->id)
            ->with(['agent:id,name,template,status', 'phoneNumber:id,e164,status'])
            ->withCount([
                'campaignContacts as contacts_total',
                'campaignContacts as contacts_pending' => fn ($q) => $q->where('status', 'pending'),
                'campaignContacts as contacts_excluded' => fn ($q) => $q->where('status', 'excluded'),
                'campaignContacts as contacts_waiting' => fn ($q) => $q->whereIn('status', VoiceCampaignService::WAITING),
                'campaignContacts as contacts_finished' => fn ($q) => $q->whereIn('status', ['completed', 'failed']),
                'sessions as calls_total' => fn ($q) => $q->countsAsCall(),
                'sessions as calls_answered' => fn ($q) => $q->where('duration_seconds', '>', 0),
                'sessions as qualified' => fn ($q) => $q->where('outcome', 'interested'),
            ])
            ->latest()
            ->latest('id')
            ->paginate(self::PER_PAGE['campaigns']);

        // Leads ticked on the Leads page arrive ready to be added.
        $ids = collect(explode(',', (string) $request->query('leads', '')))->map(fn ($id) => (int) $id)->filter()->unique()->take(500)->values();
        $preselected = $ids->isEmpty() ? [] : Lead::query()
            ->where('team_id', $currentTeam->id)->whereNotNull('phone_e164')->whereIn('id', $ids)
            ->with('site:id,lead_id')->get()
            ->map(fn (Lead $lead) => $this->leads->present($lead))->all();

        return Inertia::render('ai-calling/Campaigns', [
            'campaigns' => $campaigns,
            'agents' => $this->agentQuery($currentTeam)->where('status', 'published')->get(['id', 'name', 'business_name', 'template']),
            'numbers' => $this->activeNumbers($currentTeam),
            'sharedNumbers' => (bool) config('ai_calling.numbers.shared_mode'),
            'defaults' => config('ai_calling.defaults'),
            'timezones' => $this->timezoneChoices(),
            'preselected' => $preselected,
        ]);
    }

    public function store(Request $request, Team $currentTeam): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'agent_id' => ['required', Rule::exists('voice_agents', 'id')->where('team_id', $currentTeam->id)->where('status', 'published')],
            // With shared numbers on, calls go out from the admin's numbers, so a campaign needs no number of its own.
            'phone_number_id' => [config('ai_calling.numbers.shared_mode') ? 'nullable' : 'required', Rule::exists('voice_phone_numbers', 'id')->where(fn ($q) => config('ai_calling.numbers.shared_mode') ? $q->where('shared', true) : $q->where('team_id', $currentTeam->id)->where('shared', false))],
            'timezone' => ['required', 'timezone:all'],
            'calling_hours_start' => ['required', 'date_format:H:i'],
            'calling_hours_end' => ['required', 'date_format:H:i', 'after:calling_hours_start'],
            'calling_days' => ['required', 'array', 'min:1'],
            'calling_days.*' => ['integer', 'between:1,7'],
            'max_concurrent' => ['required', 'integer', 'between:1,10'],
            'daily_call_limit' => ['required', 'integer', 'between:1,2000'],
            'max_attempts' => ['required', 'integer', 'between:1,5'],
            'retry_interval_minutes' => ['required', 'integer', 'between:15,10080'],
            'max_call_seconds' => ['required', 'integer', 'between:60,1500'],
        ], [
            'agent_id.required' => 'Choose a published agent.',
            'phone_number_id.required' => 'Choose a calling number.',
        ]);

        // Checked before anything is saved, so a mistake in the choice of people does not leave an empty campaign.
        $leadIds = $request->input('selection') ? $this->pickedLeads($request, $currentTeam) : [];

        $campaign = VoiceCampaign::query()->create($data + ['user_id' => $request->user()->id, 'team_id' => $currentTeam->id, 'status' => 'draft']);
        $this->audit($currentTeam, 'campaign_created', "Created campaign {$campaign->name}", 'voice_campaign', $campaign->id, [
            'hours' => $campaign->calling_hours_start.'-'.$campaign->calling_hours_end, 'max_concurrent' => $campaign->max_concurrent,
            'daily_limit' => $campaign->daily_call_limit, 'max_call_seconds' => $campaign->max_call_seconds,
        ]);

        $this->toast($leadIds === []
            ? 'Campaign created. Add leads, then start it.'
            : 'Campaign created. '.$this->enrol($campaign, $currentTeam, $leadIds));

        // The newest campaign is on the first page.
        return to_route('ai-calling.campaigns.index', ['current_team' => $currentTeam->slug]);
    }

    public function addLeads(Request $request, Team $currentTeam, int $campaign): RedirectResponse
    {
        $record = VoiceCampaign::query()->where('team_id', $currentTeam->id)->findOrFail($campaign);

        $this->toast($this->enrol($record, $currentTeam, $this->pickedLeads($request, $currentTeam)));

        return back();
    }

    public function setStatus(Request $request, Team $currentTeam, int $campaign): RedirectResponse
    {
        $record = VoiceCampaign::query()->where('team_id', $currentTeam->id)->with(['agent', 'phoneNumber'])->findOrFail($campaign);
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(VoiceCampaignService::ACTIONS))],
            'agent_id' => ['nullable', 'integer'],
            'phone_number_id' => ['nullable', 'integer'],
        ]);

        if ($data['action'] === 'restart' && $record->status === 'stopped') {
            $this->replaceUnavailable($record, $currentTeam, $data);
        }

        $result = $this->campaigns->setStatus($record, $data['action'], $request->user());
        $this->toast($result['message'], $result['ok'] ? 'success' : 'error');

        return back();
    }

    /** Removes a campaign from the list. Its past calls stay in the history. */
    public function destroy(Team $currentTeam, int $campaign): RedirectResponse
    {
        $record = VoiceCampaign::query()->where('team_id', $currentTeam->id)->findOrFail($campaign);

        if (! in_array($record->status, VoiceCampaignService::DELETABLE, true)) {
            $this->toast("Stop {$record->name} before you delete it.", 'error');

            return back();
        }

        $this->audit($currentTeam, 'campaign_deleted', "Deleted campaign {$record->name}", 'voice_campaign', $record->id);
        $record->delete();
        $this->toast('Campaign deleted.');

        return back();
    }

    /**
     * Deletes the ticked campaigns that are not running or paused. Those are skipped and say so,
     * because a campaign that may still place calls must be stopped first.
     */
    public function bulkDestroy(Request $request, Team $currentTeam): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
        ]);

        $found = VoiceCampaign::query()->where('team_id', $currentTeam->id)->whereIn('id', $data['ids'])->get();
        $deletable = $found->filter(fn (VoiceCampaign $campaign) => in_array($campaign->status, VoiceCampaignService::DELETABLE, true));

        foreach ($deletable as $campaign) {
            $this->audit($currentTeam, 'campaign_deleted', "Deleted campaign {$campaign->name}", 'voice_campaign', $campaign->id);
        }
        VoiceCampaign::query()->whereIn('id', $deletable->pluck('id'))->delete();

        $deleted = $deletable->count();
        $skipped = $found->count() - $deleted;
        $message = $deleted === 1 ? 'Deleted 1 campaign.' : "Deleted {$deleted} campaigns.";
        if ($skipped > 0) {
            $message .= " {$skipped} still running or paused and were skipped. Stop them first.";
        }
        $this->toast($message, $deleted === 0 ? 'error' : 'success');

        return back();
    }

    /**
     * A stopped campaign can outlive its agent or number, so restarting it may name new ones.
     * Ones that still work are never swapped here. Saved only if the restart goes ahead.
     *
     * @param  array{agent_id?: int|null, phone_number_id?: int|null}  $data
     */
    private function replaceUnavailable(VoiceCampaign $campaign, Team $team, array $data): void
    {
        if ($campaign->agent?->status !== 'published' && ! empty($data['agent_id'])) {
            $campaign->agent()->associate($this->agentQuery($team)->where('status', 'published')->findOrFail($data['agent_id']));
        }
        if ($campaign->phoneNumber?->status !== 'active' && ! empty($data['phone_number_id'])) {
            $campaign->phoneNumber()->associate(VoicePhoneNumber::query()
                ->availableTo($team->id)->where('status', 'active')->findOrFail($data['phone_number_id']));
        }
    }

    /** @return list<int> */
    private function pickedLeads(Request $request, Team $team): array
    {
        $data = $request->validate([
            'selection' => ['required', 'array'],
            'selection.select_all' => ['boolean'],
            'selection.lead_ids' => ['array', 'max:'.VoiceLeadSource::MAX_PER_ADD],
            'selection.lead_ids.*' => ['integer'],
            'selection.excluded_ids' => ['array', 'max:'.VoiceLeadSource::MAX_PER_ADD],
            'selection.excluded_ids.*' => ['integer'],
            'selection.filters' => ['array'],
            'selection.filters.search' => ['nullable', 'string', 'max:100'],
            'selection.filters.search_id' => ['nullable', 'integer'],
            'selection.filters.status' => ['nullable', Rule::enum(LeadStatus::class)],
            'selection.filters.no_email' => ['boolean'],
            'selection.filters.has_preview' => ['boolean'],
            'selection.filters.not_called' => ['boolean'],
        ], [
            'selection.required' => 'Choose which leads to call.',
        ]);

        $ids = $this->leads->selected($team, $data['selection']);

        if ($ids === []) {
            throw ValidationException::withMessages(['selection' => 'Choose at least one lead with a phone number.']);
        }
        if (count($ids) > VoiceLeadSource::MAX_PER_ADD) {
            throw ValidationException::withMessages(['selection' => 'Add at most '.number_format(VoiceLeadSource::MAX_PER_ADD).' leads at a time.']);
        }

        return $ids;
    }

    /**
     * @param  list<int>  $leadIds
     * @return string what happened, in words for the user
     */
    private function enrol(VoiceCampaign $campaign, Team $team, array $leadIds): string
    {
        $result = $this->campaigns->addPeople($campaign, $this->leads->contactsFor($team, $leadIds));

        $this->audit($team, 'leads_added', "Added leads to {$campaign->name}", 'voice_campaign', $campaign->id, $result);

        $count = fn (int $n) => $n === 1 ? '1 lead' : number_format($n).' leads';

        return implode(' ', array_filter([
            $count($result['added']).' added.',
            $result['already'] ? $count($result['already']).' already on the list.' : null,
            $result['blocked'] ? $count($result['blocked']).' left off: they asked not to be called.' : null,
        ]));
    }

    /**
     * Every time zone the form accepts, labelled so people can pick without knowing the format.
     *
     * @return list<array{value: string, label: string, sublabel: string}>
     */
    private function timezoneChoices(): array
    {
        $now = new DateTimeImmutable;

        return array_map(function (string $zone) use ($now) {
            $parts = explode('/', str_replace('_', ' ', $zone));
            $region = count($parts) > 1 ? array_shift($parts) : '';

            return [
                'value' => $zone,
                'label' => implode(', ', array_reverse($parts)).' (GMT'.$now->setTimezone(new DateTimeZone($zone))->format('P').')',
                'sublabel' => $region,
            ];
        }, DateTimeZone::listIdentifiers());
    }
}

<?php

namespace App\Http\Controllers\AiCalling;

use App\Models\Lead;
use App\Models\Team;
use App\Models\VoiceCallSession;
use App\Models\VoicePhoneNumber;
use App\Services\Voice\VoiceCallSync;
use App\Services\Voice\VoiceTestCall;
use App\Services\Voice\VoiceTestCallException;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TestCallController extends AiCallingController
{
    public function __construct(private readonly VoiceTestCall $calls) {}

    /** Calls the number typed in, so the user can hear an agent before it calls any lead. */
    public function store(Request $request, Team $currentTeam): JsonResponse
    {
        // Answered as JSON here: this app otherwise redirects when validation fails outside the API.
        $refuse = fn (string $field, string $message) => response()->json(['message' => $message, 'errors' => [$field => [$message]]], 422);

        $validator = Validator::make($request->all(), [
            'agent_id' => ['required', 'integer'],
            'phone_number_id' => ['required', 'integer'],
            'to' => ['required', 'string', 'max:40'],
            'lead_id' => ['nullable', 'integer'],
        ], [
            'to.required' => 'Enter your phone number.',
        ]);
        if ($validator->fails()) {
            $field = (string) $validator->errors()->keys()[0];

            return $refuse($field, $validator->errors()->first($field));
        }
        $data = $validator->validated();

        // The country code must be typed, so a test never rings a number in the wrong country.
        $to = str_starts_with(trim($data['to']), '+') ? PhoneNumber::e164($data['to']) : null;
        if ($to === null) {
            return $refuse('to', 'Start with + and the country code, for example +1 or +44.');
        }

        $agent = $this->agentQuery($currentTeam)->findOrFail((int) $data['agent_id']);
        $number = VoicePhoneNumber::query()->where('team_id', $currentTeam->id)->findOrFail((int) $data['phone_number_id']);
        // The agent talks as if ringing this lead, so it sounds as it will for real.
        $lead = isset($data['lead_id'])
            ? Lead::query()->where('team_id', $currentTeam->id)->with('site')->find((int) $data['lead_id'])
            : Lead::query()->where('team_id', $currentTeam->id)->whereHas('site')->with('site')->latest('id')->first();

        try {
            $session = $this->calls->place($request->user(), $agent, $number, $to, $lead);
        } catch (VoiceTestCallException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->state($session));
    }

    /** The test call still going, so the window can show it again and end it. */
    public function active(Team $currentTeam): JsonResponse
    {
        $session = $this->calls->active($currentTeam->id);

        return response()->json(['call' => $session ? $this->state($session) : null]);
    }

    /** Where a test call has got to; asks for the result if it has not arrived yet. */
    public function show(Team $currentTeam, int $session, VoiceCallSync $sync): JsonResponse
    {
        $record = $this->testSession($currentTeam, $session);

        $waiting = in_array($record->status, VoiceCallSession::ACTIVE_STATUSES, true)
            || ($record->status === 'ended' && $record->analysis === null);
        if ($waiting && $record->provider_call_id && cache()->add("ai_calling.sync_call.{$record->id}", true, 2)) {
            $sync->sync($record);
            $record->refresh();
        }

        return response()->json($this->state($record));
    }

    public function end(Team $currentTeam, int $session): JsonResponse
    {
        try {
            $record = $this->calls->end($this->testSession($currentTeam, $session));
        } catch (VoiceTestCallException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->state($record));
    }

    private function testSession(Team $team, int $id): VoiceCallSession
    {
        $session = VoiceCallSession::query()->where('team_id', $team->id)->findOrFail($id);
        abort_unless($session->isTest(), 404);

        return $session;
    }

    /** @return array<string, mixed> */
    private function state(VoiceCallSession $session): array
    {
        return [
            'id' => $session->id,
            'agent_id' => $session->agent_id,
            'to' => $session->to_number,
            'age_seconds' => (int) max(0, $session->created_at?->diffInSeconds(now()) ?? 0),
            'status' => $session->status,
            'outcome' => $session->outcome,
            'duration_seconds' => $session->duration_seconds,
            'summary' => $session->summary,
            'transcript' => $session->transcript,
            // The summary is written a little after the call ends. A call nobody spoke on has none to wait for.
            'complete' => in_array($session->status, ['failed', 'skipped'], true)
                || ($session->status === 'ended' && ($session->analysis !== null || ($session->duration_seconds !== null && (int) $session->duration_seconds === 0))),
        ];
    }
}

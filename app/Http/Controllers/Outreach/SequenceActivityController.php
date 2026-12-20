<?php

namespace App\Http\Controllers\Outreach;

use App\Enums\EnrollmentStatus;
use App\Enums\LeadActivityType;
use App\Http\Controllers\Controller;
use App\Models\FollowUpSequence;
use App\Models\LeadActivity;
use App\Models\SequenceEnrollment;
use App\Models\Team;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SequenceActivityController extends Controller
{
    /**
     * Who is in each sequence, how far they got, and what happened to them.
     */
    public function index(Request $request, Team $currentTeam): Response
    {
        $sequenceId = (int) $request->query('sequence', 0);
        $status = (string) $request->query('status', '');

        $base = fn () => SequenceEnrollment::query()->where('team_id', $currentTeam->id);

        $sequences = $currentTeam->followUpSequences()->with('steps')->orderBy('id')->get();

        $counts = $base()
            ->selectRaw('follow_up_sequence_id, status, count(*) as total')
            ->groupBy('follow_up_sequence_id', 'status')
            ->get()
            ->groupBy('follow_up_sequence_id');

        $replied = $base()
            ->where('stopped_reason', 'like', 'Prospect replied%')
            ->selectRaw('follow_up_sequence_id, count(*) as total')
            ->groupBy('follow_up_sequence_id')
            ->pluck('total', 'follow_up_sequence_id');

        $summaries = $sequences->map(function (FollowUpSequence $sequence) use ($counts, $replied, $base) {
            $byStatus = ($counts[$sequence->id] ?? collect())->mapWithKeys(fn ($row) => [$row->status->value => (int) $row->total]);
            $enrolled = (int) $byStatus->sum();

            $steps = $sequence->steps->sortBy('position')->values()->map(fn ($step) => [
                'position' => $step->position,
                'subject' => $step->subject,
                'sent' => $base()->where('follow_up_sequence_id', $sequence->id)->where('next_position', '>', $step->position)->count(),
            ]);

            return [
                'id' => $sequence->id,
                'name' => $sequence->name,
                'isActive' => $sequence->is_active,
                'enrolled' => $enrolled,
                'active' => (int) ($byStatus[EnrollmentStatus::Active->value] ?? 0),
                'completed' => (int) ($byStatus[EnrollmentStatus::Completed->value] ?? 0),
                'stopped' => (int) ($byStatus[EnrollmentStatus::Stopped->value] ?? 0),
                'replied' => (int) ($replied[$sequence->id] ?? 0),
                'emailsSent' => (int) $steps->sum('sent'),
                'steps' => $steps,
            ];
        })->values();

        $enrollments = $base()
            ->with(['lead:id,name,email', 'sequence:id,name'])
            ->when($sequenceId > 0, fn ($query) => $query->where('follow_up_sequence_id', $sequenceId))
            ->when(EnrollmentStatus::tryFrom($status) !== null, fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $stepCounts = $sequences->mapWithKeys(fn (FollowUpSequence $sequence) => [$sequence->id => $sequence->steps->count()]);

        $lastSent = LeadActivity::query()
            ->where('team_id', $currentTeam->id)
            ->where('type', LeadActivityType::EmailSent)
            ->whereIn('lead_id', $enrollments->pluck('lead_id'))
            ->whereNotNull('data->enrollment_id')
            ->latest('id')
            ->get(['id', 'data', 'created_at'])
            ->groupBy(fn (LeadActivity $activity) => (int) ($activity->data['enrollment_id'] ?? 0))
            ->map(fn ($group) => $group->first()->created_at);

        return Inertia::render('sequences/Activity', [
            'totals' => [
                'enrolled' => $summaries->sum('enrolled'),
                'active' => $summaries->sum('active'),
                'completed' => $summaries->sum('completed'),
                'stopped' => $summaries->sum('stopped'),
                'replied' => $summaries->sum('replied'),
                'emailsSent' => $summaries->sum('emailsSent'),
            ],
            'sequences' => $summaries,
            'filters' => ['sequence' => $sequenceId ?: null, 'status' => $status ?: null],
            'enrollments' => $enrollments->through(function (SequenceEnrollment $enrollment) use ($stepCounts, $lastSent) {
                $total = (int) ($stepCounts[$enrollment->follow_up_sequence_id] ?? 0);

                return [
                    'id' => $enrollment->id,
                    'leadId' => $enrollment->lead_id,
                    'leadName' => $enrollment->lead?->name,
                    'leadEmail' => $enrollment->lead?->email,
                    'sequenceName' => $enrollment->sequence?->name,
                    'status' => $enrollment->status->value,
                    'sent' => min($total, max(0, $enrollment->next_position)),
                    'totalSteps' => $total,
                    'lastSentAt' => $lastSent->get($enrollment->id)?->toISOString(),
                    'nextStepAt' => $enrollment->next_step_at?->toISOString(),
                    'stoppedReason' => $enrollment->stopped_reason,
                    'enrolledAt' => $enrollment->created_at->toISOString(),
                ];
            }),
        ]);
    }
}

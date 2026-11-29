<?php

namespace App\Http\Controllers\AiCalling;

use App\Models\Team;
use App\Models\VoiceAuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends AiCallingController
{
    public function __invoke(Request $request, Team $currentTeam): Response
    {
        $severity = $request->query('severity');
        $severity = in_array($severity, ['info', 'warning'], true) ? $severity : null;

        $logs = VoiceAuditLog::query()
            ->where('team_id', $currentTeam->id)
            ->forCustomers()
            ->when($severity, fn ($q) => $q->where('severity', $severity))
            ->with('user:id,name')
            ->latest('id')
            ->paginate(self::PER_PAGE['activity'])
            ->withQueryString()
            ->through(fn (VoiceAuditLog $log) => [
                'id' => $log->id,
                'at' => $log->created_at?->toIso8601String(),
                'actor' => $log->actor === 'system' ? 'System' : ($log->user->name ?? 'User'),
                'action' => $log->action,
                'severity' => $log->severity,
                'summary' => $log->summary,
                // Internal references mean nothing to a customer, and error text names our providers.
                'meta' => is_array($log->meta) ? (Arr::except($log->meta, ['error', 'campaign_id', 'released']) ?: null) : null,
            ]);

        return Inertia::render('ai-calling/Activity', [
            'logs' => $logs,
            'severity' => $severity,
        ]);
    }
}

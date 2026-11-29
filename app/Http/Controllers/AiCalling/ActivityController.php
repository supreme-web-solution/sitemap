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
        $isAdmin = (bool) $request->user()?->isAdmin();

        $logs = VoiceAuditLog::query()
            ->where('team_id', $currentTeam->id)
            ->when(in_array($severity, ['info', 'warning', 'error'], true), fn ($q) => $q->where('severity', $severity))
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
                // Raw error text names our providers; only platform admins see it.
                'meta' => $isAdmin || ! is_array($log->meta) ? $log->meta : Arr::except($log->meta, ['error']),
            ]);

        return Inertia::render('ai-calling/Activity', [
            'logs' => $logs,
            'severity' => $severity,
            'attention' => VoiceAuditLog::query()->where('team_id', $currentTeam->id)
                ->where('severity', 'error')->where('created_at', '>=', now()->subDays(7))->count(),
        ]);
    }
}

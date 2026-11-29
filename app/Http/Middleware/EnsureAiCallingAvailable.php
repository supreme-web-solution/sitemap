<?php

namespace App\Http\Middleware;

use App\Models\Team;
use App\Services\Voice\AiCallingAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAiCallingAvailable
{
    public function __construct(private readonly AiCallingAccess $access) {}

    /**
     * When AI Calling is switched off for this account the pages simply do not exist.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $team = $request->route('current_team');
        if (is_string($team)) {
            $team = Team::query()->where('slug', $team)->first();
        }

        abort_unless($this->access->allows($request->user(), $team instanceof Team ? $team : null), 404);

        return $next($request);
    }
}

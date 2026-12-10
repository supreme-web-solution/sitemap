<?php

namespace App\Http\Middleware;

use App\Services\Agent\AgentTokenService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateAgentToken
{
    public function __construct(private AgentTokenService $tokens) {}

    /**
     * Let a request through only when it carries an active agent key, and remember that key for the controller.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $plain = (string) $request->bearerToken();
        $token = $plain === '' ? null : $this->tokens->resolve($plain);

        if ($token === null) {
            return response()->json(['message' => 'The agent key is missing, wrong, expired or revoked.'], 401);
        }

        $token->forceFill(['last_used_at' => now()])->saveQuietly();
        $request->attributes->set('agent_token', $token);

        return $next($request);
    }
}

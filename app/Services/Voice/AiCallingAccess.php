<?php

namespace App\Services\Voice;

use App\Models\Team;
use App\Models\User;

/**
 * Who sees AI Calling. Admins can switch it off for everyone, or for single accounts.
 * Turning off an account hides it from that person and from every workspace they own.
 */
class AiCallingAccess
{
    /** The platform-wide switch. */
    public function enabled(): bool
    {
        return (bool) config('ai_calling.enabled');
    }

    public function allows(?User $user, ?Team $team = null): bool
    {
        if (! $this->enabled() || $user === null || $user->ai_calling_disabled) {
            return false;
        }

        return $team === null || $this->teamAllowed($team);
    }

    /** Whether calls may be placed for a workspace, used by background work that has no signed-in user. */
    public function teamAllowed(Team $team): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        $owner = $team->owner();

        return ! ($owner instanceof User && $owner->ai_calling_disabled);
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Ai\AiAvailability;
use App\Services\Auth\UserRoleAssigner;
use App\Services\Voice\AiCallingAccess;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $permissions = $user !== null
            ? app(UserRoleAssigner::class)->permissionsFor($user)
            : [];

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'isAdmin' => $user?->isAdmin() ?? false,
                'permissions' => $permissions,
                'canViewAppFeatures' => in_array('view_app_features', $permissions, true),
            ],
            'impersonating' => fn () => $request->session()->has('impersonator_id')
                ? ['name' => User::query()->whereKey($request->session()->get('impersonator_id'))->value('name')]
                : null,
            // Off for the platform or for this account: the menu and buttons do not appear.
            'aiCalling' => fn () => app(AiCallingAccess::class)->allows($user, $user?->currentTeam),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'currentTeam' => fn () => $user?->currentTeam ? $user->toUserTeam($user->currentTeam) : null,
            'teams' => fn () => $user?->toUserTeams(includeCurrent: true) ?? [],
            'commandCenter' => fn () => $user?->currentTeam ? [
                'employee' => [
                    'name' => config('command_center.employee_name'),
                    'title' => config('command_center.employee_title'),
                    'avatarUrl' => config('command_center.employee_avatar_url'),
                ],
                'aiAvailable' => AiAvailability::openaiConfigured(),
            ] : null,
        ];
    }
}

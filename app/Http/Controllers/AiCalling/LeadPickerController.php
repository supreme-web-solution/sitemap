<?php

namespace App\Http\Controllers\AiCalling;

use App\Enums\LeadStatus;
use App\Models\Team;
use App\Services\Voice\VoiceLeadSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LeadPickerController extends AiCallingController
{
    /** A page of the workspace's leads that can be called, for choosing who to ring. */
    public function __invoke(Request $request, Team $currentTeam, VoiceLeadSource $leads): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'search_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(LeadStatus::class)],
            'no_email' => ['boolean'],
            'has_preview' => ['boolean'],
            'not_called' => ['boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = (int) ($filters['page'] ?? 1);
        unset($filters['page']);

        return response()->json($leads->people($currentTeam, $filters, $page) + [
            // Only needed to build the filters, so sent with the first page.
            'searches' => $page === 1 ? $leads->searches($currentTeam) : null,
            'statuses' => $page === 1 ? LeadStatus::options() : null,
        ]);
    }
}

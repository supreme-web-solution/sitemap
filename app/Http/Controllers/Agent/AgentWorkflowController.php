<?php

namespace App\Http\Controllers\Agent;

use App\Actions\Sites\DispatchSiteGeneration;
use App\Enums\LeadSearchStatus;
use App\Enums\SiteGenerationStatus;
use App\Enums\WebsiteFilter;
use App\Http\Controllers\Controller;
use App\Jobs\AuditLeadWebsite;
use App\Jobs\RunLeadSearch;
use App\Models\AgentToken;
use App\Models\Lead;
use App\Models\LeadSearch;
use App\Services\Agent\AgentBudget;
use App\Support\LeadSearchLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The steps an outside agent runs, in order: find leads, check their websites, build a site, write the pitch.
 *
 * Nothing here sends a message, email, invoice or proposal to anyone outside the workspace.
 */
class AgentWorkflowController extends Controller
{
    public function __construct(private AgentBudget $budget) {}

    /**
     * Start a Google Maps search for businesses in a niche and place.
     */
    public function startSearch(Request $request): JsonResponse
    {
        $token = $this->token($request);
        $data = $request->validate([
            'keyword' => ['required', 'string', 'max:100'],
            'location' => ['required', 'string', 'max:150'],
            'max_results' => ['nullable', 'integer', 'min:1', 'max:20'],
            'website_filter' => ['nullable', Rule::enum(WebsiteFilter::class)],
        ]);

        $resolved = LeadSearchLocation::forSearch($data['location']);
        if (! $resolved['ok']) {
            return response()->json(['message' => $resolved['notice']], 422);
        }

        $this->budget->spend($token, 'lead_searches_used', 'max_lead_searches');

        $search = $token->team->leadSearches()->create([
            'keyword' => $data['keyword'],
            'location' => $resolved['location'],
            'website_filter' => WebsiteFilter::tryFrom((string) ($data['website_filter'] ?? '')) ?? WebsiteFilter::AllPlaces,
            'minimum_rating' => null,
            'max_results' => (int) ($data['max_results'] ?? 10),
            'user_id' => $token->created_by_user_id,
            'notify_command_center' => false,
            'status' => LeadSearchStatus::Pending,
        ]);

        RunLeadSearch::dispatch($search);

        return response()->json($this->searchPayload($search), 202);
    }

    /**
     * Check a search: its status and the businesses it has found so far.
     */
    public function showSearch(Request $request, int $leadSearch): JsonResponse
    {
        $leadSearch = $this->findSearch($request, $leadSearch);

        return response()->json([
            ...$this->searchPayload($leadSearch),
            'leads' => $leadSearch->leads()->orderBy('id')->get()->map(fn (Lead $lead) => $this->leadSummary($lead))->all(),
        ]);
    }

    /**
     * One business, with what is known about it: its audit, its website build and its preview link.
     */
    public function showLead(Request $request, int $lead): JsonResponse
    {
        $lead = $this->findLead($request, $lead);

        return response()->json($this->leadDetail($lead->load('site')));
    }

    /**
     * Check a business's website. A business with no website is reported as such, not audited.
     */
    public function audit(Request $request, int $lead): JsonResponse
    {
        $token = $this->token($request);
        $lead = $this->findLead($request, $lead);

        if (blank($lead->website)) {
            return response()->json([
                'message' => 'This business has no website, so there is nothing to audit.',
                'has_website' => false,
            ], 422);
        }

        $this->budget->spend($token, 'audits_used', 'max_audits');

        $lead->update(['website_audit_status' => SiteGenerationStatus::Queued]);
        AuditLeadWebsite::dispatch($lead);

        return response()->json($this->leadDetail($lead->fresh()->load('site')), 202);
    }

    /**
     * Build a new website preview for the business, from its verified listing and reviews.
     */
    public function generateSite(Request $request, int $lead, DispatchSiteGeneration $dispatch): JsonResponse
    {
        $token = $this->token($request);
        $lead = $this->findLead($request, $lead);

        if ($lead->site_generation_status === SiteGenerationStatus::Queued) {
            return response()->json([...$this->leadDetail($lead->fresh()->load('site')), 'message' => 'A website is already being built for this business.'], 202);
        }

        $this->budget->spend($token, 'site_generations_used', 'max_site_generations');

        $lead->update(['site_generation_status' => SiteGenerationStatus::Queued, 'site_generation_error' => null]);
        $dispatch->handle($lead);

        return response()->json($this->leadDetail($lead->fresh()->load('site')), 202);
    }

    /**
     * Write a short pitch from facts we hold: the listing, the audit findings and the preview link.
     *
     * It is a draft for a person to read. It is never sent from here.
     */
    public function pitch(Request $request, int $lead): JsonResponse
    {
        $lead = $this->findLead($request, $lead);
        $lead->load('site');

        $points = [];
        if (blank($lead->website)) {
            $points[] = 'I could not find a website for '.$lead->name.' on Google.';
        } elseif (filled($lead->website_audit['error'] ?? null)) {
            $points[] = 'I could not open your website, so I have not reviewed it.';
        } else {
            foreach (collect($lead->website_audit['checks'] ?? [])->where('status', 'fail')->take(3) as $check) {
                $points[] = $check['detail'];
            }
        }

        $lines = [
            'Hi '.$lead->name.',',
            '',
            ...array_map(fn (string $point) => '- '.$point, $points),
        ];

        $preview = $lead->site?->slug !== null ? route('sites.preview', $lead->site->slug) : null;
        if ($preview !== null) {
            $lines[] = '';
            $lines[] = 'I made a new version of your website as a preview: '.$preview;
        }

        $lines[] = '';
        $lines[] = 'Reply if you would like to talk about it.';

        return response()->json([
            'draft' => true,
            'sent' => false,
            'subject' => 'A new website idea for '.$lead->name,
            'body' => implode("\n", $lines),
            'preview_url' => $preview,
            'points' => $points,
        ]);
    }

    private function token(Request $request): AgentToken
    {
        return $request->attributes->get('agent_token');
    }

    private function findLead(Request $request, int $id): Lead
    {
        return Lead::query()->where('team_id', $this->token($request)->team_id)->findOrFail($id);
    }

    private function findSearch(Request $request, int $id): LeadSearch
    {
        return LeadSearch::query()->where('team_id', $this->token($request)->team_id)->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function searchPayload(LeadSearch $search): array
    {
        $status = $search->status instanceof \BackedEnum ? $search->status->value : (string) $search->status;

        return [
            'lead_search_id' => $search->id,
            'keyword' => $search->keyword,
            'location' => $search->location,
            'status' => $status,
            'error' => $search->error,
            'results_count' => (int) $search->results_count,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function leadSummary(Lead $lead): array
    {
        return [
            'lead_id' => $lead->id,
            'name' => $lead->name,
            'phone' => $lead->phone,
            'website' => $lead->website,
            'address' => $lead->address,
            'rating' => $lead->rating,
            'has_website' => filled($lead->website),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function leadDetail(Lead $lead): array
    {
        $audit = $lead->website_audit;
        $preview = $lead->site !== null ? route('sites.preview', $lead->site->slug) : null;

        return [
            ...$this->leadSummary($lead),
            'audit' => [
                'status' => $lead->website_audit_status?->value,
                'score' => $audit['score'] ?? null,
                'error' => $audit['error'] ?? null,
                'checks' => collect($audit['checks'] ?? [])->map(fn (array $check) => [
                    'label' => $check['label'],
                    'status' => $check['status'],
                    'detail' => $check['detail'],
                ])->values()->all(),
                'audited_at' => $lead->website_audited_at?->toIso8601String(),
            ],
            'site' => [
                'status' => $lead->site_generation_status?->value,
                'error' => $lead->site_generation_error,
                'preview_url' => $preview,
            ],
        ];
    }
}

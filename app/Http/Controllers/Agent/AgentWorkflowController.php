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

        $name = $this->shortName($lead->name);
        $points = $this->pitchPoints($lead, $name);
        $preview = $lead->site?->slug !== null ? route('sites.preview', $lead->site->slug) : null;

        $lines = ['Hi '.$name.' team,', ''];

        $hasWebsite = filled($lead->website);

        if ($lead->rating !== null && (float) $lead->rating >= 4.0 && (int) $lead->reviews_count > 0) {
            $lines[] = 'Your '.rtrim(rtrim(number_format((float) $lead->rating, 1), '0'), '.').'-star rating from '.number_format((int) $lead->reviews_count).' Google reviews says a lot about your work, so I took a look at how you show up online.';
            $lines[] = '';
        }

        if ($points !== []) {
            $lines[] = count($points) === 1 ? 'One thing I noticed:' : 'A few things I noticed:';
            foreach ($points as $point) {
                $lines[] = '- '.$point;
            }
            $lines[] = '';
        }

        if ($preview !== null) {
            $lines[] = $hasWebsite
                ? 'I built a new version of your website so you can see the difference: '.$preview
                : 'I built a website for you so you can see how it could look: '.$preview;
            $lines[] = '';
        }

        $lines[] = match (true) {
            $preview !== null && $hasWebsite => 'If you like it, reply and I can walk you through it. Nothing changes on your current site unless you want it to.',
            $preview !== null => 'If you like it, reply and I can walk you through it.',
            default => 'If you’d like help with this, reply and I can show you what I’d suggest.',
        };

        return response()->json([
            'draft' => true,
            'sent' => false,
            'business_name' => $name,
            'subject' => $preview !== null ? 'A new website preview for '.$name : 'A quick idea for '.$name.'’s website',
            'body' => implode("\n", $lines),
            'preview_url' => $preview,
            'hero' => $preview !== null ? $this->siteHero($lead) : null,
            'points' => $points,
        ]);
    }

    /**
     * The findings a pitch can honestly point to: no website, an unreachable website, or the audit's own failed
     * then warned checks. Nothing is added that the listing or the audit did not report.
     *
     * @return list<string>
     */
    private function pitchPoints(Lead $lead, string $name): array
    {
        if (blank($lead->website)) {
            return ['I couldn’t find a website for '.$name.' on Google, so people who find you there have nowhere to learn more or book.'];
        }

        if (filled($lead->website_audit['error'] ?? null)) {
            return ['I tried to open your website but couldn’t reach it, so I haven’t reviewed it.'];
        }

        $checks = collect($lead->website_audit['checks'] ?? []);

        return $checks->where('status', 'fail')
            ->concat($checks->where('status', 'warn'))
            ->pluck('detail')
            ->filter()
            ->take(3)
            ->values()
            ->all();
    }

    /**
     * The name people use for the business: a listing's tagline after a dash or bar is dropped.
     */
    private function shortName(string $name): string
    {
        $short = trim(preg_split('/\s+[-–—|]\s+/u', $name)[0] ?? $name);

        return $short !== '' ? $short : $name;
    }

    private function token(Request $request): AgentToken
    {
        return $request->attributes->get('agent_token');
    }

    private function findLead(Request $request, int $id): Lead
    {
        return Lead::query()->where('team_id', $this->token($request)->team_id)->find($id) ?? abort(404, 'Not found.');
    }

    private function findSearch(Request $request, int $id): LeadSearch
    {
        return LeadSearch::query()->where('team_id', $this->token($request)->team_id)->find($id) ?? abort(404, 'Not found.');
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
                'hero' => $preview !== null ? $this->siteHero($lead) : null,
            ],
        ];
    }

    /**
     * What the built site's hero section shows, so an agent can draw a small preview card of it.
     *
     * @return array{headline: string|null, tagline: string|null, cta_label: string|null, accent: string|null, image_url: string|null}
     */
    private function siteHero(Lead $lead): array
    {
        $content = $lead->site?->content ?? [];

        return [
            'headline' => $content['headline'] ?? null,
            'tagline' => $content['tagline'] ?? null,
            'cta_label' => $content['cta_label'] ?? null,
            'accent' => $content['accent'] ?? null,
            'image_url' => $lead->photoUrls()[0] ?? null,
        ];
    }
}

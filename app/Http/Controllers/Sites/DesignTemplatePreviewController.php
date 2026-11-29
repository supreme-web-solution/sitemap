<?php

namespace App\Http\Controllers\Sites;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\SiteDesignTemplate;
use App\Models\Team;
use App\Services\SiteBuilder\DraftPreviewSite;
use App\Services\SiteBuilder\RuleBasedCopywriter;
use App\Services\SiteBuilder\SiteContentSchema;
use App\Services\SiteBuilder\SiteLocales;
use App\Services\SiteBuilder\SiteRenderer;
use App\Services\SiteBuilder\SiteUrls;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DesignTemplatePreviewController extends Controller
{
    /**
     * Show how a catalog design would look for the lead, without saving anything.
     *
     * The copy is a rule-based draft, so no AI credits or usage allowance are spent.
     * Prospect-facing extras are left out and forms cannot be submitted.
     */
    public function __invoke(
        Request $request,
        Team $currentTeam,
        Lead $lead,
        int $designTemplate,
        RuleBasedCopywriter $copywriter,
        DraftPreviewSite $draft,
        SiteRenderer $renderer,
    ): Response {
        $design = SiteDesignTemplate::query()->active()->findOrFail($designTemplate);

        $content = $design->applyTo($copywriter->write($lead, $design->siteTemplate())->content);
        $accent = $this->enteredAccent($request->query('accent'));

        if ($accent !== null) {
            $content['accent'] = '#'.$accent;
        }

        $content = SiteContentSchema::preserveEditorFields($lead->site?->content ?? [], $content);
        $site = $draft->make($lead, $design->siteTemplate(), $content, $design, 'design-preview-'.$lead->id);
        $path = (string) $request->route('path');

        $urls = SiteUrls::mounted(
            route('leads.design-preview', ['current_team' => $currentTeam, 'lead' => $lead, 'designTemplate' => $design->id], false),
            $accent === null ? '' : '?accent='.$accent,
            SiteLocales::parsePath($site, $path)['locale'],
            SiteLocales::default($site->content),
        );

        $html = $renderer->render($site, path: $path, urls: $urls, blockIndexing: true);

        abort_if($html === null, 404);

        return response($html)->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow',
            'Content-Security-Policy' => "form-action 'none'",
        ]);
    }

    /**
     * The typed accent as six lowercase hex digits, or null when it is not a whole colour.
     */
    protected function enteredAccent(mixed $accent): ?string
    {
        if (! is_string($accent)) {
            return null;
        }

        $hex = strtolower(ltrim(trim($accent), '#'));

        return preg_match('/^[0-9a-f]{6}$/', $hex) === 1 ? $hex : null;
    }
}

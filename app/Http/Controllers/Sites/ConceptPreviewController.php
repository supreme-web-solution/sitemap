<?php

namespace App\Http\Controllers\Sites;

use App\Http\Controllers\Controller;
use App\Models\SiteConcept;
use App\Services\SiteBuilder\DraftPreviewSite;
use App\Services\SiteBuilder\SiteRenderer;
use Illuminate\Http\Response;

class ConceptPreviewController extends Controller
{
    /**
     * Show a throwaway preview of one of the three design options.
     */
    public function __invoke(SiteConcept $siteConcept, DraftPreviewSite $draft, SiteRenderer $renderer): Response
    {
        $site = $draft->make(
            $siteConcept->lead()->firstOrFail(),
            $siteConcept->template,
            $siteConcept->content,
            $siteConcept->designTemplate,
            'concept-'.$siteConcept->id,
        );

        $html = $renderer->render($site, asPreview: true, blockIndexing: true);

        abort_if($html === null, 404);

        return response($html)->header('X-Robots-Tag', 'noindex, nofollow');
    }
}

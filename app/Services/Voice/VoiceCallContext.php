<?php

namespace App\Services\Voice;

use App\Enums\BillingInterval;
use App\Models\Lead;
use App\Models\Team;
use App\Models\VoiceAgent;
use App\Services\Preview\PreviewLink;

/**
 * What the agent is told about the business it is ringing. Read from the lead at dial time,
 * so a website built after the lead was added to a list is still mentioned.
 */
class VoiceCallContext
{
    /** @return array<string, string> */
    public function variables(VoiceAgent $agent, ?Lead $lead): array
    {
        return [
            'agent_name' => $agent->name,
            'business_name' => $agent->business_name,
            'contact_company' => $lead !== null ? $lead->name : 'your business',
            'business_category' => $lead?->category ?: 'local business',
            'business_city' => $lead?->city ?: 'your area',
            'google_rating' => $this->rating($lead),
            'website_status' => $this->websiteStatus($lead),
            'preview_status' => $lead?->site !== null
                ? 'We have already built a preview website for them. You can offer to email them the link.'
                : 'No preview has been built for them yet. Offer to have one prepared and sent to them.',
            'email_on_file' => $lead?->email ?: 'none',
        ];
    }

    /** The preview link for a lead, when a website has been built for them. */
    public function previewUrl(?Lead $lead): ?string
    {
        return $lead?->site !== null ? PreviewLink::page($lead->site) : null;
    }

    /**
     * Services and prices from the agency's own packages, offered as the starting point for what an agent may quote.
     */
    public function packagePricing(Team $team): string
    {
        return $team->packages()->where('is_active', true)->orderBy('unit_cents')->limit(8)->get()
            ->map(function ($package) {
                $price = number_format($package->unit_cents / 100, $package->unit_cents % 100 === 0 ? 0 : 2);
                $every = match ($package->interval) {
                    BillingInterval::Monthly => ' per month',
                    BillingInterval::Quarterly => ' every 3 months',
                    BillingInterval::Yearly => ' per year',
                    default => ' one time',
                };

                return trim("{$package->name}: \${$price}{$every}".($package->description ? ". {$package->description}" : ''));
            })
            ->implode("\n");
    }

    private function rating(?Lead $lead): string
    {
        return $lead?->rating
            ? number_format((float) $lead->rating, 1).' stars from '.(int) $lead->reviews_count.' Google reviews'
            : 'unknown';
    }

    private function websiteStatus(?Lead $lead): string
    {
        if ($lead === null) {
            return 'unknown';
        }

        return filled($lead->website)
            ? 'They already have a website, so talk about a fresher, faster one that brings more enquiries.'
            : 'They do not appear to have a website, so talk about being found online.';
    }
}

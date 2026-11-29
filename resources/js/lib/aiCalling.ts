import { usePage } from '@inertiajs/vue3';
import { index } from '@/routes/ai-calling';

/** A lead as the lead picker lists it. */
export interface PickableLead {
    id: number;
    name: string;
    category: string | null;
    city: string | null;
    number: string;
    has_email: boolean;
    has_preview: boolean;
    status: string;
    blocked?: boolean;
}

/** Who to call: ticked leads, or everyone matching the filters bar the unticked ones. */
export interface LeadSelection {
    select_all: boolean;
    lead_ids: number[];
    excluded_ids: number[];
    filters?: Partial<{
        search: string;
        search_id: number;
        status: string;
        no_email: boolean;
        has_preview: boolean;
        not_called: boolean;
    }>;
}

export const noLeads = (): LeadSelection => ({
    select_all: false,
    lead_ids: [],
    excluded_ids: [],
    filters: {},
});

export const hasLeads = (selection: LeadSelection): boolean =>
    selection.select_all || selection.lead_ids.length > 0;

/**
 * Addresses of the AI Calling screens for the workspace being viewed:
 * `url()` is the overview, `url('/agents')` a page under it.
 */
export function useAiCallingUrl(): (path?: string) => string {
    const page = usePage();

    return (path = '') =>
        index.url({ current_team: page.props.currentTeam?.slug ?? '' }) + path;
}

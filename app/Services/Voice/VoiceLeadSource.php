<?php

namespace App\Services\Voice;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\LeadSearch;
use App\Models\Team;
use App\Models\VoiceContact;
use Illuminate\Database\Eloquent\Builder;

/**
 * Picks who to call from the workspace's own leads: all of them or one search,
 * narrowed to those without an email, with a website preview, or in a pipeline stage.
 */
class VoiceLeadSource
{
    /** The most people that can be added in one go. */
    public const MAX_PER_ADD = 2000;

    public const PEOPLE_PER_PAGE = 50;

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Lead>
     */
    public function query(Team $team, array $filters = []): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return Lead::query()
            ->where('team_id', $team->id)
            ->whereNotNull('phone_e164')
            ->when($filters['search_id'] ?? null, fn (Builder $q, $id) => $q->where('lead_search_id', (int) $id))
            ->when(
                $filters['status'] ?? null,
                fn (Builder $q, $status) => $q->where('status', $status),
                // Closed deals are left alone unless asked for by stage.
                fn (Builder $q) => $q->whereNotIn('status', [LeadStatus::Won, LeadStatus::Lost]),
            )
            ->when($filters['no_email'] ?? false, fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('email')->orWhere('email', '')))
            ->when($filters['has_preview'] ?? false, fn (Builder $q) => $q->whereHas('site'))
            ->when($filters['not_called'] ?? false, fn (Builder $q) => $q->whereNotIn('id', $this->calledLeadIds($team)))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('city', 'like', "%{$search}%")
                ->orWhere('category', 'like', "%{$search}%")));
    }

    /**
     * One page of matching leads, newest first, plus how many match in all.
     *
     * @param  array<string, mixed>  $filters
     * @return array{people: list<array<string, mixed>>, next: int|null, total: int}
     */
    public function people(Team $team, array $filters, int $page = 1): array
    {
        $rows = $this->query($team, $filters)
            ->with('site:id,lead_id')
            ->orderByDesc('id')
            ->offset((max(1, $page) - 1) * self::PEOPLE_PER_PAGE)
            ->limit(self::PEOPLE_PER_PAGE + 1)
            ->get();

        $shown = $rows->take(self::PEOPLE_PER_PAGE);
        $blocked = VoiceContact::query()->where('team_id', $team->id)->where('do_not_call', true)
            ->whereIn('phone_e164', $shown->pluck('phone_e164'))->pluck('phone_e164')->flip();

        return [
            'people' => array_values($shown->map(fn (Lead $lead) => $this->present($lead) + [
                'blocked' => $blocked->has($lead->phone_e164),
            ])->all()),
            'next' => $rows->count() > self::PEOPLE_PER_PAGE ? max(1, $page) + 1 : null,
            'total' => $this->query($team, $filters)->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function present(Lead $lead): array
    {
        return [
            'id' => $lead->id,
            'name' => $lead->name,
            'category' => $lead->category,
            'city' => $lead->city,
            'number' => $lead->phone_e164,
            'has_email' => filled($lead->email),
            'has_preview' => $lead->site !== null,
            'status' => $lead->status->label(),
        ];
    }

    /**
     * The searches that found leads with a phone number, newest first.
     *
     * @return list<array{id: int, name: string, ready: int}>
     */
    public function searches(Team $team): array
    {
        return array_values(LeadSearch::query()
            ->where('team_id', $team->id)
            ->withCount(['leads as ready' => fn (Builder $q) => $q->whereNotNull('phone_e164')])
            ->latest('id')
            ->limit(100)
            ->get()
            ->filter(fn (LeadSearch $search) => $search->getAttribute('ready') > 0)
            ->map(fn (LeadSearch $search) => [
                'id' => $search->id,
                'name' => trim(implode(' in ', array_filter([$search->keyword, $search->location]))) ?: 'Imported leads',
                'ready' => (int) $search->getAttribute('ready'),
            ])
            ->all());
    }

    /**
     * Headline numbers shown before anyone is chosen.
     *
     * @return array{callable: int, no_email: int, with_preview: int, bad_number: int}
     */
    public function counts(Team $team): array
    {
        return [
            'callable' => $this->query($team)->count(),
            'no_email' => $this->query($team, ['no_email' => true])->count(),
            'with_preview' => $this->query($team, ['has_preview' => true])->count(),
            'bad_number' => $this->badNumberCount($team),
        ];
    }

    /**
     * Leads that have a phone value which could not be read as a number, so they can never be called.
     */
    public function badNumberCount(Team $team): int
    {
        return Lead::query()
            ->where('team_id', $team->id)
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->whereNull('phone_e164')
            ->count();
    }

    /**
     * The chosen leads: either the ticked ones, or everything matching the filters minus the unticked ones.
     *
     * @param  array{select_all?: bool, lead_ids?: list<int>, excluded_ids?: list<int>, filters?: array<string, mixed>}  $selection
     * @return list<int>
     */
    public function selected(Team $team, array $selection): array
    {
        $query = ($selection['select_all'] ?? false)
            ? $this->query($team, $selection['filters'] ?? [])->whereNotIn('id', $selection['excluded_ids'] ?? [])
            // Ticked by hand: any of this workspace's leads with a number, whatever their stage.
            : Lead::query()->where('team_id', $team->id)->whereNotNull('phone_e164')->whereIn('id', $selection['lead_ids'] ?? []);

        return array_values($query->orderBy('id')->limit(self::MAX_PER_ADD + 1)->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * Turn leads into callable numbers. Leads sharing a number share one entry, so a business is rung once.
     *
     * @param  list<int>  $leadIds
     * @return list<int> contact ids
     */
    public function contactsFor(Team $team, array $leadIds): array
    {
        $ids = [];

        foreach (array_chunk($leadIds, 500) as $chunk) {
            $leads = Lead::query()->where('team_id', $team->id)->whereNotNull('phone_e164')
                ->whereIn('id', $chunk)->orderBy('id')->get(['id', 'name', 'phone_e164']);

            foreach ($leads as $lead) {
                $contact = VoiceContact::query()->firstOrNew(['team_id' => $team->id, 'phone_e164' => $lead->phone_e164]);
                if (! $contact->lead_id) {
                    $contact->lead_id = $lead->id;
                }
                $contact->name = $contact->lead_id === $lead->id ? $lead->name : $contact->name;
                $contact->save();
                $ids[$contact->id] = $contact->id;
            }
        }

        return array_values($ids);
    }

    /** @return Builder<VoiceContact> */
    private function calledLeadIds(Team $team): Builder
    {
        return VoiceContact::query()
            ->where('team_id', $team->id)
            ->whereNotNull('lead_id')
            ->whereHas('sessions', fn (Builder $q) => $q->where('duration_seconds', '>', 0))
            ->select('lead_id');
    }
}

<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { formatRelativeTime } from '@/lib/format';
import { edit as editLead } from '@/routes/leads';
import { activity, index as sequencesIndex } from '@/routes/sequences';
import type { Paginated } from '@/types';

type Step = { position: number; subject: string; sent: number };
type Summary = {
    id: number;
    name: string;
    isActive: boolean;
    enrolled: number;
    active: number;
    completed: number;
    stopped: number;
    replied: number;
    emailsSent: number;
    steps: Step[];
};
type Enrollment = {
    id: number;
    leadId: number;
    leadName: string | null;
    leadEmail: string | null;
    sequenceName: string | null;
    status: 'active' | 'stopped' | 'completed';
    sent: number;
    totalSteps: number;
    lastSentAt: string | null;
    nextStepAt: string | null;
    stoppedReason: string | null;
    enrolledAt: string;
};

const props = defineProps<{
    totals: { enrolled: number; active: number; completed: number; stopped: number; replied: number; emailsSent: number };
    sequences: Summary[];
    filters: { sequence: number | null; status: string | null };
    enrollments: Paginated<Enrollment>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Follow-up sequences', href: '#' }, { title: 'Activity', href: '#' }] },
});

const page = usePage();
const teamSlug = computed(() => page.props.currentTeam?.slug ?? '');

const cards = computed(() => [
    { label: 'Enrolled', value: props.totals.enrolled },
    { label: 'Emails sent', value: props.totals.emailsSent },
    { label: 'Active now', value: props.totals.active },
    { label: 'Replied', value: props.totals.replied },
    { label: 'Completed', value: props.totals.completed },
    { label: 'Stopped', value: props.totals.stopped },
]);

const percent = (part: number, whole: number) => (whole > 0 ? Math.round((part / whole) * 100) : 0);

const statuses = ['active', 'completed', 'stopped'];

const filter = (changes: { sequence?: number | null; status?: string | null }) => {
    const next = { sequence: props.filters.sequence, status: props.filters.status, ...changes };

    router.get(
        activity.url(teamSlug.value),
        { sequence: next.sequence || undefined, status: next.status || undefined },
        { preserveScroll: true, preserveState: true },
    );
};

const statusVariant = (status: string) => (status === 'active' ? 'default' : 'secondary');
</script>

<template>
    <Head title="Sequence activity" />

    <div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <Heading
                title="Sequence activity"
                description="Who is enrolled, which emails went out, who replied, and why anyone stopped."
            />
            <Button variant="outline" size="sm" as-child>
                <Link :href="sequencesIndex.url(teamSlug)"><ArrowLeft /> Back to sequences</Link>
            </Button>
        </div>

        <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6" data-test="sequence-totals">
            <div v-for="card in cards" :key="card.label" class="panel p-4">
                <p class="text-xs text-muted-foreground">{{ card.label }}</p>
                <p class="mt-1 text-2xl font-semibold">{{ card.value }}</p>
            </div>
        </div>

        <section v-if="sequences.length" class="grid gap-4 lg:grid-cols-2">
            <div v-for="sequence in sequences" :key="sequence.id" class="panel grid gap-3 p-5">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-semibold">{{ sequence.name }}</h2>
                    <Badge :variant="sequence.isActive ? 'default' : 'secondary'">{{ sequence.isActive ? 'On' : 'Off' }}</Badge>
                </div>
                <p class="text-sm text-muted-foreground">
                    {{ sequence.enrolled }} enrolled · {{ sequence.active }} active · {{ sequence.replied }} replied
                    ({{ percent(sequence.replied, sequence.enrolled) }}%) · {{ sequence.completed }} completed · {{ sequence.stopped }} stopped
                </p>
                <ol class="grid gap-2">
                    <li v-for="step in sequence.steps" :key="step.position" class="grid gap-1 text-sm">
                        <div class="flex justify-between gap-3">
                            <span class="truncate">Email {{ step.position + 1 }}: {{ step.subject }}</span>
                            <span class="shrink-0 text-muted-foreground">{{ step.sent }} sent</span>
                        </div>
                        <div class="h-2 overflow-hidden rounded-full bg-muted">
                            <div class="h-full rounded-full bg-primary" :style="{ width: percent(step.sent, sequence.enrolled) + '%' }" />
                        </div>
                    </li>
                </ol>
            </div>
        </section>

        <section class="grid gap-3">
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <select
                    class="rounded-md border border-input bg-transparent px-3 py-2"
                    aria-label="Sequence"
                    :value="filters.sequence ?? ''"
                    @change="filter({ sequence: Number(($event.target as HTMLSelectElement).value) || null })"
                >
                    <option value="">All sequences</option>
                    <option v-for="sequence in sequences" :key="sequence.id" :value="sequence.id">{{ sequence.name }}</option>
                </select>
                <select
                    class="rounded-md border border-input bg-transparent px-3 py-2"
                    aria-label="Status"
                    :value="filters.status ?? ''"
                    @change="filter({ status: ($event.target as HTMLSelectElement).value || null })"
                >
                    <option value="">Any status</option>
                    <option v-for="status in statuses" :key="status" :value="status">{{ status }}</option>
                </select>
            </div>

            <EmptyState
                v-if="!enrollments.data.length"
                title="No one is enrolled yet"
                description="Enroll leads in a sequence from their profile and every send and reply shows up here."
            />

            <div v-else class="panel overflow-x-auto">
                <table class="w-full min-w-[44rem] text-sm">
                    <thead class="border-b border-border text-left text-xs text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Lead</th>
                            <th class="px-4 py-3 font-medium">Sequence</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium">Progress</th>
                            <th class="px-4 py-3 font-medium">Last email</th>
                            <th class="px-4 py-3 font-medium">Next email</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="enrollment in enrollments.data" :key="enrollment.id" class="border-b border-border/50 align-top last:border-0">
                            <td class="px-4 py-3">
                                <Link :href="editLead.url({ current_team: teamSlug, lead: enrollment.leadId })" class="font-medium hover:underline">
                                    {{ enrollment.leadName ?? 'Lead' }}
                                </Link>
                                <p class="text-xs text-muted-foreground">{{ enrollment.leadEmail }}</p>
                            </td>
                            <td class="px-4 py-3">{{ enrollment.sequenceName }}</td>
                            <td class="px-4 py-3">
                                <Badge :variant="statusVariant(enrollment.status)" class="capitalize">{{ enrollment.status }}</Badge>
                                <p v-if="enrollment.stoppedReason" class="mt-1 max-w-48 text-xs text-muted-foreground">{{ enrollment.stoppedReason }}</p>
                            </td>
                            <td class="px-4 py-3">{{ enrollment.sent }} of {{ enrollment.totalSteps }} sent</td>
                            <td class="px-4 py-3">{{ enrollment.lastSentAt ? formatRelativeTime(enrollment.lastSentAt) : 'Not yet' }}</td>
                            <td class="px-4 py-3">{{ enrollment.status === 'active' && enrollment.nextStepAt ? formatRelativeTime(enrollment.nextStepAt) : '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <PaginationBar :paginator="enrollments" />
        </section>
    </div>
</template>

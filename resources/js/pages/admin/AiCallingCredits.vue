<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { dashboard as adminDashboard } from '@/routes/admin';
import { credits as creditsPage, settings } from '@/routes/admin/ai-calling';
import { store } from '@/routes/admin/ai-calling/credits';

const props = defineProps<{
    workspaces: {
        id: number;
        name: string;
        email: string | null;
        balance: number;
    }[];
    recent: {
        id: number;
        workspace: string | null;
        credits: number;
        description: string | null;
        at: string | null;
    }[];
    q: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: adminDashboard() },
            { title: 'AI Calling', href: settings() },
            { title: 'Credits', href: creditsPage() },
        ],
    },
});

const search = ref(props.q);
const form = useForm({
    team_id: null as number | null,
    credits: '' as string | number,
    note: '',
});
const selected = computed(() =>
    props.workspaces.find((w) => w.id === form.team_id),
);

function find() {
    form.team_id = null;
    router.get(creditsPage.url(), search.value ? { q: search.value } : {}, {
        preserveState: true,
    });
}

function grant() {
    form.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => form.reset('credits', 'note'),
    });
}

const when = (iso: string | null) =>
    iso ? new Date(iso).toLocaleString() : '';
const field = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
</script>

<template>
    <Head title="AI Calling credits" />

    <div class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="AI Calling credits"
                description="Add calling credits to a workspace, or enter a negative amount to correct a balance."
            />
            <Button as-child variant="outline">
                <Link :href="settings()">Calling settings</Link>
            </Button>
        </div>

        <form class="flex gap-2" @submit.prevent="find">
            <input
                v-model="search"
                type="search"
                placeholder="Search by workspace name or email"
                aria-label="Search workspaces"
                :class="field"
            />
            <Button type="submit" variant="outline">Search</Button>
        </form>

        <div class="grid items-start gap-6 md:grid-cols-2">
            <ul class="max-h-96 divide-y overflow-y-auto panel">
                <li
                    v-if="!workspaces.length"
                    class="p-4 text-sm text-muted-foreground"
                >
                    No workspaces found.
                </li>
                <li v-for="w in workspaces" :key="w.id">
                    <button
                        type="button"
                        :aria-pressed="form.team_id === w.id"
                        class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left text-sm hover:bg-muted/50"
                        :class="{ 'bg-primary/10': form.team_id === w.id }"
                        @click="form.team_id = w.id"
                    >
                        <span class="min-w-0">
                            <span class="block truncate font-medium">{{
                                w.name
                            }}</span>
                            <span
                                v-if="w.email"
                                class="block truncate text-xs text-muted-foreground"
                                >{{ w.email }}</span
                            >
                        </span>
                        <span class="shrink-0 text-muted-foreground"
                            >{{ w.balance.toLocaleString() }} credits</span
                        >
                    </button>
                </li>
            </ul>

            <form class="space-y-3 panel p-5" @submit.prevent="grant">
                <h2 class="font-semibold">
                    {{ selected?.name ?? 'Choose a workspace' }}
                </h2>
                <label class="block text-sm font-medium">
                    Credits
                    <input
                        v-model="form.credits"
                        type="number"
                        step="1"
                        :class="field"
                        class="mt-1"
                    />
                </label>
                <label class="block text-sm font-medium">
                    Note (optional)
                    <input
                        v-model="form.note"
                        maxlength="120"
                        :class="field"
                        class="mt-1"
                    />
                </label>
                <p
                    v-if="form.errors.credits || form.errors.team_id"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ form.errors.credits || form.errors.team_id }}
                </p>
                <Button
                    type="submit"
                    :disabled="
                        form.processing || !form.team_id || !form.credits
                    "
                >
                    {{ form.processing ? 'Saving…' : 'Apply' }}
                </Button>
            </form>
        </div>

        <section class="space-y-2">
            <h2 class="font-semibold">Recent credit changes</h2>
            <ul class="divide-y panel">
                <li
                    v-if="!recent.length"
                    class="p-4 text-sm text-muted-foreground"
                >
                    Nothing yet.
                </li>
                <li
                    v-for="r in recent"
                    :key="r.id"
                    class="flex items-center justify-between gap-3 px-4 py-3 text-sm"
                >
                    <div class="min-w-0">
                        <div>
                            {{ r.workspace }}
                            <span class="text-muted-foreground"
                                >· {{ r.description }}</span
                            >
                        </div>
                        <div class="text-xs text-muted-foreground">
                            {{ when(r.at) }}
                        </div>
                    </div>
                    <div class="font-medium tabular-nums">
                        {{ r.credits > 0 ? '+' : '' }}{{ r.credits }}
                    </div>
                </li>
            </ul>
        </section>
    </div>
</template>

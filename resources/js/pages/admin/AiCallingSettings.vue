<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import PaginationBar from '@/components/admin/PaginationBar.vue';
import AppSelect from '@/components/ai-calling/AppSelect.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { dashboard as adminDashboard } from '@/routes/admin';
import { credits, settings as settingsPage } from '@/routes/admin/ai-calling';
import {
    bulk as bulkAccounts,
    update as updateAccount,
} from '@/routes/admin/ai-calling/accounts';
import { update as updateSettings } from '@/routes/admin/ai-calling/settings';
import { update as updateWorkspace } from '@/routes/admin/ai-calling/workspaces';
import type { Paginated } from '@/types';
import { Check, ChevronDown, TriangleAlert } from '@lucide/vue';

interface Setting {
    key: string;
    type: 'bool' | 'int' | 'float' | 'string';
    group: string;
    label: string;
    hint: string;
    value: unknown;
    customised: boolean;
}

interface Workspace {
    id: number;
    name: string;
    balance: number;
    unlimited: 'default' | 'on' | 'off';
    max_numbers: number | null;
}

interface Account {
    id: number;
    name: string;
    email: string;
    enabled: boolean;
    workspaces: Workspace[];
}

interface Failure {
    id: number;
    at: string;
    workspace: string | null;
    summary: string;
    error: string | null;
}

const props = defineProps<{
    settings: Setting[];
    accounts: Paginated<Account>;
    q: string;
    only: 'all' | 'off';
    off_count: number;
    matching_total: number;
    failures: Paginated<Failure>;
    status: { voice: boolean; numbers: boolean; public_address: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: adminDashboard() },
            { title: 'AI Calling', href: settingsPage() },
        ],
    },
});

const available = computed(
    () => !!props.settings.find((s) => s.key === 'enabled')?.value,
);

const connections = computed(() => [
    {
        label: 'Voice agent service (Retell)',
        ok: props.status.voice,
        fix: 'Add RETELL_API_KEY to the .env file.',
    },
    {
        label: 'Phone numbers (Zernio)',
        ok: props.status.numbers,
        fix: 'Add ZERNIO_API_KEY to the .env file.',
    },
]);

function setAvailable(enabled: boolean) {
    if (
        !enabled &&
        !confirm(
            'Switch AI Calling off for everyone? It disappears from every account and no calls are placed.',
        )
    ) {
        return;
    }

    router.put(updateSettings.url(), { enabled }, { preserveScroll: true });
}

function setAccount(account: Account, enabled: boolean) {
    router.put(
        updateAccount.url(account.id),
        { enabled },
        { preserveScroll: true },
    );
}

const selected = ref<number[]>([]);
const selectAllMatching = ref(false);

const pageIds = computed(() => props.accounts.data.map((a) => a.id));
const pageAllSelected = computed(
    () =>
        pageIds.value.length > 0 &&
        pageIds.value.every((id) => selected.value.includes(id)),
);
const selectionCount = computed(() =>
    selectAllMatching.value ? props.matching_total : selected.value.length,
);
const canSelectAllMatching = computed(
    () =>
        pageAllSelected.value &&
        !selectAllMatching.value &&
        props.matching_total > pageIds.value.length,
);

function toggleRow(id: number) {
    selectAllMatching.value = false;
    selected.value = selected.value.includes(id)
        ? selected.value.filter((x) => x !== id)
        : [...selected.value, id];
}

function togglePage() {
    selectAllMatching.value = false;
    selected.value = pageAllSelected.value
        ? selected.value.filter((id) => !pageIds.value.includes(id))
        : [...new Set([...selected.value, ...pageIds.value])];
}

function clearSelection() {
    selected.value = [];
    selectAllMatching.value = false;
}

watch(
    () => props.accounts,
    () => {
        // A new page or search starts with nothing ticked, so nobody is switched by accident.
        clearSelection();
    },
);

function setSelected(enabled: boolean) {
    const count = selectionCount.value;
    const noun = count === 1 ? 'account' : 'accounts';

    if (
        !enabled &&
        !confirm(
            `Switch AI Calling off for ${count} ${noun}? It will disappear from ${count === 1 ? 'that account' : 'those accounts'}, including every workspace ${count === 1 ? 'it owns' : 'they own'}.`,
        )
    ) {
        return;
    }

    router.post(
        bulkAccounts.url(),
        {
            enabled,
            scope: selectAllMatching.value ? 'matching' : 'selected',
            ids: selectAllMatching.value ? [] : selected.value,
            q: props.q,
            only: props.only,
        },
        {
            preserveScroll: true,
            onSuccess: () => clearSelection(),
        },
    );
}

const search = ref(props.q);

function find(only: 'all' | 'off' = props.only) {
    router.get(
        settingsPage.url(),
        {
            ...(search.value ? { q: search.value } : {}),
            ...(only === 'off' && !search.value ? { only } : {}),
        },
        { preserveScroll: true, preserveState: true },
    );
}

const opened = ref<number | null>(null);
const plans = reactive<
    Record<number, { unlimited: string; max_numbers: string | number }>
>({});

watch(
    () => props.accounts,
    (accounts) => {
        for (const account of accounts.data) {
            for (const w of account.workspaces) {
                plans[w.id] = {
                    unlimited: w.unlimited,
                    max_numbers: w.max_numbers ?? '',
                };
            }
        }
    },
    { immediate: true },
);

function savePlan(workspace: Workspace) {
    const plan = plans[workspace.id];

    router.put(
        updateWorkspace.url(workspace.id),
        {
            unlimited: plan.unlimited,
            max_numbers: plan.max_numbers === '' ? null : plan.max_numbers,
        },
        { preserveScroll: true },
    );
}

const groups = [
    { key: 'plan', title: 'Plan', blurb: 'How calling is paid for.' },
    {
        key: 'numbers',
        title: 'Phone numbers',
        blurb: 'What customers can do with numbers.',
    },
    {
        key: 'pricing',
        title: 'Pricing',
        blurb: 'How call cost turns into credits.',
    },
    {
        key: 'capacity',
        title: 'Capacity',
        blurb: 'Limits that protect your provider plan.',
    },
    {
        key: 'links',
        title: 'Customer links',
        blurb: 'Shown on the customer Credits page.',
    },
];

// The master switch has its own card and saves at once.
const editable = computed(() =>
    props.settings.filter((s) => s.key !== 'enabled'),
);
const saved = (s: Setting) => s.value ?? (s.type === 'bool' ? false : '');
const values = reactive<Record<string, unknown>>({});

watch(
    () => props.settings,
    (settings, before) => {
        for (const s of settings) {
            const old = before?.find((b) => b.key === s.key);

            // An unsaved edit survives the page being refreshed by another switch.
            if (!old || old.value !== s.value) {
                values[s.key] = saved(s);
            }
        }
    },
    { immediate: true },
);

const changed = computed(() =>
    editable.value.filter((s) => values[s.key] !== saved(s)),
);
const saving = ref(false);

function save() {
    router.put(
        updateSettings.url(),
        Object.fromEntries(
            changed.value.map((s) => [
                s.key,
                values[s.key] === '' ? null : (values[s.key] as string),
            ]),
        ),
        {
            preserveScroll: true,
            onStart: () => (saving.value = true),
            onFinish: () => (saving.value = false),
        },
    );
}

function resetToDefault(key: string) {
    router.put(updateSettings.url(), { [key]: null }, { preserveScroll: true });
}

const when = (iso: string) => new Date(iso).toLocaleString();

const field = 'h-9 rounded-md border bg-background px-3 text-sm';
</script>

<template>
    <Head title="AI Calling" />

    <div class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="AI Calling"
                description="Who can use calling, what it costs and the limits it runs within. Changes apply straight away."
            />
            <Button as-child variant="outline">
                <Link :href="credits()">Calling credits</Link>
            </Button>
        </div>

        <section class="flex flex-wrap items-center gap-4 panel p-5">
            <div class="min-w-0 flex-1 basis-64">
                <h2 class="font-semibold">
                    AI Calling is {{ available ? 'on' : 'off' }} for the
                    platform
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        available
                            ? 'Every account has it, except the ones switched off below.'
                            : 'Nobody sees it and no calls are placed.'
                    }}
                </p>
            </div>
            <Switch
                :model-value="available"
                aria-label="AI Calling for the platform"
                data-test="ai-calling-available"
                @update:model-value="setAvailable"
            />
        </section>

        <section class="space-y-3 panel p-5">
            <h2 class="font-semibold">Connections</h2>
            <ul class="space-y-2 text-sm">
                <li
                    v-for="c in connections"
                    :key="c.label"
                    class="flex flex-wrap items-center gap-2"
                >
                    <Check v-if="c.ok" class="size-4 text-emerald-600" />
                    <TriangleAlert v-else class="size-4 text-amber-600" />
                    <span class="font-medium">{{ c.label }}</span>
                    <span class="text-muted-foreground">{{
                        c.ok ? 'Key added' : c.fix
                    }}</span>
                </li>
            </ul>
            <p
                v-if="!status.public_address"
                class="text-xs text-muted-foreground"
            >
                This server's web address is not public, so call results are
                collected every minute instead of arriving straight away. The
                scheduler and the queue worker must be running. After moving to
                a public address, publish each voice agent again.
            </p>
        </section>

        <section class="panel">
            <header class="space-y-3 border-b p-5">
                <div>
                    <h2 class="font-semibold">Accounts</h2>
                    <p class="text-sm text-muted-foreground">
                        Switch an account off and AI Calling disappears from it,
                        including every workspace it owns.
                    </p>
                </div>
                <form class="flex flex-wrap gap-2" @submit.prevent="find('all')">
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Search by name or email"
                        aria-label="Search accounts"
                        :class="field"
                        class="min-w-48 flex-1"
                    />
                    <Button type="submit" variant="outline">Search</Button>
                    <Button
                        type="button"
                        :variant="only === 'all' ? 'default' : 'outline'"
                        @click="find('all')"
                        >All</Button
                    >
                    <Button
                        type="button"
                        :variant="only === 'off' ? 'default' : 'outline'"
                        :disabled="!!q"
                        :title="q ? 'Clear the search to list only switched-off accounts' : undefined"
                        @click="find('off')"
                        >Only switched off ({{ off_count }})</Button
                    >
                </form>
            </header>

            <div
                v-if="selected.length || selectAllMatching"
                class="flex flex-wrap items-center gap-3 border-b bg-primary/5 px-5 py-3"
                data-test="bulk-bar"
            >
                <p class="text-sm font-medium">
                    {{ selectionCount.toLocaleString() }}
                    {{ selectionCount === 1 ? 'account' : 'accounts' }} selected
                </p>
                <button
                    v-if="canSelectAllMatching"
                    type="button"
                    class="text-sm text-primary underline underline-offset-4"
                    data-test="select-all-matching"
                    @click="selectAllMatching = true"
                >
                    Select all {{ matching_total.toLocaleString() }} matching accounts
                </button>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button type="button" size="sm" variant="outline" @click="clearSelection">
                        Clear
                    </Button>
                    <Button type="button" size="sm" data-test="bulk-on" @click="setSelected(true)">
                        Turn on
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="destructive"
                        data-test="bulk-off"
                        @click="setSelected(false)"
                    >
                        Turn off
                    </Button>
                </div>
            </div>

            <p
                class="border-b px-5 py-2 text-sm text-muted-foreground"
                data-test="account-list-status"
            >
                <template v-if="q">
                    Searching all accounts, on and off, for “{{ q }}”.
                    <button
                        type="button"
                        class="text-primary underline underline-offset-4"
                        @click="search = ''; find('all')"
                    >
                        Clear search
                    </button>
                </template>
                <template v-else-if="only === 'off'">
                    Showing only accounts with AI Calling switched off.
                </template>
                <template v-else>
                    Showing all accounts. Each row shows whether AI Calling is on or off.
                </template>
            </p>

            <p
                v-if="!accounts.data.length"
                class="p-6 text-center text-sm text-muted-foreground"
            >
                {{ q ? 'No account matches that search.' : only === 'off' ? 'No accounts have AI Calling switched off.' : 'No accounts yet.' }}
            </p>
            <div
                v-else
                class="flex items-center gap-3 border-b px-5 py-2 text-xs font-medium text-muted-foreground"
            >
                <input
                    type="checkbox"
                    class="size-4"
                    :checked="pageAllSelected"
                    aria-label="Select every account on this page"
                    data-test="select-page"
                    @change="togglePage"
                />
                <span>Select this page</span>
            </div>
            <ul v-if="accounts.data.length" class="divide-y">
                <li
                    v-for="a in accounts.data"
                    :key="a.id"
                    data-test="ai-calling-account"
                >
                    <div class="flex flex-wrap items-center gap-3 px-5 py-3">
                        <input
                            type="checkbox"
                            class="size-4"
                            :checked="selected.includes(a.id) || selectAllMatching"
                            :aria-label="`Select ${a.name}`"
                            @change="toggleRow(a.id)"
                        />
                        <div class="min-w-0 flex-1 basis-56">
                            <div class="truncate text-sm font-medium">
                                {{ a.name }}
                            </div>
                            <div class="truncate text-xs text-muted-foreground">
                                {{ a.email }}
                            </div>
                        </div>
                        <Button
                            v-if="a.workspaces.length"
                            type="button"
                            size="sm"
                            variant="ghost"
                            :aria-expanded="opened === a.id"
                            @click="opened = opened === a.id ? null : a.id"
                        >
                            Plan and numbers
                            <ChevronDown
                                class="size-4 transition-transform"
                                :class="{ 'rotate-180': opened === a.id }"
                            />
                        </Button>
                        <span
                            class="w-8 text-right text-xs font-medium"
                            :class="
                                a.enabled
                                    ? 'text-emerald-600'
                                    : 'text-muted-foreground'
                            "
                            >{{ a.enabled ? 'On' : 'Off' }}</span
                        >
                        <Switch
                            :model-value="a.enabled"
                            :aria-label="`AI Calling for ${a.name}`"
                            @update:model-value="
                                (on: boolean) => setAccount(a, on)
                            "
                        />
                    </div>
                    <div
                        v-if="opened === a.id"
                        class="space-y-3 border-t bg-muted/30 px-5 py-4"
                    >
                        <div
                            v-for="w in a.workspaces"
                            :key="w.id"
                            class="flex flex-wrap items-end gap-3"
                        >
                            <div class="min-w-0 flex-1 basis-40">
                                <div class="truncate text-sm font-medium">
                                    {{ w.name }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ w.balance.toLocaleString() }} credits
                                </div>
                            </div>
                            <label class="text-xs font-medium">
                                Calling plan
                                <AppSelect
                                    v-model="plans[w.id].unlimited"
                                    :class="field"
                                    class="mt-1 w-44"
                                >
                                    <option value="default">
                                        Follow platform
                                    </option>
                                    <option value="on">Unlimited</option>
                                    <option value="off">Uses credits</option>
                                </AppSelect>
                            </label>
                            <label class="text-xs font-medium">
                                Most numbers
                                <input
                                    v-model="plans[w.id].max_numbers"
                                    type="number"
                                    min="0"
                                    placeholder="Default"
                                    :class="field"
                                    class="mt-1 block w-28"
                                />
                            </label>
                            <Button size="sm" @click="savePlan(w)">Save</Button>
                        </div>
                    </div>
                </li>
            </ul>
            <div v-if="accounts.last_page > 1" class="border-t p-4">
                <PaginationBar :paginator="accounts" />
            </div>
        </section>

        <section class="panel">
            <header class="border-b p-5">
                <h2 class="font-semibold">Errors</h2>
                <p class="text-sm text-muted-foreground">
                    What failed in any workspace, newest first. Customers do not
                    see these.
                </p>
            </header>
            <p
                v-if="!failures.data.length"
                class="p-6 text-center text-sm text-muted-foreground"
            >
                No errors recorded.
            </p>
            <ul v-else class="divide-y">
                <li
                    v-for="f in failures.data"
                    :key="f.id"
                    class="px-5 py-3 text-sm"
                >
                    <div class="font-medium break-words">{{ f.summary }}</div>
                    <div
                        v-if="f.error"
                        class="text-xs break-all text-destructive"
                    >
                        {{ f.error }}
                    </div>
                    <div class="text-xs text-muted-foreground">
                        {{ f.workspace ?? 'Deleted workspace' }} ·
                        {{ when(f.at) }}
                    </div>
                </li>
            </ul>
            <div v-if="failures.last_page > 1" class="border-t p-4">
                <PaginationBar :paginator="failures" />
            </div>
        </section>

        <section v-for="g in groups" :key="g.key" class="panel">
            <header class="border-b p-5">
                <h2 class="font-semibold">{{ g.title }}</h2>
                <p class="text-sm text-muted-foreground">{{ g.blurb }}</p>
            </header>
            <div class="divide-y">
                <div
                    v-for="s in editable.filter((x) => x.group === g.key)"
                    :key="s.key"
                    class="flex flex-wrap items-center justify-between gap-4 px-5 py-4"
                >
                    <div class="min-w-0 flex-1 basis-64">
                        <div class="text-sm font-medium">{{ s.label }}</div>
                        <div class="text-xs text-muted-foreground">
                            {{ s.hint }}
                        </div>
                        <button
                            v-if="s.customised"
                            type="button"
                            class="mt-1 text-xs text-primary hover:underline"
                            @click="resetToDefault(s.key)"
                        >
                            Use built-in default
                        </button>
                    </div>
                    <Switch
                        v-if="s.type === 'bool'"
                        :model-value="Boolean(values[s.key])"
                        :aria-label="s.label"
                        @update:model-value="
                            (v: boolean) => (values[s.key] = v)
                        "
                    />
                    <input
                        v-else
                        v-model="values[s.key] as string"
                        :type="s.type === 'string' ? 'text' : 'number'"
                        :step="s.type === 'float' ? '0.01' : '1'"
                        :min="s.type === 'string' ? undefined : 0"
                        :aria-label="s.label"
                        :class="field"
                        class="w-56"
                    />
                </div>
            </div>
        </section>

        <div
            class="sticky bottom-0 -mx-4 flex items-center justify-between gap-3 border-t bg-background/95 px-4 py-3 backdrop-blur md:-mx-6 md:px-6"
        >
            <span class="text-sm text-muted-foreground">
                {{
                    changed.length
                        ? `${changed.length} unsaved ${changed.length === 1 ? 'change' : 'changes'}`
                        : 'No unsaved changes'
                }}
            </span>
            <Button :disabled="!changed.length || saving" @click="save">
                {{ saving ? 'Saving…' : 'Save changes' }}
            </Button>
        </div>
    </div>
</template>

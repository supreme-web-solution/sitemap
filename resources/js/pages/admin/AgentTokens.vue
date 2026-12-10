<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import AppSelect from '@/components/ai-calling/AppSelect.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard as adminDashboard } from '@/routes/admin';

interface AgentKeyRow {
    id: number;
    name: string;
    prefix: string;
    team: string | null;
    limits: { lead_searches: number; audits: number; site_generations: number };
    used: { lead_searches: number; audits: number; site_generations: number };
    expires_at: string | null;
    last_used_at: string | null;
    active: boolean;
    revoked: boolean;
}

const props = defineProps<{
    tokens: AgentKeyRow[];
    teams: { id: number; name: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: adminDashboard() },
            { title: 'Agent API', href: '/admin/agent-tokens' },
        ],
    },
});

const form = reactive({
    team_id: props.teams[0]?.id ?? null,
    name: '',
    max_lead_searches: 10,
    max_audits: 20,
    max_site_generations: 5,
    expires_at: '',
});
const errors = ref<Record<string, string>>({});
const creating = ref(false);
const newKey = ref<{ key: string; name: string } | null>(null);
const copied = ref(false);

function create() {
    creating.value = true;
    errors.value = {};
    router.post(
        '/admin/agent-tokens',
        { ...form, expires_at: form.expires_at || null },
        {
            preserveScroll: true,
            onError: (e) => (errors.value = e as Record<string, string>),
            onFlash: (flash) => {
                const key = flash?.agent_key as { key: string; name: string } | undefined;
                if (key) {
                    newKey.value = key;
                    copied.value = false;
                }
            },
            onSuccess: () => (form.name = ''),
            onFinish: () => (creating.value = false),
        },
    );
}

async function copyKey() {
    if (!newKey.value) return;
    await navigator.clipboard.writeText(newKey.value.key);
    copied.value = true;
}

function revoke(token: AgentKeyRow) {
    if (!confirm(`Revoke "${token.name}"? Any agent using it is refused from now on.`)) return;
    router.delete(`/admin/agent-tokens/${token.id}`, { preserveScroll: true });
}

function remove(token: AgentKeyRow) {
    if (!confirm(`Delete "${token.name}" from the list? This can't be undone.`)) return;
    router.delete(`/admin/agent-tokens/${token.id}/delete`, { preserveScroll: true });
}

const field = 'h-9 w-full rounded-lg border bg-background px-3 text-sm';
</script>

<template>
    <Head title="Agent API" />

    <div class="flex flex-col gap-6 p-6">
        <Heading
            title="Agent API keys"
            description="A key lets an outside agent run lead search, audits, site previews and pitch drafts for one workspace, within the limits you set. Agents can't send anything to businesses from here."
        />

        <div
            v-if="newKey"
            class="rounded-2xl border border-primary/40 bg-primary/5 p-5"
            data-test="new-agent-key"
        >
            <p class="font-medium">Copy this key for “{{ newKey.name }}” now. It won't be shown again.</p>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <code class="break-all rounded bg-background px-3 py-2 text-sm">{{ newKey.key }}</code>
                <Button type="button" size="sm" variant="outline" @click="copyKey">
                    {{ copied ? 'Copied' : 'Copy key' }}
                </Button>
                <Button type="button" size="sm" variant="ghost" @click="newKey = null">Done</Button>
            </div>
        </div>

        <section class="rounded-2xl border bg-card p-5">
            <h2 class="font-semibold">Create a key</h2>
            <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="create">
                <div class="grid gap-1">
                    <Label for="agent-team">Workspace</Label>
                    <AppSelect id="agent-team" v-model="form.team_id" aria-label="Workspace" :class="field">
                        <option v-for="team in teams" :key="team.id" :value="team.id">{{ team.name }}</option>
                    </AppSelect>
                    <p v-if="errors.team_id" class="text-xs text-destructive">{{ errors.team_id }}</p>
                </div>
                <div class="grid gap-1">
                    <Label for="agent-name">Name</Label>
                    <Input id="agent-name" v-model="form.name" placeholder="Agentplace demo" />
                    <p v-if="errors.name" class="text-xs text-destructive">{{ errors.name }}</p>
                </div>
                <div class="grid gap-1">
                    <Label for="agent-searches">Lead searches allowed</Label>
                    <Input id="agent-searches" v-model.number="form.max_lead_searches" type="number" min="0" />
                </div>
                <div class="grid gap-1">
                    <Label for="agent-audits">Website audits allowed</Label>
                    <Input id="agent-audits" v-model.number="form.max_audits" type="number" min="0" />
                </div>
                <div class="grid gap-1">
                    <Label for="agent-sites">Site previews allowed</Label>
                    <Input id="agent-sites" v-model.number="form.max_site_generations" type="number" min="0" />
                </div>
                <div class="grid gap-1">
                    <Label for="agent-expires">Expires on (optional)</Label>
                    <Input id="agent-expires" v-model="form.expires_at" type="date" />
                    <p v-if="errors.expires_at" class="text-xs text-destructive">{{ errors.expires_at }}</p>
                </div>
                <div class="sm:col-span-2">
                    <Button type="submit" :disabled="creating || !form.team_id || !form.name">Create key</Button>
                </div>
            </form>
        </section>

        <section class="rounded-2xl border bg-card">
            <div class="border-b px-5 py-3 font-semibold">Keys</div>
            <p v-if="!tokens.length" class="p-6 text-center text-sm text-muted-foreground">No keys yet.</p>
            <ul class="divide-y">
                <li v-for="token in tokens" :key="token.id" class="flex flex-wrap items-center gap-4 px-5 py-4" data-test="agent-key-row">
                    <div class="min-w-64 flex-1">
                        <p class="font-medium">{{ token.name }} <span class="text-sm font-normal text-muted-foreground">· {{ token.team }}</span></p>
                        <p class="text-xs text-muted-foreground">
                            Key starts {{ token.prefix }}… ·
                            <span :class="token.revoked ? 'text-destructive' : token.active ? '' : 'text-destructive'">
                                {{ token.revoked ? 'Revoked' : token.active ? 'Active' : 'Expired' }}
                            </span>
                            · {{ token.last_used_at ? 'last used ' + token.last_used_at : 'not used yet' }}
                            <template v-if="token.expires_at"> · expires {{ token.expires_at }}</template>
                        </p>
                    </div>
                    <div class="text-sm tabular-nums text-muted-foreground">
                        Searches {{ token.used.lead_searches }}/{{ token.limits.lead_searches }} ·
                        Audits {{ token.used.audits }}/{{ token.limits.audits }} ·
                        Previews {{ token.used.site_generations }}/{{ token.limits.site_generations }}
                    </div>
                    <Button
                        v-if="!token.revoked"
                        type="button"
                        size="sm"
                        variant="ghost"
                        class="text-destructive"
                        @click="revoke(token)"
                    >
                        Revoke
                    </Button>
                    <Button
                        v-else
                        type="button"
                        size="sm"
                        variant="ghost"
                        class="text-destructive"
                        @click="remove(token)"
                    >
                        Delete
                    </Button>
                </li>
            </ul>
        </section>
    </div>
</template>

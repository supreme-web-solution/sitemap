<script setup lang="ts">
import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { ArrowLeft, LoaderCircle, MessageSquareText, Plus, Search, Trash2 } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatRelativeTime, scheduledLabel } from '@/lib/format';
import { destroy as removeConsent, store as recordConsent } from '@/routes/leads/consent';
import { edit as editLead } from '@/routes/leads';
import { store as sendMessage } from '@/routes/leads/messages';
import { index as messagingIndex, inbox } from '@/routes/messaging';
import { destroy as deleteChat, start as startChat } from '@/routes/messaging/inbox';

type Conversation = {
    leadId: number;
    name: string;
    phone: string;
    preview: string;
    fromThem: boolean;
    at: string;
    unread: number;
};

type Thread = {
    id: number;
    name: string;
    phone: string | null;
    consentAt: string | null;
    optedOutAt: string | null;
    messages: { id: number; direction: string; status: string; body: string; error: string | null; sendAfter: string | null; at: string }[];
};

const props = defineProps<{
    available: boolean;
    connected: boolean;
    search: string;
    unreadTotal: number;
    conversations: { data: Conversation[]; next_page_url: string | null; prev_page_url: string | null };
    selected: Thread | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'WhatsApp inbox', href: '#' }] },
});

const page = usePage();
const teamSlug = computed(() => page.props.currentTeam?.slug ?? '');
const query = ref(props.search);
const scroller = ref<HTMLElement | null>(null);
const form = useForm({ body: '' });
const newChatOpen = ref(false);
const newChat = useForm({ phone: '', name: '', agreed: false });

const removeChat = () => {
    if (props.selected && confirm(`Delete your WhatsApp conversation with ${props.selected.name}? The lead stays in your list.`)) {
        router.delete(deleteChat.url({ current_team: teamSlug.value, lead: props.selected.id }));
    }
};

const beginChat = () => {
    newChat.post(startChat.url(teamSlug.value), {
        onSuccess: () => {
            newChat.reset();
            newChatOpen.value = false;
        },
    });
};

const palette = ['#7c3aed', '#0891b2', '#059669', '#d97706', '#db2777', '#4f46e5'];
const colorFor = (name: string) => palette[[...name].reduce((sum, char) => sum + char.charCodeAt(0), 0) % palette.length];
const initials = (name: string) => name.split(/\s+/).filter(Boolean).slice(0, 2).map((word) => word[0]?.toUpperCase()).join('') || '?';

const open = (leadId: number) => {
    router.get(inbox.url(teamSlug.value), { lead: leadId, search: query.value || undefined }, { preserveScroll: true, preserveState: true, replace: true });
};

const back = () => {
    router.get(inbox.url(teamSlug.value), { search: query.value || undefined }, { preserveState: true, replace: true });
};

let timer: ReturnType<typeof setTimeout>;
watch(query, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        router.get(inbox.url(teamSlug.value), { lead: props.selected?.id, search: value || undefined }, { preserveState: true, replace: true });
    }, 300);
});

usePoll(15000, { only: ['conversations', 'selected', 'unreadTotal'] });

const args = computed(() => ({ current_team: teamSlug.value, lead: props.selected?.id ?? 0 }));
const canSend = computed(() => props.connected && props.selected && props.selected.phone && props.selected.consentAt && !props.selected.optedOutAt);

const send = () => {
    form.post(sendMessage.url(args.value), { preserveScroll: true, onSuccess: () => form.reset('body') });
};

watch(
    () => [props.selected?.id, props.selected?.messages.length],
    () => nextTick(() => scroller.value?.scrollTo({ top: scroller.value.scrollHeight })),
    { immediate: true },
);

const statusClass: Record<string, string> = {
    queued: 'text-amber-600',
    sent: 'text-muted-foreground',
    delivered: 'text-emerald-600',
    failed: 'text-rose-600',
};
</script>

<template>
    <Head title="WhatsApp inbox" />

    <div class="flex h-[calc(100dvh-5rem)] min-h-[30rem] flex-col gap-3 p-4">
        <div class="flex shrink-0 flex-wrap items-center gap-2">
            <h1 class="text-xl font-semibold">WhatsApp inbox</h1>
            <span v-if="unreadTotal > 0" class="rounded-full bg-primary px-2 py-0.5 text-[11px] font-semibold text-primary-foreground">
                {{ unreadTotal }} unread
            </span>
            <Button v-if="available && connected" size="sm" class="ml-auto" @click="newChatOpen = true">
                <Plus /> New chat
            </Button>
            <Link v-if="available && !connected" :href="messagingIndex.url(teamSlug)" class="text-sm text-amber-600 underline">
                Connect WhatsApp to start
            </Link>
        </div>

        <Dialog v-model:open="newChatOpen">
            <DialogContent class="max-w-md" data-test="new-chat-dialog">
                <DialogHeader>
                    <DialogTitle>Start a WhatsApp chat</DialogTitle>
                    <DialogDescription>
                        Enter the number with its country code. It is saved as a lead so the whole conversation stays on their profile.
                    </DialogDescription>
                </DialogHeader>

                <form class="grid gap-4" @submit.prevent="beginChat">
                    <div class="grid gap-2">
                        <Label for="new-chat-phone">WhatsApp number</Label>
                        <Input id="new-chat-phone" v-model="newChat.phone" type="tel" placeholder="+1 555 123 4567" autocomplete="off" autofocus />
                        <InputError :message="newChat.errors.phone" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="new-chat-name">Name <span class="font-normal text-muted-foreground">(optional)</span></Label>
                        <Input id="new-chat-name" v-model="newChat.name" type="text" placeholder="Who is this?" autocomplete="off" />
                        <InputError :message="newChat.errors.name" />
                    </div>
                    <label class="flex items-start gap-3 rounded-lg border border-border bg-muted/30 p-3 text-sm">
                        <input v-model="newChat.agreed" type="checkbox" class="mt-0.5 size-4" />
                        <span>This person agreed to receive WhatsApp messages from me.</span>
                    </label>
                    <InputError :message="newChat.errors.agreed" />

                    <DialogFooter>
                        <Button type="button" variant="ghost" @click="newChatOpen = false">Cancel</Button>
                        <Button type="submit" :disabled="newChat.processing">
                            <LoaderCircle v-if="newChat.processing" class="animate-spin" />
                            Start chat
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <p v-if="!available" class="panel p-4 text-sm text-amber-700 dark:text-amber-300">
            Messaging is not included in your plan.
        </p>

        <div v-else class="grid min-h-0 flex-1 gap-4 lg:grid-cols-5">
            <div class="flex min-h-0 flex-col overflow-hidden rounded-xl border border-border bg-card shadow-sm lg:col-span-2" :class="selected ? 'hidden lg:flex' : 'flex'">
                <div class="shrink-0 border-b border-border bg-muted/20 p-3">
                    <div class="relative">
                        <Search class="absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                        <input
                            v-model="query"
                            type="search"
                            placeholder="Search conversations"
                            class="w-full rounded-md border border-input bg-background py-2 pr-3 pl-8 text-sm"
                            aria-label="Search conversations"
                        />
                    </div>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto">
                    <button
                        v-for="conversation in conversations.data"
                        :key="conversation.leadId"
                        type="button"
                        class="flex w-full items-center gap-3 border-b border-border/50 px-3 py-2.5 text-left hover:bg-muted/40"
                        :class="selected?.id === conversation.leadId ? 'bg-primary/5' : ''"
                        @click="open(conversation.leadId)"
                    >
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-white"
                            :style="{ backgroundColor: colorFor(conversation.name) }"
                        >
                            {{ initials(conversation.name) }}
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center justify-between gap-2">
                                <span class="truncate text-sm" :class="conversation.unread ? 'font-semibold' : 'font-medium'">{{ conversation.name }}</span>
                                <span class="shrink-0 text-[10px]" :class="conversation.unread ? 'font-semibold text-primary' : 'text-muted-foreground'">
                                    {{ formatRelativeTime(conversation.at) }}
                                </span>
                            </span>
                            <span class="flex items-center justify-between gap-2">
                                <span class="truncate text-xs" :class="conversation.unread ? 'font-medium text-foreground' : 'text-muted-foreground'">
                                    <span v-if="!conversation.fromThem">You: </span>{{ conversation.preview }}
                                </span>
                                <span v-if="conversation.unread" class="flex size-5 shrink-0 items-center justify-center rounded-full bg-primary text-[10px] font-semibold text-primary-foreground">
                                    {{ conversation.unread }}
                                </span>
                            </span>
                        </span>
                    </button>

                    <div v-if="!conversations.data.length" class="flex min-h-64 flex-col items-center justify-center gap-2 px-6 text-center">
                        <MessageSquareText class="size-8 text-muted-foreground" />
                        <p class="text-sm font-medium">{{ search ? 'No matches found' : 'No conversations yet' }}</p>
                        <p class="max-w-64 text-xs text-muted-foreground">
                            Message a lead from their profile and the conversation, with any replies, shows up here.
                        </p>
                    </div>
                </div>
            </div>

            <div class="min-h-0 flex-col overflow-hidden rounded-xl border border-border bg-card shadow-sm lg:col-span-3" :class="selected ? 'flex' : 'hidden lg:flex'">
                <template v-if="selected">
                    <div class="flex shrink-0 items-center gap-3 border-b border-border px-4 py-2.5">
                        <button type="button" class="rounded-lg border border-border p-1.5 text-muted-foreground lg:hidden" aria-label="Back to conversations" @click="back">
                            <ArrowLeft class="size-4" />
                        </button>
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold text-white" :style="{ backgroundColor: colorFor(selected.name) }">
                            {{ initials(selected.name) }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold">{{ selected.name }}</p>
                            <p class="text-[11px] text-muted-foreground">{{ selected.phone }}</p>
                        </div>
                        <button
                            type="button"
                            class="rounded-md p-2 text-muted-foreground hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-500/10"
                            title="Delete conversation"
                            aria-label="Delete conversation"
                            @click="removeChat"
                        >
                            <Trash2 class="size-4" />
                        </button>
                        <Button variant="outline" size="sm" as-child>
                            <Link :href="editLead.url({ current_team: teamSlug, lead: selected.id })">Open lead</Link>
                        </Button>
                    </div>

                    <div ref="scroller" class="min-h-0 flex-1 space-y-2 overflow-y-auto bg-muted/10 p-4">
                        <div
                            v-for="message in selected.messages"
                            :key="message.id"
                            class="max-w-[80%] rounded-2xl px-3 py-2 text-sm"
                            :class="message.direction === 'in' ? 'rounded-bl-sm bg-card shadow-sm' : 'ml-auto rounded-br-sm bg-primary/10'"
                        >
                            <p class="whitespace-pre-wrap break-words">{{ message.body }}</p>
                            <p class="mt-1 text-[10px]" :class="statusClass[message.status] ?? 'text-muted-foreground'">
                                {{ formatRelativeTime(message.at) }}<span v-if="message.direction === 'out'"> · {{ scheduledLabel(message.sendAfter) ?? message.status }}</span><span v-if="message.error"> · {{ message.error }}</span>
                            </p>
                        </div>
                    </div>

                    <div class="shrink-0 border-t border-border p-3">
                        <p v-if="selected.optedOutAt" class="text-sm text-rose-600">This contact opted out. Messages are blocked until they reply START.</p>
                        <div v-else-if="!selected.consentAt" class="flex flex-wrap items-center gap-2 text-sm">
                            <span class="text-muted-foreground">Only message people who agreed to hear from you.</span>
                            <Button size="sm" variant="outline" @click="router.put(recordConsent.url(args), { confirmed: true }, { preserveScroll: true })">
                                They agreed to receive messages
                            </Button>
                        </div>
                        <p v-else-if="!connected" class="text-sm text-muted-foreground">WhatsApp is not connected.</p>
                        <form v-else-if="canSend" class="grid gap-2" @submit.prevent="send">
                            <div class="flex gap-2">
                                <textarea
                                    v-model="form.body"
                                    rows="2"
                                    maxlength="1000"
                                    class="min-w-0 flex-1 rounded-md border border-input bg-transparent px-3 py-2 text-sm"
                                    placeholder="Write a message"
                                    aria-label="Message"
                                    @keydown.enter.exact.prevent="send"
                                />
                                <Button type="submit" :disabled="form.processing || !form.body.trim()">Send</Button>
                            </div>
                            <InputError :message="form.errors.body" />
                            <button type="button" class="w-fit text-xs text-muted-foreground underline" @click="router.delete(removeConsent.url(args), { preserveScroll: true })">
                                Remove consent
                            </button>
                        </form>
                    </div>
                </template>

                <div v-else class="flex flex-1 flex-col items-center justify-center gap-2 text-center text-muted-foreground">
                    <MessageSquareText class="size-10" />
                    <p class="text-sm">Pick a conversation to read and reply.</p>
                </div>
            </div>
        </div>
    </div>
</template>

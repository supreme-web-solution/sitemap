<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Eye, LoaderCircle, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import SitePreviewDialog from '@/components/sites/SitePreviewDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    emptyToSelect,
    SELECT_ALL,
    selectToEmpty,
} from '@/lib/selectSentinels';
import { designPreview } from '@/routes/leads';
import { index as designTemplatesIndex } from '@/routes/site-design-templates';

export type DesignTemplateOption = {
    id: number;
    slug: string;
    name: string;
    baseTemplate: string;
    baseTemplateLabel: string;
    style: string;
    styleLabel: string;
    industries: string[];
    accentColor: string;
    description: string | null;
    layoutSummary?: string;
};

const props = withDefaults(
    defineProps<{
        teamSlug: string;
        leadId: number;
        leadName: string;
        leadCategory: string | null;
        generateUrl: string;
        open: boolean;
        /** Inertia partial reload keys. Omit on pages that do not have a `leads` prop. */
        reloadOnly?: string[];
    }>(),
    {
        reloadOnly: undefined,
    },
);

const emit = defineEmits<{ close: [] }>();

const industry = ref('');
const style = ref('');
const palette = ref('');
const templates = ref<DesignTemplateOption[]>([]);
const styles = ref<{ value: string; label: string }[]>([]);
const loading = ref(false);
const selectedId = ref<number | null>(null);
const generating = ref(false);

const prefillIndustry = computed(() => props.leadCategory?.trim() ?? '');

const previewOpen = ref(false);
const previewTemplate = ref<DesignTemplateOption | null>(null);
const previewAccent = ref('');

const openPreview = (template: DesignTemplateOption) => {
    const entered = palette.value.trim().replace(/^#/, '').toLowerCase();

    previewAccent.value = /^[0-9a-f]{6}$/.test(entered) ? entered : '';
    previewTemplate.value = template;
    previewOpen.value = true;
};

const previewUrl = computed(() => {
    if (!previewTemplate.value) {
        return '';
    }

    return designPreview.url(
        {
            current_team: props.teamSlug,
            lead: props.leadId,
            designTemplate: previewTemplate.value.id,
        },
        previewAccent.value
            ? { query: { accent: previewAccent.value } }
            : undefined,
    );
});

const previewDescription = computed(() => {
    const description = `Draft wording for ${props.leadName}. Building the site writes the final copy.`;
    const accent = previewAccent.value;

    if (
        !accent ||
        previewTemplate.value?.accentColor.toLowerCase() === `#${accent}`
    ) {
        return description;
    }

    return `${description} Shown in #${accent}; the built site uses the template's own colour.`;
});

const selectPreviewed = () => {
    selectedId.value = previewTemplate.value?.id ?? null;
    previewOpen.value = false;
};

const loadTemplates = async () => {
    loading.value = true;

    try {
        const params = new URLSearchParams();
        if (industry.value) {
            params.set('industry', industry.value);
        }
        if (style.value) {
            params.set('style', style.value);
        }
        if (palette.value) {
            params.set('palette', palette.value);
        }

        const url = `${designTemplatesIndex.url({ current_team: props.teamSlug })}?${params.toString()}`;
        const response = await fetch(url, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            templates.value = [];

            return;
        }

        const data = (await response.json()) as {
            templates: DesignTemplateOption[];
            styles: { value: string; label: string }[];
        };
        templates.value = data.templates;
        styles.value = data.styles;
    } finally {
        loading.value = false;
    }
};

const loadOnOpen = async () => {
    industry.value = prefillIndustry.value;
    style.value = '';
    palette.value = '';
    selectedId.value = null;
    await loadTemplates();

    // A lead's category often matches no catalog industry, so show every design instead.
    if (
        industry.value &&
        industry.value === prefillIndustry.value &&
        templates.value.length === 0
    ) {
        industry.value = '';
        await loadTemplates();
    }
};

// Immediate, because the leads list only mounts this dialog once it is already open.
watch(
    () => props.open,
    (isOpen) => {
        previewOpen.value = false;

        if (isOpen) {
            void loadOnOpen();
        }
    },
    { immediate: true },
);

const styleSelect = computed({
    get: () => emptyToSelect(style.value),
    set: (value: string) => {
        style.value = selectToEmpty(value);
        void loadTemplates();
    },
});

const generate = () => {
    generating.value = true;

    router.post(
        props.generateUrl,
        { design_template_id: selectedId.value },
        {
            preserveScroll: true,
            ...(props.reloadOnly ? { only: props.reloadOnly } : {}),
            onFinish: () => {
                generating.value = false;
                emit('close');
            },
        },
    );
};
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-4 sm:items-center"
        role="dialog"
        aria-modal="true"
        :aria-label="`Choose a design for ${leadName}`"
        @click.self="emit('close')"
    >
        <div
            class="flex max-h-[90vh] w-full max-w-2xl flex-col gap-4 overflow-hidden panel p-5"
        >
            <div>
                <h2 class="text-lg font-semibold">Choose a design</h2>
                <p class="text-sm text-muted-foreground">
                    Pick a catalog design for {{ leadName }}. Each one mixes a
                    colour theme with its own hero, services, about and gallery
                    layouts.
                </p>
            </div>

            <div class="grid gap-3 sm:grid-cols-3">
                <div class="grid gap-1 sm:col-span-2">
                    <Label for="design-industry">Industry</Label>
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                        />
                        <Input
                            id="design-industry"
                            v-model="industry"
                            class="pl-8"
                            placeholder="e.g. plumbing"
                            @keydown.enter.prevent="loadTemplates"
                        />
                    </div>
                </div>
                <div class="grid gap-1">
                    <Label for="design-style">Style</Label>
                    <Select v-model="styleSelect">
                        <SelectTrigger
                            id="design-style"
                            class="w-full"
                            aria-label="Style"
                        >
                            <SelectValue placeholder="Any" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="SELECT_ALL">Any</SelectItem>
                            <SelectItem
                                v-for="option in styles"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="grid gap-1 sm:col-span-3">
                    <Label for="design-palette">Accent (hex)</Label>
                    <Input
                        id="design-palette"
                        v-model="palette"
                        placeholder="#2563eb"
                        @keydown.enter.prevent="loadTemplates"
                    />
                </div>
            </div>

            <Button
                type="button"
                variant="outline"
                size="sm"
                class="self-start"
                :disabled="loading"
                @click="loadTemplates"
            >
                <LoaderCircle v-if="loading" class="animate-spin" />
                Search templates
            </Button>

            <div class="min-h-0 flex-1 overflow-y-auto">
                <p
                    v-if="!loading && templates.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    No templates match. Clear filters or try a broader industry
                    keyword.
                </p>
                <ul class="grid gap-2">
                    <li
                        v-for="template in templates"
                        :key="template.id"
                        class="flex flex-col rounded-lg border transition-colors sm:flex-row sm:items-start"
                        :class="
                            selectedId === template.id
                                ? 'border-primary bg-primary/5'
                                : 'border-border hover:bg-muted/40'
                        "
                    >
                        <button
                            type="button"
                            class="flex min-w-0 flex-1 items-start gap-3 rounded-lg p-3 text-left"
                            :aria-pressed="selectedId === template.id"
                            @click="selectedId = template.id"
                        >
                            <span
                                class="mt-0.5 size-8 shrink-0 rounded-full border"
                                :style="{
                                    backgroundColor: template.accentColor,
                                }"
                                aria-hidden="true"
                            />
                            <span class="min-w-0">
                                <span class="font-medium">{{
                                    template.name
                                }}</span>
                                <span
                                    class="mt-0.5 block text-xs text-muted-foreground"
                                >
                                    {{ template.styleLabel }} ·
                                    {{ template.baseTemplateLabel }}
                                </span>
                                <span
                                    v-if="template.description"
                                    class="mt-1 block text-sm text-muted-foreground"
                                >
                                    {{ template.description }}
                                </span>
                                <span
                                    v-if="template.layoutSummary"
                                    class="mt-1 block text-xs text-muted-foreground/80 capitalize"
                                >
                                    {{ template.layoutSummary }}
                                </span>
                            </span>
                        </button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="mr-3 mb-3 shrink-0 self-end sm:mt-3 sm:mb-0 sm:self-start"
                            :aria-label="`Preview ${template.name}`"
                            data-test="design-template-preview"
                            @click="openPreview(template)"
                        >
                            <Eye />
                            Preview
                        </Button>
                    </li>
                </ul>
            </div>

            <div class="flex flex-wrap justify-end gap-2 border-t pt-3">
                <Button type="button" variant="ghost" @click="emit('close')">
                    Cancel
                </Button>
                <Button type="button" :disabled="generating" @click="generate">
                    <LoaderCircle v-if="generating" class="animate-spin" />
                    {{
                        selectedId
                            ? 'Build with selected design'
                            : 'Build with auto pick'
                    }}
                </Button>
            </div>
        </div>

        <SitePreviewDialog
            v-if="previewTemplate"
            v-model:open="previewOpen"
            :title="previewTemplate.name"
            :description="previewDescription"
            :preview-url="previewUrl"
        >
            <template #action>
                <Button type="button" @click="selectPreviewed">
                    Select this design
                </Button>
            </template>
        </SitePreviewDialog>
    </div>
</template>

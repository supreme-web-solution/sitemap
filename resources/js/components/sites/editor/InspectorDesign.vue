<script setup lang="ts">
import { LoaderCircle, Palette, Play } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import type { CommitOptions } from '@/composables/useSiteEditor';
import type { EditOp } from '@/lib/siteEditor/document';
import type { Option, SiteDesignChoices, SiteDocument } from '@/types';

const props = defineProps<{
    draft: SiteDocument;
    templates: Option[];
    palettes: Record<string, string[]>;
    reviewsStyles: Option[];
    choices: SiteDesignChoices;
    canPullBrand: boolean;
    pullingBrand: boolean;
}>();

const emit = defineEmits<{
    commit: [operations: EditOp[], options?: CommitOptions];
    'pull-brand': [];
    'play-animations': [];
}>();

const DEFAULT = 'default';

const palette = computed(() => props.palettes[props.draft.template] ?? []);

const setTemplate = (value: unknown) =>
    emit('commit', [{ op: 'set', path: 'template', value: String(value) }], { reload: true, immediate: true });

const setAccent = (value: string) =>
    emit('commit', [{ op: 'set', path: 'accent', value }], { coalesceKey: 'accent', reload: true });

const setDesign = (token: 'font' | 'radius' | 'spacing', value: unknown) =>
    emit(
        'commit',
        [{ op: 'set', path: `design.${token}`, value: value === DEFAULT ? null : String(value) }],
        { reload: true, immediate: true },
    );

const setReviewsStyle = (value: unknown) =>
    emit('commit', [{ op: 'set', path: 'reviews_style', value: String(value) }], { reload: true, immediate: true });

const setLook = (path: string, value: unknown) =>
    emit(
        'commit',
        [{ op: 'set', path, value: value === DEFAULT || value === false ? null : value }],
        { reload: true, immediate: true },
    );

const styledSections = computed(() =>
    Object.entries(props.draft.section_css ?? {})
        .filter(([, css]) => css)
        .map(([key]) => key),
);

const hasAiStyling = computed(
    () => Boolean(props.draft.custom_css) || styledSections.value.length > 0,
);

const removeAiStyling = () =>
    emit(
        'commit',
        [
            { op: 'set', path: 'custom_css', value: '' },
            { op: 'set', path: 'custom_fonts', value: [] },
            ...styledSections.value.map((key): EditOp => ({ op: 'set', path: `section_css.${key}`, value: '' })),
        ],
        { reload: true, immediate: true },
    );

const dividerSettings: { key: 'shape' | 'colors'; label: string; empty: string; options: Option[] }[] = [
    { key: 'shape', label: 'Divider shape', empty: 'Straight edges', options: props.choices.dividerShape },
    { key: 'colors', label: 'Section colours', empty: 'Template colours', options: props.choices.sectionColors },
];

const motionSettings: {
    key: 'load' | 'scroll' | 'speed' | 'hover';
    label: string;
    empty: string;
    options: Option[];
}[] = [
    { key: 'load', label: 'When the page opens', empty: 'No animation', options: props.choices.motionLoad },
    { key: 'scroll', label: 'While scrolling', empty: 'No animation', options: props.choices.motionScroll },
    { key: 'hover', label: 'Pointing at cards', empty: 'No animation', options: props.choices.motionHover },
    { key: 'speed', label: 'Speed', empty: 'Normal', options: props.choices.motionSpeed },
];

const motionSwitches: { key: 'hero_zoom' | 'parallax'; label: string }[] = [
    { key: 'hero_zoom', label: 'Slow zoom on the main photo' },
    { key: 'parallax', label: 'Photos drift while scrolling' },
];

const tokens: { token: 'font' | 'radius' | 'spacing'; label: string; options: Option[] }[] = [
    { token: 'font', label: 'Fonts', options: props.choices.font },
    { token: 'radius', label: 'Corners', options: props.choices.radius },
    { token: 'spacing', label: 'Spacing', options: props.choices.spacing },
];
</script>

<template>
    <div class="grid gap-6" data-test="inspector-design">
        <section class="grid gap-3">
            <h3 class="text-sm font-medium">Look</h3>
            <div class="grid grid-cols-[1fr_auto] gap-3">
                <div class="grid gap-2">
                    <Label>Template</Label>
                    <Select :model-value="draft.template" @update:model-value="setTemplate">
                        <SelectTrigger class="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="template in templates"
                                :key="template.value"
                                :value="template.value"
                            >
                                {{ template.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="grid gap-2">
                    <Label for="accent">Colour</Label>
                    <input
                        id="accent"
                        :value="draft.accent"
                        type="color"
                        class="h-9 w-16 cursor-pointer rounded-md border bg-transparent p-1"
                        @input="setAccent(($event.target as HTMLInputElement).value)"
                    />
                </div>
            </div>

            <div v-if="palette.length" class="flex flex-wrap gap-2">
                <button
                    v-for="colour in palette"
                    :key="colour"
                    type="button"
                    :title="colour"
                    :aria-label="`Use colour ${colour}`"
                    :class="[
                        'size-7 rounded-full border-2 transition',
                        draft.accent.toLowerCase() === colour ? 'border-foreground' : 'border-transparent',
                    ]"
                    :style="{ backgroundColor: colour }"
                    @click="setAccent(colour)"
                />
            </div>

            <Button
                v-if="canPullBrand"
                type="button"
                size="sm"
                variant="outline"
                class="w-fit"
                :disabled="pullingBrand"
                data-test="pull-brand"
                @click="$emit('pull-brand')"
            >
                <LoaderCircle v-if="pullingBrand" class="animate-spin" />
                <Palette v-else />
                Pull brand from their site
            </Button>
        </section>

        <section class="grid gap-3 border-t pt-5">
            <h3 class="text-sm font-medium">Type and spacing</h3>
            <div v-for="item in tokens" :key="item.token" class="grid gap-2">
                <Label>{{ item.label }}</Label>
                <Select
                    :model-value="draft.design?.[item.token] ?? DEFAULT"
                    @update:model-value="setDesign(item.token, $event)"
                >
                    <SelectTrigger class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="DEFAULT">Template default</SelectItem>
                        <SelectItem
                            v-for="option in item.options"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
        </section>

        <section class="grid gap-3 border-t pt-5" data-test="design-dividers">
            <h3 class="text-sm font-medium">Section dividers</h3>
            <div v-for="item in dividerSettings" :key="item.key" class="grid gap-2">
                <Label>{{ item.label }}</Label>
                <Select
                    :model-value="draft.dividers?.[item.key] ?? DEFAULT"
                    @update:model-value="setLook(`dividers.${item.key}`, $event)"
                >
                    <SelectTrigger class="w-full" :data-test="`dividers-${item.key}`">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="DEFAULT">{{ item.empty }}</SelectItem>
                        <SelectItem v-for="option in item.options" :key="option.value" :value="option.value">
                            {{ option.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <p class="text-xs text-muted-foreground">
                Select a section in the preview to give it its own divider or background.
            </p>
        </section>

        <section class="grid gap-3 border-t pt-5" data-test="design-motion">
            <h3 class="text-sm font-medium">Animations</h3>
            <div v-for="item in motionSettings" :key="item.key" class="grid gap-2">
                <Label>{{ item.label }}</Label>
                <Select
                    :model-value="draft.motion?.[item.key] ?? DEFAULT"
                    @update:model-value="setLook(`motion.${item.key}`, $event)"
                >
                    <SelectTrigger class="w-full" :data-test="`motion-${item.key}`">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="DEFAULT">{{ item.empty }}</SelectItem>
                        <SelectItem v-for="option in item.options" :key="option.value" :value="option.value">
                            {{ option.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <label
                v-for="item in motionSwitches"
                :key="item.key"
                class="flex items-center justify-between gap-3 text-sm"
            >
                {{ item.label }}
                <Switch
                    :model-value="Boolean(draft.motion?.[item.key])"
                    :data-test="`motion-${item.key}`"
                    @update:model-value="(on: boolean) => setLook(`motion.${item.key}`, on)"
                />
            </label>
            <Button
                type="button"
                size="sm"
                variant="outline"
                class="w-fit"
                data-test="play-animations"
                @click="$emit('play-animations')"
            >
                <Play /> Preview animations
            </Button>
            <p class="text-xs text-muted-foreground">
                The page stays still while you edit. Visitors who turn off motion on their device see
                it still too.
            </p>
        </section>

        <section v-if="hasAiStyling" class="grid gap-3 border-t pt-5">
            <h3 class="text-sm font-medium">AI styling</h3>
            <p class="text-xs text-muted-foreground">
                The AI chat has added its own styles to this website. They can override the choices
                above. Removing them keeps the text and sections, but sections the AI designed lose
                their custom look.
            </p>
            <Button
                type="button"
                size="sm"
                variant="outline"
                class="w-fit"
                data-test="remove-ai-styling"
                @click="removeAiStyling"
            >
                Remove AI styling
            </Button>
        </section>

        <section v-if="draft.sections.includes('reviews')" class="grid gap-3 border-t pt-5">
            <h3 class="text-sm font-medium">Reviews</h3>
            <div class="grid gap-2">
                <Label>How reviews appear</Label>
                <Select :model-value="draft.reviews_style ?? 'carousel'" @update:model-value="setReviewsStyle">
                    <SelectTrigger class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="style in reviewsStyles"
                            :key="style.value"
                            :value="style.value"
                        >
                            {{ style.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
        </section>
    </div>
</template>

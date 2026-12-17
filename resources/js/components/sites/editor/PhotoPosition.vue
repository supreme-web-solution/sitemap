<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import { Label } from '@/components/ui/label';
import type { CommitOptions } from '@/composables/useSiteEditor';
import type { EditOp } from '@/lib/siteEditor/document';
import type { SiteDocument } from '@/types';

const props = defineProps<{
    src: string;
    draft: SiteDocument;
}>();

const emit = defineEmits<{
    commit: [operations: EditOp[], options?: CommitOptions];
}>();

const saved = computed(() => props.draft.image_focus?.find((focus) => focus.src === props.src));
const x = computed(() => saved.value?.x ?? 50);
const y = computed(() => saved.value?.y ?? 50);
const zoom = computed(() => saved.value?.zoom ?? 100);
/** Held by the panel, so it stays open while the preview reloads after a change. */
const open = defineModel<boolean>('open', { default: false });

const clamp = (value: number) => Math.min(100, Math.max(0, Math.round(value)));

const save = (position: { x: number; y: number; zoom: number } | null) => {
    const others = (props.draft.image_focus ?? []).filter((focus) => focus.src !== props.src);
    const next = position
        ? [...others, { src: props.src, x: clamp(position.x), y: clamp(position.y), zoom: Math.round(position.zoom) }]
        : others;

    emit('commit', [{ op: 'set', path: 'image_focus', value: next }], {
        coalesceKey: `image-focus:${props.src}`,
        reload: true,
    });
};

const pick = (event: MouseEvent) => {
    const box = (event.currentTarget as HTMLElement).getBoundingClientRect();

    // A keyboard "click" has no position; the sliders cover keyboard use.
    if (event.detail === 0) {
        return;
    }

    save({
        x: ((event.clientX - box.left) / box.width) * 100,
        y: ((event.clientY - box.top) / box.height) * 100,
        zoom: zoom.value,
    });
};

const slide = (axis: 'x' | 'y' | 'zoom', event: Event) => {
    const value = Number((event.target as HTMLInputElement).value);

    save({ x: x.value, y: y.value, zoom: zoom.value, [axis]: value });
};
</script>

<template>
    <div class="grid gap-2 rounded-lg border p-3">
        <button
            type="button"
            class="flex items-center justify-between gap-2 text-left text-sm font-medium"
            :aria-expanded="open"
            @click="open = !open"
        >
            <span>Adjust photo position</span>
            <ChevronDown class="size-4 transition-transform" :class="open ? 'rotate-180' : ''" />
        </button>
        <template v-if="open">
            <p class="text-xs text-muted-foreground">
                Click the part of the photo that must stay visible, such as a face. If the photo hardly moves, zoom in.
            </p>
            <button
                type="button"
                class="relative mx-auto block w-fit cursor-crosshair overflow-hidden rounded-md"
                aria-label="Choose the part of the photo to keep in view"
                @click="pick"
            >
                <img :src="src" alt="" class="block max-h-56 max-w-full" />
                <span
                    class="pointer-events-none absolute size-5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-primary/70 shadow-[0_0_0_1px_rgba(0,0,0,0.5)]"
                    :style="{ left: `${x}%`, top: `${y}%` }"
                />
            </button>
            <label class="grid gap-1 text-xs text-muted-foreground">
                Zoom ({{ zoom }}%)
                <input type="range" min="100" max="200" step="5" :value="zoom" class="accent-primary" @change="slide('zoom', $event)" />
            </label>
            <label class="grid gap-1 text-xs text-muted-foreground">
                Up and down
                <input type="range" min="0" max="100" :value="y" class="accent-primary" @change="slide('y', $event)" />
            </label>
            <label class="grid gap-1 text-xs text-muted-foreground">
                Left and right
                <input type="range" min="0" max="100" :value="x" class="accent-primary" @change="slide('x', $event)" />
            </label>
            <button
                v-if="saved"
                type="button"
                class="justify-self-start text-xs font-medium text-primary hover:underline"
                @click="save(null)"
            >
                Reset to automatic
            </button>
        </template>
    </div>
</template>

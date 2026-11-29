<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import type { CommitOptions } from '@/composables/useSiteEditor';
import type { EditOp } from '@/lib/siteEditor/document';
import type { SiteDocument } from '@/types';

type SizeKey = 'header_size' | 'footer_size';
type NameKey = 'hide_header_name' | 'hide_footer_name';

const props = defineProps<{ draft: SiteDocument }>();

const emit = defineEmits<{
    commit: [operations: EditOp[], options?: CommitOptions];
}>();

/** The sizes match SiteLogo on the server; `template` is roughly what the templates draw. */
const sizes: { key: SizeKey; label: string; max: number; template: number }[] =
    [
        {
            key: 'header_size',
            label: 'Logo size in the menu bar',
            max: 220,
            template: 48,
        },
        {
            key: 'footer_size',
            label: 'Logo size in the footer',
            max: 200,
            template: 40,
        },
    ];

const names: { key: NameKey; label: string }[] = [
    { key: 'hide_header_name', label: 'Business name in the menu bar' },
    { key: 'hide_footer_name', label: 'Business name in the footer' },
];

const settings = computed(() => props.draft.logo_display ?? {});

/** Where each slider sits while it is being dragged, before the preview redraws. */
const dragged = ref<Partial<Record<SizeKey, number>>>({});

watch(settings, () => (dragged.value = {}));

const shown = (key: SizeKey) => dragged.value[key] ?? settings.value[key];

const set = (key: SizeKey | NameKey, value: number | boolean | null) =>
    emit('commit', [{ op: 'set', path: `logo_display.${key}`, value }], {
        reload: true,
        immediate: true,
    });
</script>

<template>
    <div class="grid gap-4" data-test="logo-settings">
        <p class="text-sm font-medium">Logo and business name</p>

        <div v-for="size in sizes" :key="size.key" class="grid gap-1.5">
            <div class="flex items-center justify-between gap-2">
                <Label :for="`logo-${size.key}`">{{ size.label }}</Label>
                <span class="text-xs text-muted-foreground tabular-nums">
                    {{
                        shown(size.key)
                            ? `${shown(size.key)}px`
                            : 'Template size'
                    }}
                </span>
            </div>
            <input
                :id="`logo-${size.key}`"
                type="range"
                min="32"
                :max="size.max"
                step="4"
                :value="shown(size.key) ?? size.template"
                class="w-full cursor-pointer accent-primary"
                :data-test="`logo-${size.key}`"
                @input="
                    dragged[size.key] = Number(
                        ($event.target as HTMLInputElement).value,
                    )
                "
                @change="
                    set(
                        size.key,
                        Number(($event.target as HTMLInputElement).value),
                    )
                "
            />
            <Button
                v-if="settings[size.key]"
                type="button"
                size="sm"
                variant="ghost"
                class="h-7 w-fit px-2 text-xs"
                @click="set(size.key, null)"
            >
                Use template size
            </Button>
        </div>

        <p class="text-xs text-muted-foreground">
            On computers, a large logo hangs below the menu bar at the top of
            the page, so the bar stays the same height, and shrinks into the bar
            when the visitor scrolls. Phones and tablets show a smaller size that
            fits the bar.
        </p>

        <label
            v-for="name in names"
            :key="name.key"
            class="flex items-center justify-between gap-3 text-sm"
        >
            {{ name.label }}
            <Switch
                :model-value="!settings[name.key]"
                :data-test="`logo-${name.key}`"
                @update:model-value="
                    (on: boolean) => set(name.key, on ? null : true)
                "
            />
        </label>
    </div>
</template>

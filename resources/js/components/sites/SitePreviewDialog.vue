<script setup lang="ts">
import { ExternalLink } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogScrollContent,
    DialogTitle,
} from '@/components/ui/dialog';

defineProps<{
    title: string;
    description: string;
    previewUrl: string;
}>();

const open = defineModel<boolean>('open', { required: true });

/** Focus the dialog, not the framed website, so Escape closes the preview. */
const focusDialog = (event: Event) => {
    event.preventDefault();
    (event.target as HTMLElement).focus();
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogScrollContent
            class="flex max-h-[92vh] w-[min(96vw,56rem)] max-w-none flex-col gap-0 overflow-hidden p-0 md:w-[min(96vw,56rem)]"
            data-test="site-preview-dialog"
            @open-auto-focus="focusDialog"
        >
            <DialogHeader class="space-y-1 border-b py-3 pr-12 pl-4 text-left">
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription class="line-clamp-3">
                    {{ description }}
                </DialogDescription>
            </DialogHeader>
            <iframe
                :src="previewUrl"
                :title="`Full preview ${title}`"
                class="h-[min(72vh,720px)] min-h-0 w-full border-0 bg-white"
            />
            <DialogFooter
                class="flex-wrap gap-2 border-t px-4 py-3 sm:justify-between"
            >
                <Button variant="outline" as-child>
                    <a
                        :href="previewUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <ExternalLink />
                        Open in new tab
                    </a>
                </Button>
                <slot name="action" />
            </DialogFooter>
        </DialogScrollContent>
    </Dialog>
</template>

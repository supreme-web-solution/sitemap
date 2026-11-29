<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import LeadPicker from '@/components/ai-calling/LeadPicker.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { hasLeads, noLeads, useAiCallingUrl } from '@/lib/aiCalling';
import { UserPlus } from '@lucide/vue';

const props = defineProps<{
    campaign: { id: number; name: string } | null;
}>();
const open = defineModel<boolean>('open', { required: true });

const url = useAiCallingUrl();
const form = useForm({ selection: noLeads() });

// Every opening starts clean, so one campaign's choice never carries to another.
watch(open, (isOpen) => {
    if (isOpen) {
        form.selection = noLeads();
        form.clearErrors();
    }
});

function addLeads() {
    if (!props.campaign) {
        return;
    }

    form.post(url(`/campaigns/${props.campaign.id}/leads`), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Dialog
        :open="open"
        @update:open="(value) => !form.processing && (open = value)"
    >
        <DialogContent
            class="flex max-h-[90vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-2xl"
        >
            <div class="border-b p-5 pr-12">
                <DialogTitle>Add leads to {{ campaign?.name }}</DialogTitle>
                <DialogDescription class="mt-1.5">
                    The campaign calls only the leads you add.
                </DialogDescription>
            </div>

            <div class="min-h-0 overflow-y-auto p-5">
                <LeadPicker v-if="open" v-model="form.selection" />
            </div>

            <div class="space-y-2 border-t p-4">
                <p
                    v-if="Object.keys(form.errors).length"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ Object.values(form.errors)[0] }}
                </p>
                <div class="flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        class="mr-auto"
                        :disabled="form.processing"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="button"
                        :disabled="!hasLeads(form.selection) || form.processing"
                        @click="addLeads"
                    >
                        <UserPlus class="size-4" />
                        {{ form.processing ? 'Adding…' : 'Add leads' }}
                    </Button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>

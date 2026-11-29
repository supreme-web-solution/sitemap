<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import AppSelect from '@/components/ai-calling/AppSelect.vue';
import { Button } from '@/components/ui/button';
import { useAiCallingUrl } from '@/lib/aiCalling';
import { jsonRequest } from '@/lib/jsonRequest';
import { Phone, Search } from '@lucide/vue';

const props = defineProps<{ disabled?: boolean }>();

const countries = [
    { code: 'US', name: 'United States' },
    { code: 'GB', name: 'United Kingdom' },
    { code: 'CA', name: 'Canada' },
    { code: 'AU', name: 'Australia' },
    { code: 'IE', name: 'Ireland' },
    { code: 'DE', name: 'Germany' },
    { code: 'FR', name: 'France' },
    { code: 'ES', name: 'Spain' },
    { code: 'NZ', name: 'New Zealand' },
];

interface Found {
    e164: string;
    locality?: string | null;
}

const url = useAiCallingUrl();
const loading = ref(!props.disabled);
const free = ref<Found[]>([]);
const canBuy = ref(false);
const fee = ref(0);
const message = ref('');
const busy = ref<string | null>(null);

const showNew = ref(false);
const country = ref('US');
const areaCode = ref('');
const searching = ref(false);
const results = ref<Found[]>([]);
const searched = ref(false);

async function load() {
    loading.value = true;
    const res = await jsonRequest<{
        numbers: Found[];
        can_buy: boolean;
        monthly_fee: number;
        message?: string;
    }>(url('/numbers/free'));
    loading.value = false;

    if (!res.ok) {
        message.value = res.message;

        return;
    }

    free.value = res.data.numbers;
    canBuy.value = res.data.can_buy;
    fee.value = res.data.monthly_fee;
    message.value = res.data.message ?? '';
    showNew.value = free.value.length === 0 && canBuy.value;
}

async function search() {
    searching.value = true;
    message.value = '';
    const query = new URLSearchParams({ country: country.value });

    if (areaCode.value.trim()) {
        query.set('area_code', areaCode.value.trim());
    }

    const res = await jsonRequest<{ numbers: Found[]; message?: string }>(
        url(`/numbers/search?${query}`),
    );
    searching.value = false;

    if (!res.ok) {
        message.value = res.message;

        return;
    }

    results.value = res.data.numbers;
    message.value = res.data.message ?? '';
    searched.value = true;
}

function pick(e164: string, isNew: boolean) {
    if (
        isNew &&
        !confirm(
            fee.value > 0
                ? `Get ${e164}? It costs ${fee.value} calling credits a month.`
                : `Get ${e164} as your calling number?`,
        )
    ) {
        return;
    }

    busy.value = e164;
    router.post(
        url(isNew ? '/numbers/buy' : '/numbers'),
        isNew ? { e164, country: country.value } : { e164 },
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = null;
                results.value = [];
                searched.value = false;
                load();
            },
        },
    );
}

onMounted(() => {
    if (!props.disabled) {
        load();
    }
});

const row =
    'flex items-center gap-3 rounded-xl border bg-background px-3 py-2 text-sm';
const field =
    'h-10 rounded-lg border bg-background px-3 text-sm outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20';
</script>

<template>
    <div class="space-y-3">
        <div
            v-if="loading"
            class="space-y-2"
            role="status"
            aria-label="Looking for numbers"
        >
            <div class="h-11 animate-pulse rounded-xl bg-muted" />
        </div>

        <template v-else-if="!disabled">
            <div v-if="free.length">
                <div class="mb-2 text-sm font-medium">Ready to use</div>
                <ul class="space-y-2">
                    <li v-for="n in free" :key="n.e164" :class="row">
                        <Phone class="size-4 text-primary" />
                        <span class="flex-1 font-medium">{{ n.e164 }}</span>
                        <Button
                            size="sm"
                            :disabled="busy !== null"
                            @click="pick(n.e164, false)"
                        >
                            {{
                                busy === n.e164
                                    ? 'Setting up…'
                                    : 'Use this number'
                            }}
                        </Button>
                    </li>
                </ul>
            </div>

            <template v-if="canBuy">
                <Button
                    v-if="free.length && !showNew"
                    type="button"
                    variant="link"
                    class="px-0"
                    @click="showNew = true"
                >
                    Get a different number
                </Button>

                <div v-if="showNew" class="space-y-3">
                    <p class="text-xs text-muted-foreground">
                        Choose where your calls come from. People are more
                        likely to pick up a local number.
                        <template v-if="fee > 0"
                            >Each number costs {{ fee }} calling credits a
                            month.</template
                        >
                    </p>
                    <form class="flex flex-wrap gap-2" @submit.prevent="search">
                        <AppSelect
                            v-model="country"
                            aria-label="Country"
                            :class="field"
                        >
                            <option
                                v-for="c in countries"
                                :key="c.code"
                                :value="c.code"
                            >
                                {{ c.name }}
                            </option>
                        </AppSelect>
                        <input
                            v-model="areaCode"
                            placeholder="Area code (optional)"
                            aria-label="Area code"
                            :class="field"
                            class="w-44"
                        />
                        <Button
                            type="submit"
                            class="h-10"
                            :disabled="searching"
                        >
                            <Search class="size-4" />
                            {{ searching ? 'Searching…' : 'Find numbers' }}
                        </Button>
                    </form>

                    <ul v-if="results.length" class="space-y-2">
                        <li v-for="n in results" :key="n.e164" :class="row">
                            <Phone class="size-4 text-primary" />
                            <span class="flex-1">
                                <span class="font-medium">{{ n.e164 }}</span>
                                <span
                                    v-if="n.locality"
                                    class="text-muted-foreground"
                                >
                                    · {{ n.locality }}</span
                                >
                            </span>
                            <Button
                                size="sm"
                                :disabled="busy !== null"
                                @click="pick(n.e164, true)"
                            >
                                {{
                                    busy === n.e164
                                        ? 'Setting up…'
                                        : 'Get this number'
                                }}
                            </Button>
                        </li>
                    </ul>
                    <p
                        v-else-if="searched && !message"
                        class="text-sm text-muted-foreground"
                    >
                        No numbers found. Try another area code.
                    </p>
                </div>
            </template>

            <p
                v-else-if="!free.length && !message"
                class="text-sm text-muted-foreground"
            >
                No numbers are available right now. Please contact support.
            </p>
            <p v-if="message" role="alert" class="text-sm text-destructive">
                {{ message }}
            </p>
        </template>
    </div>
</template>

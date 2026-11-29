<script setup lang="ts">
import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import {
    CircleCheck,
    FileText,
    ExternalLink,
    ImagePlus,
    LoaderCircle,
    MailSearch,
    MapPin,
    Pencil,
    PhoneCall,
    Receipt,
    Sparkles,
    Star,
    Trash2,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ActivityTimeline from '@/components/leads/ActivityTimeline.vue';
import ClientPortalCard from '@/components/leads/ClientPortalCard.vue';
import LeadConceptsCard from '@/components/leads/LeadConceptsCard.vue';
import LeadMessagesCard from '@/components/leads/LeadMessagesCard.vue';
import CompetitorAuditCard from '@/components/leads/CompetitorAuditCard.vue';
import LeadFollowUpCard from '@/components/leads/LeadFollowUpCard.vue';
import LeadScoreCard from '@/components/leads/LeadScoreCard.vue';
import LeadSequenceCard from '@/components/leads/LeadSequenceCard.vue';
import LeadTasksCard from '@/components/leads/LeadTasksCard.vue';
import ReviewSummaryCard from '@/components/leads/ReviewSummaryCard.vue';
import SalesAssistantCard from '@/components/leads/SalesAssistantCard.vue';
import OutreachCard from '@/components/leads/OutreachCard.vue';
import VerificationCard from '@/components/leads/VerificationCard.vue';
import DeleteLeadDialog from '@/components/leads/DeleteLeadDialog.vue';
import RedesignWorkflowCard from '@/components/leads/RedesignWorkflowCard.vue';
import SiteBuildProgress from '@/components/leads/SiteBuildProgress.vue';
import WebsiteAuditCard from '@/components/leads/WebsiteAuditCard.vue';
import WebsiteBrandCard from '@/components/leads/WebsiteBrandCard.vue';
import SiteDesignTemplatePicker from '@/components/sites/SiteDesignTemplatePicker.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { Label } from '@/components/ui/label';
import { index as aiCampaigns } from '@/routes/ai-calling/campaigns';
import { create as createInvoice } from '@/routes/invoices';
import {
    create as createProposal,
    edit as editProposal,
} from '@/routes/proposals';
import { edit as reviewLead, emailLookup, index as leadsIndex } from '@/routes/leads';
import { update as updateProfile } from '@/routes/leads/profile';
import { store as generateSite } from '@/routes/leads/site';
import { edit as editSite } from '@/routes/sites';
import type {
    EmailTemplate,
    LeadActivity,
    LeadConcepts,
    LeadMessaging,
    LeadProfile,
    Option,
    Team,
    VerificationReport,
} from '@/types';

const props = defineProps<{
    lead: LeadProfile;
    verification: VerificationReport;
    activities: LeadActivity[];
    messaging: LeadMessaging;
    concepts: LeadConcepts;
    emailTemplates: EmailTemplate[];
    mergeValues: Record<string, string>;
    vibes: Option[];
    days: string[];
    maxPhotos: number;
    members: { id: number; name: string }[];
    lostReasons: { value: string; label: string }[];
    suggestions: { title: string; detail: string }[];
    sequences: { id: number; name: string }[];
    enrollments: {
        id: number;
        name: string;
        status: string;
        nextStepAt: string | null;
        stoppedReason: string | null;
    }[];
    tasks: {
        id: number;
        title: string;
        dueOn: string | null;
        completedAt: string | null;
        assignee: string | null;
    }[];
    inboxConnected: boolean;
    imapSyncEnabled: boolean;
}>();

defineOptions({
    layout: (props: { currentTeam?: Team | null; lead: LeadProfile }) => ({
        breadcrumbs: props.currentTeam
            ? [
                  {
                      title: 'Leads',
                      href: leadsIndex({
                          current_team: props.currentTeam.slug,
                      }),
                  },
                  {
                      title: props.lead.name,
                      href: reviewLead({
                          current_team: props.currentTeam.slug,
                          lead: props.lead.id,
                      }),
                  },
              ]
            : [],
    }),
});

const page = usePage();
const teamSlug = computed(() => page.props.currentTeam?.slug ?? '');
const previewRefreshKey = ref(0);
const designPickerOpen = ref(false);

const vibeDescriptions: Record<string, string> = {
    modern: 'Clean, bright and professional.',
    warm: 'Soft, friendly and welcoming.',
    bold: 'Dark, striking and confident.',
};

const form = useForm({
    name: props.lead.name,
    category: props.lead.category ?? '',
    description: props.lead.description ?? '',
    phone: props.lead.phone ?? '',
    email: props.lead.email ?? '',
    address: props.lead.address ?? '',
    city: props.lead.city ?? '',
    opening_hours: Object.fromEntries(
        props.days.map((day) => [day, props.lead.openingHours[day] ?? '']),
    ) as Record<string, string>,
    vibe: props.lead.vibe ?? 'modern',
    logo: null as File | null,
    remove_logo: false,
    photos: [] as File[],
    remove_photos: false,
    generate: false,
});

const lookingUpEmail = computed(
    () => props.lead.emailLookupStatus === 'queued',
);
const emailLookupLocked = computed(
    () => lookingUpEmail.value || Boolean(props.lead.emailLookupEmpty),
);
const emailLookupSnapshot = ref(props.lead.emailLookupStatus ?? 'idle');

const extractEmail = () => {
    if (emailLookupLocked.value) {
        return;
    }

    router.post(
        emailLookup.url({
            current_team: teamSlug.value,
            lead: props.lead.id,
        }),
        { website: props.lead.website || undefined },
        { preserveScroll: true },
    );
};

watch(
    () => props.lead.email,
    (email) => {
        if (email && form.email.trim() === '') {
            form.email = email;
        }
    },
);

watch(
    () => props.lead.emailLookupStatus,
    (status) => {
        const previous = emailLookupSnapshot.value;
        emailLookupSnapshot.value = status ?? 'idle';

        if (previous !== 'queued' || status === 'queued') {
            return;
        }

        if (props.lead.email) {
            form.email = props.lead.email;
            toast.success('Email saved.');

            return;
        }

        if (props.lead.emailLookupEmpty) {
            toast.error('No email was found for this business.');

            return;
        }

        if (status === 'failed') {
            toast.error(
                'The email lookup could not be completed. Please try again.',
            );
        }
    },
);

const logoPreview = ref<string | null>(props.lead.logoUrl);
const photoPreviews = ref<string[]>(props.lead.photoUrls);

watch(
    () => props.lead.logoUrl,
    (url) => {
        if (!form.logo && !form.remove_logo) {
            logoPreview.value = url;
        }
    },
);

const selectLogo = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;

    form.logo = file;
    form.remove_logo = false;
    logoPreview.value = file ? URL.createObjectURL(file) : props.lead.logoUrl;
};

const removeLogo = () => {
    form.logo = null;
    form.remove_logo = true;
    logoPreview.value = null;
};

const selectPhotos = (event: Event) => {
    const files = Array.from(
        (event.target as HTMLInputElement).files ?? [],
    ).slice(0, props.maxPhotos);

    form.photos = files;
    form.remove_photos = false;
    photoPreviews.value = files.map((file) => URL.createObjectURL(file));
};

const removePhotos = () => {
    form.photos = [];
    form.remove_photos = true;
    photoPreviews.value = [];
};

const sidebarRef = ref<HTMLElement | null>(null);

const scrollElementIntoContainer = (
    container: HTMLElement,
    element: HTMLElement,
) => {
    const containerRect = container.getBoundingClientRect();
    const elementRect = element.getBoundingClientRect();
    const top = elementRect.top - containerRect.top + container.scrollTop - 12;

    container.scrollTo({ top, behavior: 'smooth' });
};

const scrollToWorkflowTarget = (target: 'audit' | 'outreach') => {
    const id = target === 'audit' ? 'website-audit-card' : 'lead-outreach-card';
    const element = document.getElementById(id);

    if (!element) {
        return;
    }

    const sidebar = sidebarRef.value;

    if (sidebar && window.matchMedia('(min-width: 1280px)').matches) {
        scrollElementIntoContainer(sidebar, element);

        return;
    }

    element.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

const submit = (generate: boolean) => {
    form.generate = generate;

    form.transform((data) => ({ ...data, _method: 'put' })).post(
        updateProfile.url({
            current_team: teamSlug.value,
            lead: props.lead.id,
        }),
        {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                form.logo = null;
                form.photos = [];
                form.remove_logo = false;
                form.remove_photos = false;
            },
        },
    );
};

const isBuilding = computed(() => props.lead.siteGenerationStatus === 'queued');
const isAuditing = computed(() => props.lead.websiteAuditStatus === 'queued');
const isBuildingConcepts = computed(() => props.concepts.status === 'queued');

const { start: startPolling, stop: stopPolling } = usePoll(
    3000,
    { only: ['lead', 'activities', 'verification', 'mergeValues', 'concepts'] },
    { autoStart: false },
);

watch(
    () =>
        isBuilding.value ||
        isAuditing.value ||
        isBuildingConcepts.value ||
        lookingUpEmail.value,
    (active) => (active ? startPolling() : stopPolling()),
    { immediate: true },
);

const textareaClass =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30';
</script>

<template>
    <Head :title="`Review ${lead.name}`" />

    <div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 p-4 md:p-6">
        <header class="panel flex flex-col gap-4 p-5 md:p-6">
            <div
                class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between"
            >
                <div class="min-w-0 space-y-2">
                    <h1
                        class="text-xl font-semibold tracking-tight md:text-2xl"
                    >
                        {{ lead.name }}
                    </h1>
                    <p class="max-w-2xl text-sm text-muted-foreground">
                        Confirm the details, add a logo and photos, and pick a
                        style. The website is built only from what you confirm
                        here.
                    </p>
                    <p
                        v-if="lead.rating"
                        class="inline-flex items-center gap-1.5 text-sm text-muted-foreground"
                    >
                        <Star class="size-4 fill-amber-400 text-amber-400" />
                        {{ lead.rating.toFixed(1) }}
                        <span>({{ lead.reviewsCount }} reviews)</span>
                    </p>
                </div>
                <div
                    class="flex shrink-0 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center lg:justify-end"
                >
                    <Button
                        v-if="lead.mapsUrl"
                        variant="outline"
                        size="sm"
                        class="w-full sm:w-auto"
                        as-child
                    >
                        <a :href="lead.mapsUrl" target="_blank" rel="noopener">
                            <MapPin /> Google Maps
                        </a>
                    </Button>
                    <Button
                        v-if="page.props.aiCalling && messaging.phone"
                        size="sm"
                        class="w-full sm:w-auto"
                        data-test="lead-ai-call"
                        as-child
                    >
                        <Link
                            :href="
                                aiCampaigns(teamSlug, {
                                    query: { leads: lead.id },
                                })
                            "
                        >
                            <PhoneCall /> Call with AI
                        </Link>
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        class="w-full sm:w-auto"
                        as-child
                    >
                        <Link
                            :href="
                                lead.proposalId
                                    ? editProposal({
                                          current_team: teamSlug,
                                          proposal: lead.proposalId,
                                      })
                                    : createProposal(teamSlug, {
                                          query: { lead: lead.id },
                                      })
                            "
                        >
                            <FileText />
                            {{
                                lead.proposalId
                                    ? 'Edit proposal'
                                    : 'New proposal'
                            }}
                        </Link>
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        class="w-full sm:w-auto"
                        as-child
                    >
                        <Link
                            :href="
                                createInvoice(teamSlug, {
                                    query: { lead: lead.id },
                                })
                            "
                        >
                            <Receipt /> Create invoice
                        </Link>
                    </Button>
                    <DeleteLeadDialog
                        appearance="button"
                        :lead-id="lead.id"
                        :lead-name="lead.name"
                        :team-slug="teamSlug"
                    />
                </div>
            </div>
        </header>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_26rem]">
            <div class="flex min-w-0 flex-col gap-6">
                <RedesignWorkflowCard
                    :lead="lead"
                    :team-slug="teamSlug"
                    :is-building="isBuilding"
                    :generating="form.processing && form.generate"
                    @generate="submit(true)"
                    @scroll-to="scrollToWorkflowTarget"
                />

                <SiteBuildProgress
                    v-if="isBuilding && lead.siteBuild"
                    :build="lead.siteBuild"
                />

                <div
                    v-if="
                        (isBuilding && !lead.siteBuild) ||
                        lead.site ||
                        (lead.siteGenerationError && !lead.site)
                    "
                    class="flex flex-col gap-3 panel p-4 md:flex-row md:items-center md:justify-between"
                    :class="
                        lead.siteGenerationError && !lead.site
                            ? 'border-destructive/40 bg-destructive/5'
                            : 'bg-muted/40'
                    "
                >
                    <p class="flex items-center gap-2 text-sm font-medium">
                        <template v-if="isBuilding">
                            <LoaderCircle class="size-4 animate-spin" />
                            Building the website… this usually takes under a
                            minute.
                        </template>
                        <template
                            v-else-if="lead.siteGenerationError && !lead.site"
                        >
                            {{ lead.siteGenerationError }}
                        </template>
                        <template v-else>
                            <CircleCheck class="size-4 text-emerald-600" />
                            The website is ready.
                        </template>
                    </p>
                    <div v-if="lead.site && !isBuilding" class="flex gap-2">
                        <Button variant="outline" size="sm" as-child>
                            <a
                                :href="lead.site.previewUrl"
                                target="_blank"
                                rel="noopener"
                            >
                                <ExternalLink /> Preview
                            </a>
                        </Button>
                        <Button size="sm" variant="outline" as-child>
                            <Link
                                :href="
                                    editSite(
                                        {
                                            current_team: teamSlug,
                                            site: lead.site.id,
                                        },
                                        { query: { panel: 'quality' } },
                                    )
                                "
                            >
                                Audit this site
                            </Link>
                        </Button>
                        <Button size="sm" as-child>
                            <Link
                                :href="
                                    editSite({
                                        current_team: teamSlug,
                                        site: lead.site.id,
                                    })
                                "
                            >
                                <Pencil /> Edit website
                            </Link>
                        </Button>
                    </div>
                </div>

                <form
                    class="flex flex-col gap-6"
                    @submit.prevent="submit(true)"
                >
                    <section class="grid gap-4 panel p-5 md:grid-cols-2">
                        <Heading
                            variant="small"
                            title="Business details"
                            class="md:col-span-2"
                        />

                        <div class="grid gap-2">
                            <Label for="name">Business name</Label>
                            <Input id="name" v-model="form.name" required />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="category">Category</Label>
                            <Input
                                id="category"
                                v-model="form.category"
                                placeholder="e.g. Plumber"
                            />
                            <InputError :message="form.errors.category" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="phone">Phone</Label>
                            <Input id="phone" v-model="form.phone" type="tel" />
                            <p
                                v-if="lead.additionalPhones?.length"
                                class="text-xs text-muted-foreground"
                            >
                                Also on listing:
                                {{ lead.additionalPhones.join(' · ') }}
                            </p>
                            <InputError :message="form.errors.phone" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="email">Email</Label>
                            <div class="relative">
                                <Input
                                    id="email"
                                    v-model="form.email"
                                    type="email"
                                    :class="
                                        form.email.trim() === '' ? 'pr-8' : ''
                                    "
                                />
                                <TooltipProvider
                                    v-if="form.email.trim() === ''"
                                    :delay-duration="200"
                                >
                                    <Tooltip>
                                        <TooltipTrigger as-child>
                                            <span
                                                class="absolute top-1/2 right-1 z-10 inline-flex -translate-y-1/2"
                                                :class="
                                                    emailLookupLocked
                                                        ? 'cursor-not-allowed'
                                                        : 'cursor-pointer'
                                                "
                                            >
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    class="size-6 rounded-md"
                                                    :class="
                                                        emailLookupLocked
                                                            ? 'pointer-events-none'
                                                            : 'cursor-pointer'
                                                    "
                                                    :disabled="emailLookupLocked"
                                                    aria-label="Extract lookup"
                                                    data-test="extract-email"
                                                    @click="extractEmail"
                                                >
                                                    <LoaderCircle
                                                        v-if="lookingUpEmail"
                                                        class="size-3.5 animate-spin"
                                                    />
                                                    <MailSearch
                                                        v-else
                                                        class="size-3.5"
                                                    />
                                                </Button>
                                            </span>
                                        </TooltipTrigger>
                                        <TooltipContent class="max-w-xs">
                                            <template v-if="lookingUpEmail">
                                                Looking up the email. You can
                                                leave this page. The button
                                                stays disabled until the lookup
                                                finishes.
                                            </template>
                                            <template
                                                v-else-if="lead.emailLookupEmpty"
                                            >
                                                No email was found for this
                                                business. Check the live Google
                                                Maps listing too, because it
                                                may have been updated later.
                                                Open the map link, copy the
                                                email, paste it into this
                                                field, and save.
                                                <a
                                                    v-if="lead.mapsUrl"
                                                    :href="lead.mapsUrl"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="mt-1 block underline"
                                                >
                                                    Open the Maps listing
                                                </a>
                                            </template>
                                            <template v-else>
                                                Extract lookup. Checks the Maps
                                                listing, then the business
                                                website, and saves an email
                                                when one is found.
                                            </template>
                                        </TooltipContent>
                                    </Tooltip>
                                </TooltipProvider>
                            </div>
                            <InputError :message="form.errors.email" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="address">Address</Label>
                            <Input id="address" v-model="form.address" />
                            <InputError :message="form.errors.address" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="city">City</Label>
                            <Input id="city" v-model="form.city" />
                            <InputError :message="form.errors.city" />
                        </div>

                        <div class="grid gap-2 md:col-span-2">
                            <Label for="description">About the business</Label>
                            <textarea
                                id="description"
                                v-model="form.description"
                                rows="3"
                                placeholder="Facts only: what they do, who they serve. The website will never claim anything that is not written here."
                                :class="textareaClass"
                            />
                            <InputError :message="form.errors.description" />
                        </div>
                    </section>

                    <section class="panel p-5">
                        <Heading
                            variant="small"
                            title="Opening hours"
                            description="Leave a day empty to hide it."
                        />
                        <div class="mt-4 grid gap-3 sm:grid-cols-2">
                            <div
                                v-for="day in days"
                                :key="day"
                                class="grid grid-cols-[6.5rem_1fr] items-center gap-3"
                            >
                                <Label :for="`hours-${day}`">{{ day }}</Label>
                                <Input
                                    :id="`hours-${day}`"
                                    v-model="form.opening_hours[day]"
                                    placeholder="e.g. 9 AM to 5 PM"
                                />
                            </div>
                        </div>
                        <InputError :message="form.errors.opening_hours" />
                    </section>

                    <section class="grid gap-6 panel p-5 md:grid-cols-2">
                        <div class="grid content-start gap-3">
                            <Heading variant="small" title="Logo" />
                            <div class="flex items-center gap-3">
                                <div
                                    class="grid size-20 place-items-center overflow-hidden rounded-lg border bg-muted/40"
                                >
                                    <img
                                        v-if="logoPreview"
                                        :src="logoPreview"
                                        alt="Logo preview"
                                        class="max-h-full max-w-full object-contain"
                                    />
                                    <ImagePlus
                                        v-else
                                        class="size-6 text-muted-foreground"
                                    />
                                </div>
                                <div class="flex flex-col gap-2">
                                    <Input
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        @change="selectLogo"
                                    />
                                    <Button
                                        v-if="logoPreview"
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        class="self-start"
                                        @click="removeLogo"
                                    >
                                        <Trash2 /> Remove logo
                                    </Button>
                                </div>
                            </div>
                            <InputError :message="form.errors.logo" />
                        </div>

                        <div class="grid content-start gap-3">
                            <Heading
                                variant="small"
                                title="Photos"
                                :description="`Up to ${maxPhotos}. The first is the main image; two or more add a gallery.`"
                            />
                            <Input
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                multiple
                                @change="selectPhotos"
                            />
                            <div
                                v-if="photoPreviews.length"
                                class="grid grid-cols-3 gap-2"
                            >
                                <img
                                    v-for="(photo, index) in photoPreviews"
                                    :key="photo"
                                    :src="photo"
                                    :alt="`Photo ${index + 1}`"
                                    class="aspect-[4/3] w-full rounded-md border object-cover"
                                />
                            </div>
                            <Button
                                v-if="
                                    lead.hasUploadedPhotos || form.photos.length
                                "
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="self-start"
                                @click="removePhotos"
                            >
                                <Trash2 /> Remove photos
                            </Button>
                            <InputError
                                :message="
                                    form.errors.photos ??
                                    Object.entries(form.errors).find(([key]) =>
                                        key.startsWith('photos.'),
                                    )?.[1]
                                "
                            />
                        </div>
                    </section>

                    <section class="panel p-5">
                        <Heading
                            variant="small"
                            title="Style"
                            description="Quick vibe sets the colour family. Browse all designs to pick a full catalog template (hero, services, CTA layout, and more)."
                        />
                        <div class="mt-4 grid gap-3 sm:grid-cols-3">
                            <button
                                v-for="vibe in vibes"
                                :key="vibe.value"
                                type="button"
                                :class="[
                                    'rounded-lg border p-4 text-left transition',
                                    form.vibe === vibe.value
                                        ? 'border-primary ring-2 ring-primary/30'
                                        : 'hover:bg-muted/50',
                                ]"
                                :aria-pressed="form.vibe === vibe.value"
                                @click="form.vibe = vibe.value"
                            >
                                <div class="font-medium">{{ vibe.label }}</div>
                                <div class="text-sm text-muted-foreground">
                                    {{ vibeDescriptions[vibe.value] }}
                                </div>
                            </button>
                        </div>
                        <InputError :message="form.errors.vibe" />
                        <div class="mt-4 flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                data-test="browse-design-templates"
                                @click="designPickerOpen = true"
                            >
                                Browse all designs
                            </Button>
                            <p class="text-xs text-muted-foreground">
                                Opens the full catalog used on the leads list —
                                search by industry and pick a specific layout.
                            </p>
                        </div>
                    </section>

                    <div
                        class="sticky bottom-0 -mx-4 flex flex-col gap-2 border-t bg-background p-4 sm:flex-row sm:justify-end"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="form.processing"
                            @click="submit(false)"
                        >
                            Save details
                        </Button>
                        <Button
                            type="submit"
                            :disabled="form.processing || isBuilding"
                        >
                            <LoaderCircle
                                v-if="form.processing && form.generate"
                                class="animate-spin"
                            />
                            <Sparkles v-else />
                            {{
                                lead.site
                                    ? 'Save & rebuild website'
                                    : 'Save & build website'
                            }}
                        </Button>
                    </div>
                </form>
            </div>

            <aside
                ref="sidebarRef"
                class="flex min-w-0 flex-col gap-4 xl:sticky xl:top-16 xl:max-h-[calc(100dvh-4rem)] xl:overflow-y-auto xl:overscroll-y-contain xl:scroll-smooth xl:pb-2 xl:pr-1"
            >
                <LeadScoreCard :lead="lead" />
                <SalesAssistantCard
                    :team-slug="teamSlug"
                    :lead-id="lead.id"
                    :suggestions="suggestions"
                />
                <LeadFollowUpCard
                    :lead="lead"
                    :members="members"
                    :lost-reasons="lostReasons"
                />
                <LeadTasksCard
                    :lead-id="lead.id"
                    :tasks="tasks"
                    :members="members"
                />
                <LeadSequenceCard
                    :lead-id="lead.id"
                    :sequences="sequences"
                    :enrollments="enrollments"
                />
                <ReviewSummaryCard :summary="lead.reviewsSummary" />
                <LeadConceptsCard
                    :lead-id="lead.id"
                    :concepts="concepts"
                    :site-building="isBuilding"
                />
                <ClientPortalCard :lead="lead" />
                <LeadMessagesCard :lead-id="lead.id" :messaging="messaging" />
                <div id="lead-outreach-card">
                    <OutreachCard
                        :lead="lead"
                        :templates="emailTemplates"
                        :merge-values="mergeValues"
                        :inbox-connected="inboxConnected"
                        :imap-sync-enabled="imapSyncEnabled"
                    />
                </div>
                <WebsiteAuditCard
                    :lead="lead"
                    :preview-refresh-key="previewRefreshKey"
                />
                <WebsiteBrandCard
                    v-if="lead.website"
                    :lead="lead"
                    @preview-refresh="previewRefreshKey++"
                />
                <CompetitorAuditCard :lead="lead" />
                <VerificationCard :verification="verification" />
                <ActivityTimeline :lead-id="lead.id" :activities="activities" />
            </aside>
        </div>

        <SiteDesignTemplatePicker
            :open="designPickerOpen"
            :team-slug="teamSlug"
            :lead-id="lead.id"
            :lead-name="lead.name"
            :lead-category="lead.category"
            :generate-url="
                generateSite.url({
                    current_team: teamSlug,
                    lead: lead.id,
                })
            "
            @close="designPickerOpen = false"
        />
    </div>
</template>

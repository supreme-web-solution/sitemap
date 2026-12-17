export type Option = {
    value: string;
    label: string;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type LeadStatus =
    'new' | 'site_generated' | 'contacted' | 'interested' | 'won' | 'lost';

export type Lead = {
    id: number;
    name: string;
    category: string | null;
    phone: string | null;
    email: string | null;
    website: string | null;
    address: string | null;
    city: string | null;
    rating: number | null;
    reviewsCount: number;
    mapsUrl: string | null;
    status: LeadStatus;
    dealValue: number | null;
    opportunityScore: number | null;
    opportunityTier: OpportunityTier | null;
    websiteAuditScore: number | null;
    nextFollowUpAt: string | null;
    lastContactedAt: string | null;
    detailsConfirmed: boolean;
    siteGenerationStatus: SiteGenerationStatus;
    siteGenerationError: string | null;
    siteBuild?: SiteBuild | null;
    site: { id: number; previewUrl: string } | null;
    activeSequences?: { enrollmentId: number; name: string }[];
};

export type OpportunityTier = 'hot' | 'warm' | 'cold';

export type SiteGenerationStatus = 'idle' | 'queued' | 'failed';

export type SiteBuildStep = {
    key: string;
    label: string;
    percent: number;
    state: 'done' | 'active' | 'pending';
};

export type SiteBuild = {
    percent: number;
    step: string;
    label: string;
    stalled: boolean;
    startedAt: string | null;
    updatedAt: string | null;
    steps: SiteBuildStep[];
};

export type CheckStatus = 'pass' | 'warn' | 'fail';

export type CheckItem = {
    key: string;
    label: string;
    status: CheckStatus;
    detail: string;
    fixable?: boolean;
};

export type ScoreComponent = {
    key: string;
    label: string;
    points: number;
    max: number;
    reason: string;
};

export type WebsiteAudit = {
    url: string;
    final_url: string | null;
    fetched_at: string;
    status_code: number | null;
    score: number;
    error: string | null;
    checks: CheckItem[];
};

export type VerificationItem = {
    key: string;
    label: string;
    status: 'verified' | 'inferred' | 'missing';
    detail: string;
};

export type VerificationReport = {
    items: VerificationItem[];
    readiness: number;
};

export type LeadActivityType =
    | 'created'
    | 'status_changed'
    | 'note'
    | 'site_generated'
    | 'website_audited'
    | 'email_sent'
    | 'email_received'
    | 'marked_contacted'
    | 'follow_up_scheduled'
    | 'preview_interest'
    | 'invoice_sent'
    | 'invoice_paid'
    | 'invoice_reminder'
    | 'proposal_sent'
    | 'proposal_accepted'
    | 'proposal_declined'
    | 'site_approved'
    | 'client_feedback'
    | 'message_sent'
    | 'message_received'
    | 'site_edited'
    | 'pitch_video_viewed'
    | 'ai_call';

export type LeadActivity = {
    id: number;
    type: LeadActivityType;
    label: string;
    summary: string;
    data: Record<string, string | null> | null;
    author: string | null;
    createdAt: string;
};

export type EmailTemplate = {
    id: number;
    name: string;
    subject: string;
    body: string;
};

export type MergeField = { key: string; description: string };

export type BoardColumn = {
    status: LeadStatus;
    label: string;
    count: number;
    leads: Lead[];
};

export type FollowUp = {
    id: number;
    name: string;
    category: string | null;
    city: string | null;
    status: LeadStatus;
    dueOn: string;
    isOverdue: boolean;
    isDueToday: boolean;
};

export type DashboardFollowUps = {
    dueCount: number;
    items: FollowUp[];
};

export type DashboardWorkTodayItem = {
    kind: 'hot_lead' | 'send_preview' | 'follow_up' | 'task';
    leadId: number;
    title: string;
    detail: string;
    status?: LeadStatus;
    score?: number;
    tier?: OpportunityTier;
    previewUrl?: string;
    isOverdue?: boolean;
};

export type DashboardWorkToday = {
    count: number;
    items: DashboardWorkTodayItem[];
};

export type SiteVersion = {
    id: number;
    label: string | null;
    template: string;
    headline: string;
    author: string | null;
    createdAt: string;
    isLatest?: boolean;
    matchesLive?: boolean;
};

export type QualityReport = {
    checks: CheckItem[];
    passed: number;
    total: number;
};

export type LeadProfile = {
    id: number;
    name: string;
    category: string | null;
    description: string | null;
    phone: string | null;
    additionalPhones?: string[];
    email: string | null;
    socialLinks?: Record<string, string>;
    address: string | null;
    city: string | null;
    rating: number | null;
    reviewsCount: number;
    mapsUrl: string | null;
    emailLookupEmpty?: boolean;
    emailLookupStatus?: 'idle' | 'queued' | 'failed';
    openingHours: Record<string, string>;
    vibe: string | null;
    logoUrl: string | null;
    photoUrls: string[];
    hasUploadedPhotos: boolean;
    detailsConfirmedAt: string | null;
    siteGenerationStatus: SiteGenerationStatus;
    siteGenerationError: string | null;
    siteBuild: SiteBuild | null;
    site: {
        id: number;
        previewUrl: string;
        approvedAt: string | null;
        viewsCount: number;
    } | null;
    status: LeadStatus;
    lostReason: string | null;
    assignedUserId: number | null;
    reviewsSummary: {
        reviewCount: number;
        averageRating: number | null;
        praise: string[];
        complaints: string[];
    } | null;
    competitorAudit: WebsiteAudit | null;
    competitorAuditedAt: string | null;
    website: string | null;
    proposalId?: number | null;
    dealValue: number | null;
    nextFollowUpAt: string | null;
    lastContactedAt: string | null;
    opportunityScore: number | null;
    opportunityTier: OpportunityTier | null;
    opportunityBreakdown: ScoreComponent[];
    websiteAudit: WebsiteAudit | null;
    auditPublicUrl?: string | null;
    websiteAuditedAt: string | null;
    websiteAuditStatus: SiteGenerationStatus;
    portalUrl: string | null;
    portalAvailable: boolean;
    conceptsStatus: SiteGenerationStatus;
};

export type SiteConceptOption = {
    id: number;
    template: string;
    label: string;
    layoutSummary: string;
    vibe: string;
    headline: string;
    accent: string;
    previewUrl: string;
};

export type LeadConcepts = {
    available: boolean;
    status: SiteGenerationStatus;
    items: SiteConceptOption[];
};

export type LeadSearch = {
    id: number;
    keyword: string | null;
    location: string | null;
    placeUrl: string | null;
    status: 'pending' | 'running' | 'completed' | 'failed';
    resultsCount: number;
    leadsCreatedCount: number;
    leadsUpdatedCount: number;
    leadsSkippedLimitCount: number;
    error: string | null;
    createdAt: string;
};

export type SiteService = {
    title: string;
    description: string;
    slug?: string;
    body?: string;
    image_path?: string | null;
};

export type SiteFaq = {
    question: string;
    answer: string;
};

export type SiteCustomPage = {
    kind: 'landing' | 'location';
    slug: string;
    title: string;
    headline: string;
    intro?: string;
    body: string;
    cta_label?: string;
    city?: string;
    /** When true, the page title appears in the site header menu. */
    in_menu?: boolean;
};

export type SiteContent = {
    accent: string;
    headline: string;
    tagline: string;
    cta_label: string;
    about: string;
    sections: string[];
    reviews_style?: string;
    pages?: string[];
    services: SiteService[];
    faqs: SiteFaq[];
    copy?: Record<string, string>;
    design?: { font?: string; radius?: string; spacing?: string };
    section_styles?: Record<string, string>;
    section_dividers?: Record<string, string>;
    custom_css?: string;
    section_css?: Record<string, string>;
    custom_fonts?: string[];
    page_blocks?: Record<string, string>;
    section_motion?: Record<string, string>;
    dividers?: { shape?: string; colors?: string };
    motion?: {
        load?: string;
        scroll?: string;
        speed?: string;
        hover?: string;
        hero_zoom?: boolean;
        parallax?: boolean;
    };
    image_focus?: { src: string; x: number; y: number; zoom?: number }[];
    logo_display?: {
        header_size?: number;
        footer_size?: number;
        hide_header_name?: boolean;
        hide_footer_name?: boolean;
    };
    text_styles?: Record<string, unknown>;
    variants?: Record<string, string>;
    process?: { title: string; description: string }[];
    why?: { title: string; description: string }[];
    custom_pages?: SiteCustomPage[];
};

export type SiteDocument = SiteContent & { template: string };

export type SiteCopyField = {
    key: string;
    label: string;
    max: number;
    multiline: boolean;
};

export type SiteDesignChoices = {
    font: Option[];
    radius: Option[];
    spacing: Option[];
    sectionStyle: Option[];
    homeSections: Option[];
    dividerShape: Option[];
    sectionColors: Option[];
    motionLoad: Option[];
    motionScroll: Option[];
    motionSpeed: Option[];
    motionHover: Option[];
};

export type SiteMedia = {
    logo: string | null;
    photos: string[];
    services?: Array<string | null>;
    placements?: Record<string, string | null>;
    maxPhotos: number;
};

export type DnsRecord = {
    type: string;
    name: string;
    value: string;
    purpose: string;
    status?: 'done' | 'needed';
};

export type SiteDomain = {
    id: number;
    hostname: string;
    isVerified: boolean;
    sslActive?: boolean;
    sslStatus?: string | null;
    isPrimary: boolean;
    error: string | null;
    lastCheckedAt: string | null;
    records: DnsRecord[];
};

export type SitePublishing = {
    isPublished: boolean;
    publishedAt: string | null;
    isStagingPublished: boolean;
    stagingPublishedAt: string | null;
    stagingUrl: string;
    stagingHostname: string;
    stagingBaseHost: string;
    liveUrl: string | null;
    canPublish: boolean;
    canPromoteFromStaging: boolean;
    dnsConfigured: boolean;
    cnameTarget?: string | null;
    domains: SiteDomain[];
};

export type PitchVideo = {
    status: 'draft' | 'generating' | 'ready' | 'failed';
    script: string | null;
    presenterId: string | null;
    presenterName: string | null;
    presenterGender: 'male' | 'female' | null;
    presenterThumbnailUrl: string | null;
    voiceId: string | null;
    voiceName: string | null;
    error: string | null;
    isWatchable: boolean;
    videoUrl: string | null;
    watchUrl: string | null;
    generatedAt: string | null;
    viewsCount: number;
    viewedAt: string | null;
};

export type PitchVideoPanel = {
    configured: boolean;
    canWriteScript: boolean;
    hasExistingWebsite: boolean;
    video: PitchVideo | null;
};

export type AssistantVoiceOption = {
    id: string;
    name: string;
    gender: 'male' | 'female' | null;
    blurb: string;
};

export type SimliFaceOption = {
    id: string;
    name: string;
    gender: string;
    style: string;
    image_url: string;
};

export type SiteAssistantSettings = {
    enabled: boolean;
    name: string;
    presenterId: string | null;
    presenterName: string | null;
    presenterGender: string | null;
    presenterThumbnailUrl: string | null;
    voiceId: string;
    voiceName: string | null;
    talkingAvatarAvailable: boolean;
    talkingAvatarEnabled: boolean;
    simliFaceId: string | null;
    simliFaceName: string | null;
    simliFaces: SimliFaceOption[];
    launcherSide: 'right' | 'left';
    greeting: string | null;
    knowledge: string;
    knowledgeGeneratedAt: string | null;
    messagesCount: number;
    leadsCount: number;
    canAnswer: boolean;
    canSpeak: boolean;
    didConfigured: boolean;
    maxKnowledgeLength: number;
    voices: AssistantVoiceOption[];
};

export type PitchPresenter = {
    id: string;
    name: string;
    gender: 'male' | 'female' | null;
    thumbnail_url: string;
};

export type SiteAssistantOptions = {
    presenters: PitchPresenter[];
    error: string | null;
};

export type PitchVoice = {
    id: string;
    name: string;
    gender: 'male' | 'female' | null;
    locale: string;
    provider: string;
    preview_url: string | null;
};

export type PitchVideoOptions = {
    presenters: PitchPresenter[];
    voices: PitchVoice[];
    defaultVoices: { male: string | null; female: string | null };
    error: string | null;
};

export type SitePost = {
    id: number;
    title: string;
    slug: string;
    excerpt: string | null;
    body: string;
    isPublished: boolean;
    publishedAt: string | null;
};

export type SiteReview = {
    id: number;
    author: string;
    rating: number;
    body: string;
    isVisible: boolean;
};

export type SiteReviewsPanel = {
    items: SiteReview[];
    status: SiteGenerationStatus;
    error: string | null;
    fetchedAt: string | null;
    totalOnGoogle: number;
    minimum: number;
    canFetch: boolean;
};

export type SiteSummary = {
    id: number;
    name: string;
    category: string | null;
    city: string | null;
    leadStatus: LeadStatus;
    template: string;
    accent: string;
    headline: string;
    previewUrl: string;
    thumbnailUrl: string;
    heroImage?: string | null;
    domainHostname: string | null;
    liveUrl: string | null;
    hasDomain: boolean;
    viewsCount: number;
    lastViewedAt: string | null;
};

export type EditableSite = {
    id: number;
    name: string;
    leadCategory: string | null;
    leadCity: string | null;
    leadId: number;
    leadWebsite: string | null;
    template: string;
    content: SiteContent;
    previewUrl: string;
    editorUrl: string;
    revision: number;
    media: SiteMedia;
    viewsCount: number;
    updatedAt: string | null;
    generationStatus: SiteGenerationStatus;
    previewExpiresAt: string | null;
    previewExpired: boolean;
    hasPreviewPassword: boolean;
    sectionViews: { key: string; label: string; views: number }[];
    transferredAt: string | null;
    transferredToEmail: string | null;
};

export type SiteHealth = {
    uptimeOk: boolean | null;
    lastUptimeAt: string | null;
    lastCrawledAt: string | null;
    brokenLinks: {
        id: number;
        url: string;
        status: number | null;
        error: string | null;
    }[];
    findings: CheckItem[];
    backupCount: number;
    comments: {
        id: number;
        author: string;
        section: string | null;
        body: string;
        createdAt: string;
    }[];
};

export type SiteChatMessage = {
    id: number;
    role: 'user' | 'assistant';
    body: string;
    status: 'pending' | 'done' | 'failed';
    at: string;
    attachmentUrl?: string | null;
    attachmentUrls?: string[];
    showRetryButton?: boolean;
    canRetry?: boolean;
    retryAttemptsUsed?: number;
    retryLimit?: number;
    retryBlockedMessage?: string | null;
};

export type SiteChat = {
    available: boolean;
    busy: boolean;
    progressLines: string[];
    messages: SiteChatMessage[];
};

export type DashboardStats = {
    leads: number;
    sites: number;
    previewViews: number;
    dealsWon: number;
    revenue: number;
};

export type DashboardSite = {
    id: number;
    name: string;
    category: string | null;
    city: string | null;
    leadStatus: LeadStatus;
    template: string;
    viewsCount: number;
    previewUrl: string;
    createdAt: string;
};

export type DashboardPipeline = Record<LeadStatus, number>;

export type DashboardChart = {
    days: { date: string; label: string; weekday: string }[];
    leads: number[];
    sites: number[];
};

export type DashboardActivityType =
    'site_created' | 'preview_viewed' | 'lead_found' | 'deal_won';

export type DashboardActivity = {
    type: DashboardActivityType;
    title: string;
    detail: string | null;
    at: string;
};

export type InvoiceStatus = 'draft' | 'open' | 'paid' | 'void' | 'refunded';

export type InvoiceSummary = {
    id: number;
    number: string;
    leadName: string;
    status: InvoiceStatus;
    statusLabel: string;
    isOverdue: boolean;
    total: string;
    dueOn: string | null;
    createdAt: string;
};

export type InvoiceDetail = {
    id: number;
    number: string;
    status: InvoiceStatus;
    statusLabel: string;
    isOverdue: boolean;
    leadId: number;
    leadName: string;
    leadEmail: string | null;
    dueOn: string | null;
    notes: string | null;
    items: { description: string; quantity: number; unitPrice: number }[];
    total: string;
    payUrl: string | null;
    sentAt: string | null;
    paidAt: string | null;
    paidVia: string | null;
    kind: string;
    kindLabel: string;
};

export type PaymentLocalCheckout = {
    from: string;
    to: string;
    rate: number;
    formatted: string;
    asOf: string | null;
    note: string;
};

export type PaymentProviderSummary = {
    value: 'stripe' | 'paypal' | 'paystack' | 'flutterwave';
    label: string;
    connected: boolean;
    enabled: boolean;
    accountLabel: string | null;
    hint: string | null;
    mode: string | null;
    hasWebhookSecret: boolean;
    webhookUrl: string | null;
    localCheckout?: PaymentLocalCheckout | null;
};

export type RecurringSchedule = {
    id: number;
    leadId: number;
    leadName: string;
    leadEmail: string | null;
    interval: string;
    intervalLabel: string;
    startsOn: string;
    nextRunOn: string | null;
    endsOn: string | null;
    dueInDays: number;
    emailClient: boolean;
    collectionMode: 'invoice' | 'auto_charge';
    collectionModeLabel: string;
    paymentProvider: string | null;
    leadHasCardOnFile: boolean;
    notes: string | null;
    status: 'active' | 'paused' | 'ended';
    items: { description: string; quantity: number; unitPrice: number }[];
    total: string;
    cyclesRun: number;
    lastRunAt: string | null;
};

export type LeadMessage = {
    id: number;
    channel: 'sms' | 'whatsapp';
    direction: 'in' | 'out';
    status: 'queued' | 'sent' | 'delivered' | 'failed' | 'received';
    body: string;
    error: string | null;
    at: string;
};

export type LeadMessaging = {
    available: boolean;
    connected: boolean;
    smsReady: boolean;
    whatsappReady: boolean;
    phone: string | null;
    consentAt: string | null;
    optedOutAt: string | null;
    hasWhatsAppChat: boolean;
    messages: LeadMessage[];
};

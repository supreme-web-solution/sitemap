<?php

use App\Http\Controllers\Admin\AdminAgentTokensController;
use App\Http\Controllers\Admin\AdminAiCallingCreditsController;
use App\Http\Controllers\Admin\AdminAiCallingNumbersController;
use App\Http\Controllers\Admin\AdminAiCallingSettingsController;
use App\Http\Controllers\Admin\AdminAiCreditsController;
use App\Http\Controllers\Admin\AdminCloudflareHostnameController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminLaunchReadinessController;
use App\Http\Controllers\Admin\AdminPlanController;
use App\Http\Controllers\Admin\AdminTeamController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\AiCalling\ActivityController as AiCallingActivityController;
use App\Http\Controllers\AiCalling\AgentController as AiCallingAgentController;
use App\Http\Controllers\AiCalling\CampaignController as AiCallingCampaignController;
use App\Http\Controllers\AiCalling\CreditsController as AiCallingCreditsController;
use App\Http\Controllers\AiCalling\HistoryController as AiCallingHistoryController;
use App\Http\Controllers\AiCalling\LeadPickerController as AiCallingLeadPickerController;
use App\Http\Controllers\AiCalling\NumberController as AiCallingNumberController;
use App\Http\Controllers\AiCalling\OverviewController as AiCallingOverviewController;
use App\Http\Controllers\AiCalling\TestCallController as AiCallingTestCallController;
use App\Http\Controllers\Automation\AutomationSettingsController;
use App\Http\Controllers\Automation\CommandCenterController;
use App\Http\Controllers\Automation\CommandCenterZernioWebhookController;
use App\Http\Controllers\Billing\MapmaticStripeWebhookController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Discover\NicheResearchController;
use App\Http\Controllers\Invoices\InvoiceActionController;
use App\Http\Controllers\Invoices\InvoiceController;
use App\Http\Controllers\Invoices\InvoicePayController;
use App\Http\Controllers\Invoices\RecurringInvoiceController;
use App\Http\Controllers\Leads\BulkLeadDeleteController;
use App\Http\Controllers\Leads\BulkSequenceEnrollmentController;
use App\Http\Controllers\Leads\CompetitorAuditController;
use App\Http\Controllers\Leads\LeadActivityController;
use App\Http\Controllers\Leads\LeadAuditController;
use App\Http\Controllers\Leads\LeadBoardController;
use App\Http\Controllers\Leads\LeadBrandController;
use App\Http\Controllers\Leads\LeadController;
use App\Http\Controllers\Leads\LeadEnrichmentController;
use App\Http\Controllers\Leads\LeadExportController;
use App\Http\Controllers\Leads\LeadImportController;
use App\Http\Controllers\Leads\LeadInboundEmailController;
use App\Http\Controllers\Leads\LeadOutreachController;
use App\Http\Controllers\Leads\LeadProfileController;
use App\Http\Controllers\Leads\LeadReviewController;
use App\Http\Controllers\Leads\LeadSearchController;
use App\Http\Controllers\Leads\LeadTaskController;
use App\Http\Controllers\Leads\SavedLeadSearchController;
use App\Http\Controllers\Leads\SequenceEnrollmentController;
use App\Http\Controllers\Mail\MailInboxController;
use App\Http\Controllers\Messaging\LeadConsentController;
use App\Http\Controllers\Messaging\LeadMessageController;
use App\Http\Controllers\Messaging\MessagingAccountController;
use App\Http\Controllers\Messaging\MessagingInboxController;
use App\Http\Controllers\Messaging\UnipileWebhookController;
use App\Http\Controllers\Messaging\ZernioWebhookController;
use App\Http\Controllers\Outreach\EmailTemplateController;
use App\Http\Controllers\Outreach\FollowUpSequenceController;
use App\Http\Controllers\Outreach\SequenceActivityController;
use App\Http\Controllers\Payments\FlutterwaveWebhookController;
use App\Http\Controllers\Payments\PaymentAccountController;
use App\Http\Controllers\Payments\PayPalWebhookController;
use App\Http\Controllers\Payments\PaystackWebhookController;
use App\Http\Controllers\Payments\StripeWebhookController;
use App\Http\Controllers\PitchVideos\PitchVideoPublicController;
use App\Http\Controllers\Portal\ClientPortalController;
use App\Http\Controllers\Portal\LeadPortalController;
use App\Http\Controllers\Portal\PublicWebsiteAuditController;
use App\Http\Controllers\Proposals\PackageController;
use App\Http\Controllers\Proposals\ProposalActionController;
use App\Http\Controllers\Proposals\ProposalController;
use App\Http\Controllers\Proposals\ProposalDraftController;
use App\Http\Controllers\Proposals\ProposalPublicController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\ResellerController;
use App\Http\Controllers\Sites\AssistantPublicController;
use App\Http\Controllers\Sites\ConceptPreviewController;
use App\Http\Controllers\Sites\DesignTemplatePreviewController;
use App\Http\Controllers\Sites\DomainAllowedController;
use App\Http\Controllers\Sites\LeadSiteController;
use App\Http\Controllers\Sites\PreviewCommentController;
use App\Http\Controllers\Sites\PreviewSectionViewController;
use App\Http\Controllers\Sites\PreviewUnlockController;
use App\Http\Controllers\Sites\SiteAnalyticsController;
use App\Http\Controllers\Sites\SiteAssistantController;
use App\Http\Controllers\Sites\SiteChatController;
use App\Http\Controllers\Sites\SiteConceptController;
use App\Http\Controllers\Sites\SiteContactController;
use App\Http\Controllers\Sites\SiteController;
use App\Http\Controllers\Sites\SiteDesignTemplateController;
use App\Http\Controllers\Sites\SiteDomainController;
use App\Http\Controllers\Sites\SiteEditController;
use App\Http\Controllers\Sites\SiteExportController;
use App\Http\Controllers\Sites\SiteHealthController;
use App\Http\Controllers\Sites\SiteLocaleController;
use App\Http\Controllers\Sites\SiteMediaController;
use App\Http\Controllers\Sites\SitePitchVideoController;
use App\Http\Controllers\Sites\SitePostController;
use App\Http\Controllers\Sites\SitePreviewController;
use App\Http\Controllers\Sites\SitePreviewInterestController;
use App\Http\Controllers\Sites\SitePreviewSettingsController;
use App\Http\Controllers\Sites\SitePublishController;
use App\Http\Controllers\Sites\SiteStagingController;
use App\Http\Controllers\Sites\SiteTransferController;
use App\Http\Controllers\Sites\SiteVersionController;
use App\Http\Controllers\Teams\BrandingController;
use App\Http\Controllers\Teams\BrandingPreviewHostnameController;
use App\Http\Controllers\Teams\IdealCustomerController;
use App\Http\Controllers\Teams\PlanChangeController;
use App\Http\Controllers\Teams\PlanUsageController;
use App\Http\Controllers\Teams\TeamInvitationController;
use App\Http\Controllers\Tutorials\TutorialController;
use App\Http\Controllers\UpsellPageController;
use App\Http\Controllers\Webhooks\JvzooWebhookController;
use App\Http\Controllers\Webhooks\RetellWebhookController;
use App\Http\Middleware\AllowAssistantCors;
use App\Http\Middleware\EnsureAiCallingAvailable;
use App\Http\Middleware\EnsureBrandedPreviewHost;
use App\Http\Middleware\EnsureTeamMembership;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login')->name('home');

Route::middleware(EnsureBrandedPreviewHost::class)->group(function () {
    Route::get('p/concept/{siteConcept}', ConceptPreviewController::class)->name('sites.concepts.preview');
    Route::get('p/{site:slug}/{path?}', SitePreviewController::class)->where('path', '.*')->name('sites.preview');
    Route::post('p/{site:slug}/contact', SiteContactController::class)
        ->middleware('throttle:preview-interest')
        ->name('sites.preview.contact');
    Route::post('p/{site:slug}/interest', SitePreviewInterestController::class)
        ->middleware('throttle:preview-interest')
        ->name('sites.preview.interest');
    Route::post('p/{site:slug}/unlock', [PreviewUnlockController::class, 'store'])
        ->middleware('throttle:preview-interest')
        ->name('sites.preview.unlock');
    Route::post('p/{site:slug}/comments', [PreviewCommentController::class, 'store'])
        ->middleware('throttle:preview-interest')
        ->name('sites.preview.comments');
    Route::post('p/{site:slug}/sections/{section}', PreviewSectionViewController::class)
        ->middleware('throttle:preview-sections')
        ->name('sites.preview.sections');
});

Route::get('internal/domains/allowed', DomainAllowedController::class)->name('domains.allowed');

Route::get('handoff/{site}', [SiteExportController::class, 'handoff'])
    ->middleware('signed')
    ->name('sites.handoff');

Route::get('i/{invoice:public_token}', [InvoicePayController::class, 'show'])->name('invoices.public');
Route::post('i/{invoice:public_token}/pay/{provider}', [InvoicePayController::class, 'pay'])
    ->middleware('throttle:invoice-payments')
    ->name('invoices.public.pay');
Route::get('i/{invoice:public_token}/return/{provider}', [InvoicePayController::class, 'complete'])
    ->middleware('throttle:invoice-payments')
    ->name('invoices.public.return');
Route::get('q/{proposal:public_token}', [ProposalPublicController::class, 'show'])->name('proposals.public');
Route::post('q/{proposal:public_token}/accept', [ProposalPublicController::class, 'accept'])
    ->middleware('throttle:invoice-payments')
    ->name('proposals.public.accept');
Route::post('q/{proposal:public_token}/decline', [ProposalPublicController::class, 'decline'])
    ->middleware('throttle:invoice-payments')
    ->name('proposals.public.decline');

Route::get('v/{pitchVideo:public_token}', [PitchVideoPublicController::class, 'show'])->name('pitch-videos.public');

Route::middleware(AllowAssistantCors::class)->withoutMiddleware('web')->prefix('assistant')->group(function () {
    Route::options('{path}', fn () => response()->noContent())->where('path', '.*');
    Route::get('{key}/config', [AssistantPublicController::class, 'show'])
        ->middleware('throttle:assistant-config')
        ->name('assistant.config');
    Route::post('{key}/chat', [AssistantPublicController::class, 'chat'])
        ->middleware('throttle:assistant-chat')
        ->name('assistant.chat');
    Route::post('{key}/speak', [AssistantPublicController::class, 'speak'])
        ->middleware('throttle:assistant-chat')
        ->name('assistant.speak');
    Route::post('{key}/session', [AssistantPublicController::class, 'session'])
        ->middleware('throttle:assistant-chat')
        ->name('assistant.session');
    Route::post('{key}/lead', [AssistantPublicController::class, 'lead'])
        ->middleware('throttle:assistant-lead')
        ->name('assistant.lead');
});

Route::get('report/{lead:website_audit_public_token}', [PublicWebsiteAuditController::class, 'show'])
    ->name('website-audit.public');

Route::get('c/{lead:portal_token}', [ClientPortalController::class, 'show'])->name('portal.show');
Route::post('c/{lead:portal_token}/approve', [ClientPortalController::class, 'approve'])
    ->middleware('throttle:invoice-payments')
    ->name('portal.approve');
Route::post('c/{lead:portal_token}/feedback', [ClientPortalController::class, 'feedback'])
    ->middleware('throttle:invoice-payments')
    ->name('portal.feedback');
Route::post('webhooks/stripe/{key}', StripeWebhookController::class)->name('webhooks.stripe');
Route::post('webhooks/mapmatic/stripe', MapmaticStripeWebhookController::class)->name('webhooks.mapmatic.stripe');
Route::post('webhooks/paypal/{key}', PayPalWebhookController::class)->name('webhooks.paypal');
Route::post('webhooks/paystack/{key}', PaystackWebhookController::class)->name('webhooks.paystack');
Route::post('webhooks/flutterwave/{key}', FlutterwaveWebhookController::class)->name('webhooks.flutterwave');
Route::post('webhooks/zernio/{key}', ZernioWebhookController::class)->name('webhooks.zernio');
Route::post('webhooks/unipile', UnipileWebhookController::class)->name('webhooks.unipile');
Route::post('unipile/callback', UnipileWebhookController::class)->name('webhooks.unipile.callback');
Route::post('webhooks/zernio/command-center', CommandCenterZernioWebhookController::class)
    ->name('webhooks.zernio.command-center');

Route::post('webhooks/retell', RetellWebhookController::class)->name('webhooks.retell');

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', EnsureUserIsAdmin::class])
    ->group(function () {
        Route::get('/', AdminDashboardController::class)->name('dashboard');
        Route::get('launch-readiness', AdminLaunchReadinessController::class)->name('launch-readiness');
        Route::get('ai-credits', AdminAiCreditsController::class)->name('ai-credits');
        Route::delete('ai-credits', [AdminAiCreditsController::class, 'destroy'])->name('ai-credits.destroy');
        Route::get('ai-calling', [AdminAiCallingSettingsController::class, 'index'])->name('ai-calling.settings');
        Route::put('ai-calling', [AdminAiCallingSettingsController::class, 'update'])->name('ai-calling.settings.update');
        Route::post('ai-calling/accounts/bulk', [AdminAiCallingSettingsController::class, 'updateAccounts'])->name('ai-calling.accounts.bulk');
        Route::put('ai-calling/accounts/{user}', [AdminAiCallingSettingsController::class, 'updateAccount'])->name('ai-calling.accounts.update');
        Route::put('ai-calling/workspaces/{team:id}', [AdminAiCallingSettingsController::class, 'updateWorkspace'])->name('ai-calling.workspaces.update');
        Route::get('ai-calling/credits', [AdminAiCallingCreditsController::class, 'index'])->name('ai-calling.credits');
        Route::post('ai-calling/credits', [AdminAiCallingCreditsController::class, 'grant'])->name('ai-calling.credits.store');
        Route::get('agent-tokens', [AdminAgentTokensController::class, 'index'])->name('agent-tokens.index');
        Route::post('agent-tokens', [AdminAgentTokensController::class, 'store'])->name('agent-tokens.store');
        Route::delete('agent-tokens/{agentToken}', [AdminAgentTokensController::class, 'revoke'])->whereNumber('agentToken')->name('agent-tokens.revoke');
        Route::delete('agent-tokens/{agentToken}/delete', [AdminAgentTokensController::class, 'destroy'])->whereNumber('agentToken')->name('agent-tokens.destroy');
        Route::get('ai-calling/numbers', [AdminAiCallingNumbersController::class, 'index'])->name('ai-calling.numbers');
        Route::put('ai-calling/numbers/shared', [AdminAiCallingNumbersController::class, 'toggle'])->name('ai-calling.numbers.shared');
        Route::get('ai-calling/numbers/search', [AdminAiCallingNumbersController::class, 'search'])->name('ai-calling.numbers.search');
        Route::post('ai-calling/numbers/connect', [AdminAiCallingNumbersController::class, 'connect'])->name('ai-calling.numbers.connect');
        Route::post('ai-calling/numbers/buy', [AdminAiCallingNumbersController::class, 'buy'])->name('ai-calling.numbers.buy');
        Route::post('ai-calling/numbers/{number}/retry', [AdminAiCallingNumbersController::class, 'retry'])->whereNumber('number')->name('ai-calling.numbers.retry');
        Route::patch('ai-calling/numbers/{number}/daily-limit', [AdminAiCallingNumbersController::class, 'dailyLimit'])->whereNumber('number')->name('ai-calling.numbers.daily-limit');
        Route::delete('ai-calling/numbers/{number}', [AdminAiCallingNumbersController::class, 'destroy'])->whereNumber('number')->name('ai-calling.numbers.destroy');

        Route::get('cloudflare-hostnames', [AdminCloudflareHostnameController::class, 'index'])->name('cloudflare-hostnames');
        Route::delete('cloudflare-hostnames/{hostnameId}', [AdminCloudflareHostnameController::class, 'destroy'])->name('cloudflare-hostnames.destroy');

        Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
        Route::post('users', [AdminUserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [AdminUserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [AdminUserController::class, 'update'])->name('users.update');
        Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
        Route::post('users/{user}/suspend', [AdminUserController::class, 'suspend'])->name('users.suspend');
        Route::delete('users/{user}/suspend', [AdminUserController::class, 'restore'])->name('users.restore');
        Route::post('users/{user}/impersonate', [ImpersonationController::class, 'start'])->name('users.impersonate');

        Route::get('teams', [AdminTeamController::class, 'index'])->name('teams.index');
        Route::get('teams/{team}/members', [AdminTeamController::class, 'members'])->name('teams.members');
        Route::put('teams/{team}', [AdminTeamController::class, 'update'])->name('teams.update');
        Route::delete('teams/{team}', [AdminTeamController::class, 'destroy'])->name('teams.destroy');

        Route::get('plans', [AdminPlanController::class, 'index'])->name('plans.index');
        Route::post('plans', [AdminPlanController::class, 'store'])->name('plans.store');
        Route::put('plans/{plan}', [AdminPlanController::class, 'update'])->name('plans.update');
        Route::delete('plans/{plan}', [AdminPlanController::class, 'destroy'])->name('plans.destroy');
    });

Route::post('impersonation/stop', [ImpersonationController::class, 'stop'])->middleware('auth')->name('impersonation.stop');

Route::post('ipn/jvzoo', [JvzooWebhookController::class, 'handle'])->name('ipn.jvzoo');

Route::middleware(['auth', 'access:access_reseller'])->prefix('reseller')->name('reseller.')->group(function () {
    Route::get('/', [ResellerController::class, 'index'])->name('index');
    Route::post('accounts', [ResellerController::class, 'store'])->name('accounts.store');
    Route::delete('accounts/{account}', [ResellerController::class, 'destroy'])->name('accounts.destroy');
});

Route::middleware(['auth', 'access:access_agency_vault'])->get('agency-vault', [UpsellPageController::class, 'show'])
    ->defaults('page', 'agency-vault')
    ->name('agency-vault');
Route::middleware(['auth', 'access:access_online_reputation'])->get('online-reputation', [UpsellPageController::class, 'show'])
    ->defaults('page', 'online-reputation')
    ->name('online-reputation');
Route::middleware(['auth', 'access:access_ai_sales_employee'])->get('ai-sales-employee', [UpsellPageController::class, 'show'])
    ->defaults('page', 'ai-sales-employee')
    ->name('ai-sales-employee');

Route::prefix('{current_team}')
    ->middleware(['auth', EnsureTeamMembership::class])
    ->scopeBindings()
    ->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        Route::prefix('ai-calling')
            ->name('ai-calling.')
            ->middleware(EnsureAiCallingAvailable::class)
            ->group(function () {
                Route::get('/', [AiCallingOverviewController::class, 'index'])->name('index');
                Route::post('kill-switch', [AiCallingOverviewController::class, 'toggleKillSwitch'])->name('kill-switch');
                Route::post('recording', [AiCallingOverviewController::class, 'toggleRecording'])->name('recording');
                Route::post('call-emails', [AiCallingOverviewController::class, 'toggleCallEmails'])->name('call-emails');

                Route::get('agents', [AiCallingAgentController::class, 'index'])->name('agents.index');
                Route::post('agents', [AiCallingAgentController::class, 'store'])->name('agents.store');
                Route::put('agents/{agent}', [AiCallingAgentController::class, 'update'])->whereNumber('agent')->name('agents.update');
                Route::delete('agents/{agent}', [AiCallingAgentController::class, 'destroy'])->whereNumber('agent')->name('agents.destroy');
                Route::post('agents/{agent}/publish', [AiCallingAgentController::class, 'publish'])->whereNumber('agent')->name('agents.publish');

                Route::get('campaigns', [AiCallingCampaignController::class, 'index'])->name('campaigns.index');
                Route::post('campaigns', [AiCallingCampaignController::class, 'store'])->name('campaigns.store');
                Route::post('campaigns/{campaign}/leads', [AiCallingCampaignController::class, 'addLeads'])->whereNumber('campaign')->name('campaigns.leads');
                Route::post('campaigns/{campaign}/status', [AiCallingCampaignController::class, 'setStatus'])->whereNumber('campaign')->name('campaigns.status');
                Route::post('campaigns/bulk-delete', [AiCallingCampaignController::class, 'bulkDestroy'])->name('campaigns.bulk-destroy');
                Route::delete('campaigns/{campaign}', [AiCallingCampaignController::class, 'destroy'])->whereNumber('campaign')->name('campaigns.destroy');
                Route::get('leads', AiCallingLeadPickerController::class)->name('leads');

                Route::post('test-calls', [AiCallingTestCallController::class, 'store'])->middleware('throttle:test-calls')->name('test-calls.store');
                Route::get('test-calls/active', [AiCallingTestCallController::class, 'active'])->name('test-calls.active');
                Route::get('test-calls/{session}', [AiCallingTestCallController::class, 'show'])->whereNumber('session')->name('test-calls.show');
                Route::post('test-calls/{session}/end', [AiCallingTestCallController::class, 'end'])->whereNumber('session')->name('test-calls.end');

                Route::get('history', [AiCallingHistoryController::class, 'index'])->name('history');
                Route::get('history/{session}/transcript', [AiCallingHistoryController::class, 'transcript'])->whereNumber('session')->name('history.transcript');
                Route::get('history/{session}/recording', [AiCallingHistoryController::class, 'recording'])->whereNumber('session')->name('history.recording');
                Route::get('credits', AiCallingCreditsController::class)->name('credits');
                Route::get('activity', AiCallingActivityController::class)->name('activity');

                Route::get('numbers/free', [AiCallingNumberController::class, 'free'])->name('numbers.free');
                Route::get('numbers/search', [AiCallingNumberController::class, 'search'])->middleware('throttle:30,1')->name('numbers.search');
                Route::post('numbers', [AiCallingNumberController::class, 'store'])->middleware('throttle:10,1')->name('numbers.store');
                Route::post('numbers/buy', [AiCallingNumberController::class, 'buy'])->middleware('throttle:5,1')->name('numbers.buy');
                Route::post('numbers/verify', [AiCallingNumberController::class, 'verify'])->middleware('throttle:5,1')->name('numbers.verify');
                Route::delete('numbers/orders/{order}', [AiCallingNumberController::class, 'cancelOrder'])->whereNumber('order')->name('numbers.orders.destroy');
                Route::put('numbers/{number}/forwarding', [AiCallingNumberController::class, 'forward'])->whereNumber('number')->middleware('throttle:10,1')->name('numbers.forwarding');
                Route::delete('numbers/{number}', [AiCallingNumberController::class, 'destroy'])->whereNumber('number')->middleware('throttle:10,1')->name('numbers.destroy');
            });

        Route::get('leads', [LeadController::class, 'index'])->name('leads.index');
        Route::get('leads/board', LeadBoardController::class)->name('leads.board');
        Route::get('leads/export', LeadExportController::class)->name('leads.export');
        Route::delete('leads/bulk', BulkLeadDeleteController::class)->name('leads.bulk.destroy');
        Route::patch('leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
        Route::delete('leads/{lead}', [LeadController::class, 'destroy'])->name('leads.destroy');
        Route::get('leads/{lead}/edit', [LeadProfileController::class, 'edit'])->name('leads.edit');
        Route::put('leads/{lead}/profile', [LeadProfileController::class, 'update'])->name('leads.profile.update');
        Route::post('leads/{lead}/email-lookup', [LeadProfileController::class, 'lookupEmail'])
            ->middleware('throttle:lead-searches')
            ->name('leads.email-lookup');
        Route::post('lead-searches', [LeadSearchController::class, 'store'])
            ->middleware('throttle:lead-searches')
            ->name('lead-searches.store');
        Route::delete('lead-searches/{leadSearch}', [LeadSearchController::class, 'destroy'])
            ->name('lead-searches.destroy');
        Route::post('saved-lead-searches', [SavedLeadSearchController::class, 'store'])
            ->name('saved-lead-searches.store');
        Route::post('saved-lead-searches/{savedLeadSearch}/run', [SavedLeadSearchController::class, 'run'])
            ->middleware('throttle:lead-searches')
            ->name('saved-lead-searches.run');
        Route::delete('saved-lead-searches/{savedLeadSearch}', [SavedLeadSearchController::class, 'destroy'])
            ->name('saved-lead-searches.destroy');
        Route::post('lead-imports', [LeadImportController::class, 'store'])
            ->middleware('throttle:lead-searches')
            ->name('lead-imports.store');

        Route::post('leads/{lead}/audit', [LeadAuditController::class, 'store'])
            ->middleware('throttle:lead-audits')
            ->name('leads.audit.store');
        Route::post('leads/{lead}/brand', [LeadBrandController::class, 'store'])
            ->middleware('throttle:lead-audits')
            ->name('leads.brand.store');
        Route::post('leads/{lead}/enrichment', [LeadEnrichmentController::class, 'store'])
            ->middleware('throttle:lead-audits')
            ->name('leads.enrichment.store');
        Route::post('leads/{lead}/outreach', [LeadOutreachController::class, 'store'])
            ->middleware('throttle:outreach')
            ->name('leads.outreach.store');
        Route::post('leads/{lead}/inbound-email', [LeadInboundEmailController::class, 'store'])
            ->middleware('throttle:outreach')
            ->name('leads.inbound-email.store');
        Route::post('leads/{lead}/reviews', [LeadReviewController::class, 'store'])
            ->middleware('throttle:review-fetches')
            ->name('leads.reviews.store');
        Route::patch('leads/{lead}/reviews/{review}', [LeadReviewController::class, 'update'])->name('leads.reviews.update');
        Route::post('leads/{lead}/notes', [LeadActivityController::class, 'store'])->name('leads.notes.store');

        Route::get('mail-inbox', [MailInboxController::class, 'index'])->name('mail-inbox.index');
        Route::put('mail-inbox', [MailInboxController::class, 'store'])->name('mail-inbox.store');
        Route::post('mail-inbox/sync', [MailInboxController::class, 'sync'])->name('mail-inbox.sync');
        Route::delete('mail-inbox', [MailInboxController::class, 'destroy'])->name('mail-inbox.destroy');

        Route::get('email-templates', [EmailTemplateController::class, 'index'])->name('email-templates.index');
        Route::post('email-templates', [EmailTemplateController::class, 'store'])->name('email-templates.store');
        Route::put('email-templates/{emailTemplate}', [EmailTemplateController::class, 'update'])->name('email-templates.update');
        Route::delete('email-templates/{emailTemplate}', [EmailTemplateController::class, 'destroy'])->name('email-templates.destroy');

        Route::get('sequences', [FollowUpSequenceController::class, 'index'])->name('sequences.index');
        Route::get('sequences/activity', [SequenceActivityController::class, 'index'])->name('sequences.activity');
        Route::post('sequences/generate', [FollowUpSequenceController::class, 'generate'])->name('sequences.generate');
        Route::post('sequences', [FollowUpSequenceController::class, 'store'])->name('sequences.store');
        Route::put('sequences/{followUpSequence}', [FollowUpSequenceController::class, 'update'])->name('sequences.update');
        Route::delete('sequences/{followUpSequence}', [FollowUpSequenceController::class, 'destroy'])->name('sequences.destroy');

        Route::post('leads/bulk-enrollments', [BulkSequenceEnrollmentController::class, 'store'])->name('leads.enrollments.bulk');
        Route::post('leads/{lead}/enrollments', [SequenceEnrollmentController::class, 'store'])->name('leads.enrollments.store');
        Route::delete('leads/{lead}/enrollments/{enrollment}', [SequenceEnrollmentController::class, 'destroy'])->name('leads.enrollments.destroy');
        Route::post('leads/{lead}/tasks', [LeadTaskController::class, 'store'])->name('leads.tasks.store');
        Route::patch('leads/{lead}/tasks/{task}', [LeadTaskController::class, 'update'])->name('leads.tasks.update');
        Route::delete('leads/{lead}/tasks/{task}', [LeadTaskController::class, 'destroy'])->name('leads.tasks.destroy');
        Route::post('leads/{lead}/competitor-audit', [CompetitorAuditController::class, 'store'])
            ->middleware('throttle:lead-audits')
            ->name('leads.competitor-audit.store');

        Route::get('reports', ReportController::class)->name('reports.index');
        Route::get('research', [NicheResearchController::class, 'index'])->name('research.index');
        Route::post('research', [NicheResearchController::class, 'store'])->name('research.store');
        Route::get('ideal-customer', [IdealCustomerController::class, 'edit'])->name('ideal-customer.edit');
        Route::put('ideal-customer', [IdealCustomerController::class, 'update'])->name('ideal-customer.update');

        Route::get('tutorials', TutorialController::class)->name('tutorials.index');

        Route::get('automations', [AutomationSettingsController::class, 'index'])->name('automations.index');
        Route::put('automations', [AutomationSettingsController::class, 'update'])->name('automations.update');

        Route::get('command-center', [CommandCenterController::class, 'index'])->name('command-center.index');
        Route::put('command-center/mode', [CommandCenterController::class, 'updateMode'])->name('command-center.mode');
        Route::get('command-center/messages', [CommandCenterController::class, 'history'])->name('command-center.messages.history');
        Route::post('command-center/messages', [CommandCenterController::class, 'store'])->name('command-center.messages.store');
        Route::post('command-center/pending/{pendingAction}/approve', [CommandCenterController::class, 'approvePending'])->name('command-center.pending.approve');
        Route::delete('command-center/pending/{pendingAction}', [CommandCenterController::class, 'dismissPending'])->name('command-center.pending.dismiss');
        Route::delete('command-center/conversation', [CommandCenterController::class, 'destroy'])->name('command-center.conversation.destroy');

        Route::get('site-design-templates', [SiteDesignTemplateController::class, 'index'])
            ->name('site-design-templates.index');
        Route::get('leads/{lead}/design-preview/{designTemplate}/{path?}', DesignTemplatePreviewController::class)
            ->whereNumber('designTemplate')
            ->where('path', '.*')
            ->name('leads.design-preview');
        Route::post('leads/{lead}/site', [LeadSiteController::class, 'store'])
            ->middleware('throttle:site-generation')
            ->name('leads.site.store');
        Route::post('leads/{lead}/concepts', [SiteConceptController::class, 'store'])
            ->middleware('throttle:site-generation')
            ->name('leads.concepts.store');
        Route::post('leads/{lead}/concepts/{concept}/choose', [SiteConceptController::class, 'choose'])
            ->name('leads.concepts.choose');

        Route::get('sites', [SiteController::class, 'index'])->name('sites.index');
        Route::get('sites/{site}/analytics', SiteAnalyticsController::class)->name('sites.analytics');
        Route::get('sites/{site}/edit', [SiteController::class, 'edit'])->name('sites.edit');
        Route::put('sites/{site}', [SiteController::class, 'update'])->name('sites.update');
        Route::post('sites/{site}/edits', [SiteEditController::class, 'store'])
            ->middleware('throttle:site-edits')
            ->name('sites.edits.store');
        Route::post('sites/{site}/media', [SiteMediaController::class, 'store'])
            ->middleware('throttle:site-edits')
            ->name('sites.media.store');
        Route::post('sites/{site}/locales', [SiteLocaleController::class, 'store'])
            ->middleware('throttle:site-edits')
            ->name('sites.locales.store');
        Route::delete('sites/{site}/media', [SiteMediaController::class, 'destroy'])->name('sites.media.destroy');
        Route::post('sites/{site}/media/undo', [SiteMediaController::class, 'undo'])
            ->middleware('throttle:site-edits')
            ->name('sites.media.undo');
        Route::get('sites/{site}/export', SiteExportController::class)->name('sites.export');
        Route::post('sites/{site}/posts', [SitePostController::class, 'store'])->name('sites.posts.store');
        Route::put('sites/{site}/posts/{post}', [SitePostController::class, 'update'])->name('sites.posts.update');
        Route::delete('sites/{site}/posts/{post}', [SitePostController::class, 'destroy'])->name('sites.posts.destroy');
        Route::post('sites/{site}/domains', [SiteDomainController::class, 'store'])->name('sites.domains.store');
        Route::post('sites/{site}/domains/{domain}/verify', [SiteDomainController::class, 'verify'])->name('sites.domains.verify');
        Route::delete('sites/{site}/domains/{domain}', [SiteDomainController::class, 'destroy'])->name('sites.domains.destroy');
        Route::post('sites/{site}/publish', [SitePublishController::class, 'store'])->name('sites.publish.store');
        Route::delete('sites/{site}/publish', [SitePublishController::class, 'destroy'])->name('sites.publish.destroy');
        Route::post('sites/{site}/staging', [SiteStagingController::class, 'store'])->name('sites.staging.store');
        Route::delete('sites/{site}/staging', [SiteStagingController::class, 'destroy'])->name('sites.staging.destroy');
        Route::post('sites/{site}/staging/promote', [SiteStagingController::class, 'promote'])->name('sites.staging.promote');
        Route::post('sites/{site}/versions/{version}/restore', [SiteVersionController::class, 'restore'])->name('sites.versions.restore');
        Route::post('sites/{site}/chat', [SiteChatController::class, 'store'])
            ->middleware('throttle:site-generation')
            ->name('sites.chat.store');
        Route::delete('sites/{site}/chat', [SiteChatController::class, 'destroy'])
            ->name('sites.chat.destroy');
        Route::post('sites/{site}/chat/retry', [SiteChatController::class, 'retry'])
            ->middleware('throttle:site-generation')
            ->name('sites.chat.retry');
        Route::put('sites/{site}/preview-access', [SitePreviewSettingsController::class, 'update'])->name('sites.preview-access.update');
        Route::post('sites/{site}/pitch-video/script', [SitePitchVideoController::class, 'script'])
            ->middleware('throttle:site-edits')
            ->name('sites.pitch-video.script');
        Route::post('sites/{site}/pitch-video/voice-preview', [SitePitchVideoController::class, 'previewVoice'])
            ->middleware('throttle:site-edits')
            ->name('sites.pitch-video.voice-preview');
        Route::post('sites/{site}/pitch-video', [SitePitchVideoController::class, 'store'])
            ->middleware('throttle:site-edits')
            ->name('sites.pitch-video.store');
        Route::delete('sites/{site}/pitch-video', [SitePitchVideoController::class, 'destroy'])->name('sites.pitch-video.destroy');
        Route::put('sites/{site}/assistant', [SiteAssistantController::class, 'update'])
            ->middleware('throttle:site-edits')
            ->name('sites.assistant.update');
        Route::post('sites/{site}/assistant/knowledge', [SiteAssistantController::class, 'knowledge'])
            ->middleware('throttle:site-edits')
            ->name('sites.assistant.knowledge');
        Route::post('sites/{site}/assistant/voice-preview', [SiteAssistantController::class, 'previewVoice'])
            ->middleware('throttle:site-edits')
            ->name('sites.assistant.voice-preview');
        Route::post('sites/{site}/health', [SiteHealthController::class, 'store'])->name('sites.health.store');
        Route::post('sites/{site}/transfer', [SiteTransferController::class, 'store'])->name('sites.transfer.store');

        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
        Route::post('invoices', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
        Route::put('invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
        Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
        Route::post('invoices/{invoice}/send', [InvoiceActionController::class, 'send'])->name('invoices.send');
        Route::post('invoices/{invoice}/paid', [InvoiceActionController::class, 'markPaid'])->name('invoices.paid');
        Route::post('invoices/{invoice}/void', [InvoiceActionController::class, 'void'])->name('invoices.void');
        Route::post('invoices/{invoice}/refund', [InvoiceActionController::class, 'refund'])->name('invoices.refund');

        Route::get('recurring-invoices', [RecurringInvoiceController::class, 'index'])->name('recurring-invoices.index');
        Route::post('recurring-invoices', [RecurringInvoiceController::class, 'store'])->name('recurring-invoices.store');
        Route::put('recurring-invoices/{recurringInvoice}', [RecurringInvoiceController::class, 'update'])->name('recurring-invoices.update');
        Route::put('recurring-invoices/{recurringInvoice}/site', [RecurringInvoiceController::class, 'linkSite'])->name('recurring-invoices.site');
        Route::post('recurring-invoices/{recurringInvoice}/toggle', [RecurringInvoiceController::class, 'toggle'])->name('recurring-invoices.toggle');
        Route::delete('recurring-invoices/{recurringInvoice}', [RecurringInvoiceController::class, 'destroy'])->name('recurring-invoices.destroy');

        Route::get('payments', [PaymentAccountController::class, 'index'])->name('payments.index');
        Route::put('payments/{provider}', [PaymentAccountController::class, 'store'])->name('payments.connect');
        Route::patch('payments/{provider}', [PaymentAccountController::class, 'update'])->name('payments.update');
        Route::delete('payments/{provider}', [PaymentAccountController::class, 'destroy'])->name('payments.disconnect');
        Route::get('messaging', [MessagingAccountController::class, 'index'])->name('messaging.index');
        Route::put('messaging', [MessagingAccountController::class, 'store'])->name('messaging.store');
        Route::post('messaging/whatsapp/connect', [MessagingAccountController::class, 'connect'])->name('messaging.whatsapp.connect');
        Route::get('messaging/whatsapp/callback', [MessagingAccountController::class, 'callback'])->name('messaging.whatsapp.callback');
        Route::delete('messaging', [MessagingAccountController::class, 'destroy'])->name('messaging.destroy');
        Route::get('messaging/inbox', [MessagingInboxController::class, 'index'])->name('messaging.inbox');
        Route::post('messaging/inbox/new', [MessagingInboxController::class, 'start'])->name('messaging.inbox.start');
        Route::delete('messaging/inbox/{lead}', [MessagingInboxController::class, 'destroy'])->name('messaging.inbox.destroy');
        Route::post('leads/{lead}/messages', [LeadMessageController::class, 'store'])->middleware('throttle:outreach')->name('leads.messages.store');
        Route::put('leads/{lead}/messaging-consent', [LeadConsentController::class, 'store'])->name('leads.consent.store');
        Route::delete('leads/{lead}/messaging-consent', [LeadConsentController::class, 'destroy'])->name('leads.consent.destroy');

        Route::get('plan', PlanUsageController::class)->name('plan.index');
        Route::post('plan/{plan}', PlanChangeController::class)
            ->withoutScopedBindings()
            ->name('plan.change');
        Route::get('branding', [BrandingController::class, 'edit'])->name('branding.edit');
        Route::put('branding', [BrandingController::class, 'update'])->name('branding.update');
        Route::post('branding/preview-domain', [BrandingPreviewHostnameController::class, 'store'])->name('branding.preview-domain.store');
        Route::post('branding/preview-domain/verify', [BrandingPreviewHostnameController::class, 'verify'])->name('branding.preview-domain.verify');
        Route::delete('branding/preview-domain', [BrandingPreviewHostnameController::class, 'destroy'])->name('branding.preview-domain.destroy');

        Route::post('leads/{lead}/portal', [LeadPortalController::class, 'store'])->name('leads.portal.store');
        Route::delete('leads/{lead}/portal', [LeadPortalController::class, 'destroy'])->name('leads.portal.destroy');

        Route::get('packages', [PackageController::class, 'index'])->name('packages.index');
        Route::post('packages', [PackageController::class, 'store'])->name('packages.store');
        Route::post('packages/seed-defaults', [PackageController::class, 'seedDefaults'])->name('packages.seed-defaults');
        Route::put('packages/{package}', [PackageController::class, 'update'])->name('packages.update');
        Route::delete('packages/{package}', [PackageController::class, 'destroy'])->name('packages.destroy');

        Route::get('proposals', [ProposalController::class, 'index'])->name('proposals.index');
        Route::get('proposals/create', [ProposalController::class, 'create'])->name('proposals.create');
        Route::post('proposals/draft-copy', ProposalDraftController::class)->name('proposals.draft-copy');
        Route::post('proposals', [ProposalController::class, 'store'])->name('proposals.store');
        Route::get('proposals/{proposal}/edit', [ProposalController::class, 'edit'])->name('proposals.edit');
        Route::put('proposals/{proposal}', [ProposalController::class, 'update'])->name('proposals.update');
        Route::delete('proposals/{proposal}', [ProposalController::class, 'destroy'])->name('proposals.destroy');
        Route::post('proposals/{proposal}/send', [ProposalActionController::class, 'send'])->name('proposals.send');
        Route::post('proposals/{proposal}/preview-email', [ProposalActionController::class, 'preview'])->name('proposals.preview-email');
    });

Route::middleware(['auth'])->group(function () {
    Route::post('invitations/{invitation}/accept', [TeamInvitationController::class, 'accept'])->name('invitations.accept');
    Route::delete('invitations/{invitation}', [TeamInvitationController::class, 'decline'])->name('invitations.decline');
});

require __DIR__.'/settings.php';

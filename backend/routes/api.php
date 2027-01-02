<?php

use App\Http\Controllers\Api\Admin\Auth\PermissionController;
use App\Http\Controllers\Api\Admin\Auth\RoleController;
use App\Http\Controllers\Api\Admin\Auth\UserController;
use App\Http\Controllers\Api\Admin\Cms\EventController as AdminEventController;
use App\Http\Controllers\Api\Admin\Cms\MediaController;
use App\Http\Controllers\Api\Admin\Cms\PageController as AdminPageController;
use App\Http\Controllers\Api\Admin\Cms\SectionContentController;
use App\Http\Controllers\Api\Admin\Cms\SectionController;
use App\Http\Controllers\Api\Admin\Content\ContactChannelController as AdminContactChannelController;
use App\Http\Controllers\Api\Admin\Content\DailyQuoteController as AdminDailyQuoteController;
use App\Http\Controllers\Api\Admin\Content\DonationMethodController as AdminDonationMethodController;
use App\Http\Controllers\Api\Admin\Content\MusicController as AdminMusicController;
use App\Http\Controllers\Api\Admin\Content\SitPresetController as AdminSitPresetController;
use App\Http\Controllers\Api\Admin\Content\TestimonialController as AdminTestimonialController;
use App\Http\Controllers\Api\Admin\Content\VolunteerCategoryController as AdminVolunteerCategoryController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\DashboardLayoutController;
use App\Http\Controllers\Api\Admin\Detox\DetoxAdminController;
use App\Http\Controllers\Api\Admin\Engage\AnnouncementController;
use App\Http\Controllers\Api\Admin\Engage\BroadcastController as AdminBroadcastController;
use App\Http\Controllers\Api\Admin\Engage\QrCodeController;
use App\Http\Controllers\Api\Admin\Engage\RegistrationFormController as AdminRegistrationFormController;
use App\Http\Controllers\Api\Admin\Engage\RegistrationFormSubmissionController;
use App\Http\Controllers\Api\Admin\Kids\KidsAdminController;
use App\Http\Controllers\Api\Admin\Languages\LanguageController as AdminLanguageController;
use App\Http\Controllers\Api\Admin\Languages\UiStringController as AdminUiStringController;
use App\Http\Controllers\Api\Admin\Mitra\MitraAdminController;
use App\Http\Controllers\Api\Admin\People\ContactSubmissionController;
use App\Http\Controllers\Api\Admin\People\DataSyncController;
use App\Http\Controllers\Api\Admin\People\MemberController;
use App\Http\Controllers\Api\Admin\People\MemberJourneyController;
use App\Http\Controllers\Api\Admin\People\MembershipDriveController;
use App\Http\Controllers\Api\Admin\People\VolunteerApplicationController as AdminVolunteerApplicationController;
use App\Http\Controllers\Api\Admin\Reports\ReportController;
use App\Http\Controllers\Api\Admin\Settings\SettingController as AdminSettingController;
use App\Http\Controllers\Api\Admin\Site\GoLiveController;
use App\Http\Controllers\Api\Admin\Site\SiteContentController as AdminSiteContentController;
use App\Http\Controllers\Api\Admin\Support\SupportAgentController;
use App\Http\Controllers\Api\Admin\Volunteers\VolunteerCityController as AdminVolunteerCityController;
use App\Http\Controllers\Api\Admin\Volunteers\VolunteerEventController as AdminVolunteerEventController;
use App\Http\Controllers\Api\Practitioner\PractitionerController;
use App\Http\Controllers\Api\Public\Auth\AuthController;
use App\Http\Controllers\Api\Public\Auth\MemberAuthController;
use App\Http\Controllers\Api\Public\Auth\OAuthController;
use App\Http\Controllers\Api\Public\Cms\EventController;
use App\Http\Controllers\Api\Public\Cms\PageController;
use App\Http\Controllers\Api\Public\Content\ContactChannelController;
use App\Http\Controllers\Api\Public\Content\DailyQuoteController;
use App\Http\Controllers\Api\Public\Content\DonationMethodController;
use App\Http\Controllers\Api\Public\Content\MusicController;
use App\Http\Controllers\Api\Public\Content\SitPresetController;
use App\Http\Controllers\Api\Public\Content\TestimonialController;
use App\Http\Controllers\Api\Public\Content\VolunteerCategoryController;
use App\Http\Controllers\Api\Public\Engage\BroadcastController;
use App\Http\Controllers\Api\Public\Engage\RegistrationFormController;
use App\Http\Controllers\Api\Public\Kids\KidsProgramController;
use App\Http\Controllers\Api\Public\Languages\LanguageController;
use App\Http\Controllers\Api\Public\Languages\UiStringController;
use App\Http\Controllers\Api\Public\Member\DetoxController;
use App\Http\Controllers\Api\Public\Member\HostedEventController;
use App\Http\Controllers\Api\Public\Member\JournalController;
use App\Http\Controllers\Api\Public\Member\KidsController as MemberKidsController;
use App\Http\Controllers\Api\Public\Member\LiveSessionController;
use App\Http\Controllers\Api\Public\Member\OverviewController as MemberOverviewController;
use App\Http\Controllers\Api\Public\Member\PracticeSessionController;
use App\Http\Controllers\Api\Public\Member\ProfileController as MemberProfileController;
use App\Http\Controllers\Api\Public\Member\ReferralController;
use App\Http\Controllers\Api\Public\Mitra\MitraController;
use App\Http\Controllers\Api\Public\People\ContactController;
use App\Http\Controllers\Api\Public\People\VolunteerApplicationController;
use App\Http\Controllers\Api\Public\Settings\SettingController;
use App\Http\Controllers\Api\Public\Site\SiteContentController;
use App\Http\Controllers\Api\Public\Support\GrievanceController;
use App\Http\Controllers\Api\Public\Volunteers\VolunteerCityController;
use App\Http\Controllers\Api\Public\Volunteers\VolunteerEventController;
use App\Http\Controllers\Api\Support\EventRegistrationController as SupportEventRegistrationController;
use App\Http\Controllers\Api\Support\MemberTicketController;
use App\Http\Controllers\Api\Support\SupportAuthController;
use App\Http\Controllers\Api\Support\SupportDashboardController;
use App\Http\Controllers\Api\Support\TicketController as SupportTicketController;
use App\Services\Auth\OAuthService;
use App\Http\Middleware\BlockDetoxViewer;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // ---- Public, read-only ----

    // Legacy flat content blocks (page_contents) — kept working alongside the
    // newer pages/sections system below; see ADMIN_PANEL_PLAN.md §16 and
    // BACKEND_DB_API_PLAN.md for why both exist for now.

    // Public site pages (home, about, …): published JSON copy, defaults ship with the frontend.
    Route::get('/site-content/{page}', [SiteContentController::class, 'show']);

    Route::get('/pages', [PageController::class, 'index']);
    Route::get('/pages/{slug}', [PageController::class, 'show']);
    Route::get('/languages/enabled', [LanguageController::class, 'enabled']);
    Route::get('/ui-strings', [UiStringController::class, 'index']);
    Route::get('/events', [EventController::class, 'index']);
    Route::get('/settings', [SettingController::class, 'index']);
    Route::get('/music', [MusicController::class, 'index']);
    Route::get('/daily-quote', [DailyQuoteController::class, 'index']);
    Route::get('/sit-presets', [SitPresetController::class, 'index']);
    Route::get('/testimonials', [TestimonialController::class, 'index']);
    Route::get('/testimonials/featured', [TestimonialController::class, 'featured']);
    Route::get('/testimonials/videos', [TestimonialController::class, 'videos']);
    Route::get('/youtube/shorts', [TestimonialController::class, 'shorts']);
    Route::get('/youtube/topics', [TestimonialController::class, 'topics']);
    Route::get('/contact-channels', [ContactChannelController::class, 'index']);
    Route::get('/donation-methods', [DonationMethodController::class, 'index']);
    Route::get('/broadcasts/active', [BroadcastController::class, 'active']);
    Route::get('/volunteer-categories', [VolunteerCategoryController::class, 'index']);

    Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1');
    Route::post('/volunteer-applications', [VolunteerApplicationController::class, 'store'])->middleware('throttle:5,1');

    // Events held by volunteers (approved by admin): details and registration.
    Route::get('/cities', [VolunteerCityController::class, 'index']);
    Route::get('/cities/{slug}', [VolunteerCityController::class, 'show']);
    Route::get('/volunteer-events/{slug}', [VolunteerEventController::class, 'show']);
    Route::post('/volunteer-events/{slug}/register', [VolunteerEventController::class, 'register'])->middleware('throttle:10,1,event-register');

    Route::get('/kids/program', [KidsProgramController::class, 'show']);
    // Grievance cell: only the grievance chief can read what is sent here.
    Route::get('/grievances/options', [GrievanceController::class, 'options']);
    Route::post('/grievances', [GrievanceController::class, 'store'])->middleware('throttle:5,1');

    // Dhyana Mitra (/mitra): answers from Sir's talks in the asker's language, pass-it-on share links, voice in/out.
    // Each limit has its own counter (the 3rd throttle argument): one visit asks, votes, shares and may write to the team.
    Route::prefix('mitra')->group(function () {
        Route::get('/config', [MitraController::class, 'config']);
        Route::post('/ask', [MitraController::class, 'ask'])->middleware('throttle:10,1,mitra-ask');
        Route::get('/answers/{code}', [MitraController::class, 'show']);
        Route::post('/answers/{code}/feedback', [MitraController::class, 'feedback'])->middleware('throttle:30,1,mitra-vote');
        Route::post('/answers/{code}/report', [MitraController::class, 'report'])->middleware('throttle:10,1,mitra-report');
        Route::post('/qr-open', [MitraController::class, 'qrOpen'])->middleware('throttle:10,1,mitra-qr');
        Route::post('/s/{token}/event', [MitraController::class, 'shareEvent'])->middleware('throttle:30,1,mitra-share-event');
        Route::post('/answers/{code}/share', [MitraController::class, 'share'])->middleware('throttle:20,1,mitra-share');
        Route::get('/answers/{code}/audio', [MitraController::class, 'audio'])->middleware('throttle:30,1,mitra-audio');
        Route::get('/s/{token}', [MitraController::class, 'shared']);
        Route::get('/og/{kind}/{id}', [MitraController::class, 'og'])->middleware('throttle:120,1,mitra-og');
        Route::get('/og-image/{code}.jpg', [MitraController::class, 'ogImage'])->middleware('throttle:120,1,mitra-og-img');
        Route::post('/team', [MitraController::class, 'team'])->middleware('throttle:5,1,mitra-team');
        Route::post('/transcribe', [MitraController::class, 'transcribe'])->middleware('throttle:20,1,mitra-voice');
    });
    Route::get('/registration-forms/{slug}', [RegistrationFormController::class, 'show']);
    Route::post('/registration-forms/{slug}/submit', [RegistrationFormController::class, 'submit'])->middleware('throttle:5,1');

    // ---- Member auth (public sign-up / sign-in, e.g. /join) ----
    // Both entry points below issue Member tokens, so they share /auth/me and
    // /auth/logout — do not register those twice or the later one silently wins.
    Route::get('/auth/{provider}/redirect', [OAuthController::class, 'redirect'])
        ->whereIn('provider', OAuthService::PROVIDERS)
        ->middleware('throttle:20,1');
    Route::match(['get', 'post'], '/auth/{provider}/callback', [OAuthController::class, 'callback'])
        ->whereIn('provider', OAuthService::PROVIDERS)
        ->middleware('throttle:20,1');
    // Phone app: Google ID token in, member token out.
    Route::post('/auth/google/app', [OAuthController::class, 'googleApp'])->middleware('throttle:20,1');
    // Google-only in production: demo + email/password only when MEMBER_PASSWORD_LOGIN=true.
    if (config('services.member_auth.password_and_demo')) {
        Route::post('/auth/demo', [OAuthController::class, 'demo'])->middleware('throttle:10,1');
        Route::post('/auth/register', [MemberAuthController::class, 'register'])->middleware('throttle:10,1');
        Route::post('/auth/login', [MemberAuthController::class, 'login'])->middleware('throttle:10,1');
    }

    Route::middleware(['auth:sanctum', 'member'])->group(function () {
        Route::post('/auth/logout', [MemberAuthController::class, 'logout']);
        Route::get('/auth/me', [MemberAuthController::class, 'me']);

        Route::prefix('member')->group(function () {
            Route::get('/overview', [MemberOverviewController::class, 'index']);
            Route::get('/practice-sessions', [PracticeSessionController::class, 'index']);
            Route::post('/practice-sessions', [PracticeSessionController::class, 'store']);
            Route::get('/journal', [JournalController::class, 'index']);
            Route::post('/journal', [JournalController::class, 'store']);
            Route::put('/journal/{journalEntry}', [JournalController::class, 'update']);
            Route::delete('/journal/{journalEntry}', [JournalController::class, 'destroy']);
            Route::get('/live-sessions', [LiveSessionController::class, 'index']);
            Route::get('/referral', [ReferralController::class, 'index']);
            Route::put('/profile', [MemberProfileController::class, 'update']);

            // The 41-day detox journey: their own leaves, notes, kanji jar and letter.
            Route::get('/detox', [DetoxController::class, 'show']);
            Route::post('/detox', [DetoxController::class, 'store'])->middleware('throttle:10,1,detox-start');
            Route::put('/detox', [DetoxController::class, 'update']);
            Route::delete('/detox', [DetoxController::class, 'destroy']);
            Route::put('/detox/days/{day}', [DetoxController::class, 'day'])->whereNumber('day');
            Route::post('/detox/unwell', [DetoxController::class, 'unwell'])->middleware('throttle:10,1,detox-unwell');
            Route::post('/detox/resume', [DetoxController::class, 'resume']);
            Route::post('/detox/notes', [DetoxController::class, 'storeNote'])->middleware('throttle:20,1,detox-note');
            Route::delete('/detox/notes/{note}', [DetoxController::class, 'destroyNote'])->whereNumber('note');
            Route::get('/detox/notes/{note}/photo', [DetoxController::class, 'photo'])->whereNumber('note');

            // Events this volunteer holds.
            Route::get('/events', [HostedEventController::class, 'index']);
            Route::post('/events', [HostedEventController::class, 'store'])->middleware('throttle:10,1,event-propose');
            Route::put('/events/{event}', [HostedEventController::class, 'update']);
            Route::put('/events/{event}/whatsapp', [HostedEventController::class, 'whatsapp'])->middleware('throttle:10,1,event-whatsapp');
            Route::post('/cities', [HostedEventController::class, 'storeCity'])->middleware('throttle:10,1,city-propose');
            Route::put('/cities/{city}', [HostedEventController::class, 'updateCity']);
            Route::put('/cities/{city}/whatsapp', [HostedEventController::class, 'cityWhatsapp']);
            Route::post('/events/{event}/cancel', [HostedEventController::class, 'cancel']);
            Route::get('/events/{event}/registrations', [HostedEventController::class, 'registrations']);

            // Kids Meditation Circle: the parent's own household, consents and photo choices.
            Route::get('/kids', [MemberKidsController::class, 'show']);
            Route::post('/kids', [MemberKidsController::class, 'store'])->middleware('throttle:10,1');
            Route::put('/kids/{kid}/media', [MemberKidsController::class, 'media']);
            Route::post('/kids/{kid}/withdraw', [MemberKidsController::class, 'withdrawKid']);
            Route::get('/kids/consents/{consent}', [MemberKidsController::class, 'consent']);
            Route::put('/password', [MemberProfileController::class, 'updatePassword']);

            // Their own support questions (tickets): status, replies, rating.
            Route::get('/tickets', [MemberTicketController::class, 'index']);
            Route::get('/tickets/{id}', [MemberTicketController::class, 'show'])->whereNumber('id');
            Route::post('/tickets/{id}/comments', [MemberTicketController::class, 'comment'])->whereNumber('id')->middleware('throttle:20,1');
            Route::post('/tickets/{id}/rating', [MemberTicketController::class, 'rate'])->whereNumber('id');
        });
    });

    // ---- Support desk ----
    // Core support: phone + PIN. Volunteers use their member (Google) token on the same routes.
    Route::post('/support/login', [SupportAuthController::class, 'login'])->middleware('throttle:8,1');
    Route::middleware(['auth:sanctum', 'support.agent'])->prefix('support')->group(function () {
        Route::get('/me', [SupportAuthController::class, 'me']);
        Route::post('/logout', [SupportAuthController::class, 'logout']);
        Route::get('/dashboard', [SupportDashboardController::class, 'index']);
        Route::get('/agents', [SupportDashboardController::class, 'agents']);
        Route::get('/tickets', [SupportTicketController::class, 'index']);
        Route::post('/tickets', [SupportTicketController::class, 'store']);
        Route::post('/tickets/bulk-close', [SupportTicketController::class, 'bulkClose']);
        Route::post('/tickets/bulk-reply', [SupportTicketController::class, 'bulkReply']);
        Route::get('/tickets/{ticket}', [SupportTicketController::class, 'show']);
        Route::patch('/tickets/{ticket}', [SupportTicketController::class, 'update']);
        Route::post('/tickets/{ticket}/comments', [SupportTicketController::class, 'comment']);
        Route::post('/tickets/{ticket}/nudge', [SupportTicketController::class, 'nudge'])->middleware('throttle:10,1');

        // Event registration: sign people up as members by name + phone at a satsang or camp.
        Route::get('/events', [SupportEventRegistrationController::class, 'index']);
        Route::post('/events', [SupportEventRegistrationController::class, 'store']);
        Route::post('/events/check', [SupportEventRegistrationController::class, 'check'])->middleware('throttle:30,1');
        Route::post('/events/read-file', [SupportEventRegistrationController::class, 'readFile'])->middleware('throttle:10,1');
        Route::post('/events/{drive}/register', [SupportEventRegistrationController::class, 'register'])->middleware('throttle:30,1');
    });

    // ---- Admin auth ----
    Route::post('/admin/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'admin'])->prefix('admin')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::get('/dashboard/layout', [DashboardLayoutController::class, 'show']);
        Route::put('/dashboard/layout', [DashboardLayoutController::class, 'update']);
        Route::get('/permissions', [PermissionController::class, 'index']);

        // ---- Support team (who can sign in to the support desk) ----
        Route::middleware('permission:members.view')->get('/support-agents', [SupportAgentController::class, 'index']);
        Route::middleware('permission:members.edit')->group(function () {
            Route::post('/support-agents', [SupportAgentController::class, 'store']);
            Route::put('/support-agents/{agent}', [SupportAgentController::class, 'update']);
            Route::delete('/support-agents/{agent}', [SupportAgentController::class, 'destroy']);
        });

        // ---- Site content (public page copy, one JSON document per page) ----
        Route::middleware('permission:cms.view')->get('/site-content', [AdminSiteContentController::class, 'index']);
        Route::middleware('permission:cms.view')->get('/site-content/{page}', [AdminSiteContentController::class, 'show']);
        Route::middleware('permission:cms.edit')->put('/site-content/{page}', [AdminSiteContentController::class, 'update']);
        Route::middleware('permission:cms.edit')->delete('/site-content/{page}', [AdminSiteContentController::class, 'destroy']);

        // ---- CMS: Pages / Sections / Content ----
        Route::middleware('permission:cms.view')->group(function () {
            Route::get('/pages', [AdminPageController::class, 'index']);
            Route::get('/pages/{page:slug}', [AdminPageController::class, 'show']);
            Route::get('/pages/{page:slug}/sections', [SectionController::class, 'index']);
            Route::get('/sections/{section}/content', [SectionContentController::class, 'index']);
        });
        Route::middleware('permission:cms.create')->group(function () {
            Route::post('/pages', [AdminPageController::class, 'store']);
            Route::post('/pages/{page:slug}/sections', [SectionController::class, 'store']);
        });
        Route::middleware('permission:cms.edit')->group(function () {
            Route::put('/pages/{page:slug}', [AdminPageController::class, 'update']);
            Route::patch('/pages/{page:slug}/status', [AdminPageController::class, 'updateStatus']);
            Route::put('/pages/{page:slug}/sections/reorder', [SectionController::class, 'reorder']);
            Route::put('/pages/{page:slug}/sections/{section}', [SectionController::class, 'update']);
            Route::put('/sections/{section}/content', [SectionContentController::class, 'update']);
        });
        Route::middleware('permission:cms.delete')->group(function () {
            Route::delete('/pages/{page:slug}', [AdminPageController::class, 'destroy']);
            Route::delete('/pages/{page:slug}/sections/{section}', [SectionController::class, 'destroy']);
        });

        // ---- Media ----
        Route::middleware('permission:cms.view')->get('/media', [MediaController::class, 'index']);
        Route::middleware('permission:cms.create')->post('/media', [MediaController::class, 'store']);
        Route::middleware('permission:cms.edit')->put('/media/{media}', [MediaController::class, 'update']);
        Route::middleware('permission:cms.delete')->delete('/media/{media}', [MediaController::class, 'destroy']);

        // ---- Music ----
        // ---- Quote of the day (Home page card) ----
        Route::middleware('permission:cms.view')->get('/daily-quotes', [AdminDailyQuoteController::class, 'index']);
        Route::middleware('permission:cms.create')->post('/daily-quotes', [AdminDailyQuoteController::class, 'store']);
        Route::middleware('permission:cms.edit')->put('/daily-quotes/{dailyQuote}', [AdminDailyQuoteController::class, 'update']);
        Route::middleware('permission:cms.delete')->delete('/daily-quotes/{dailyQuote}', [AdminDailyQuoteController::class, 'destroy']);

        Route::middleware('permission:music.view')->get('/music', [AdminMusicController::class, 'index']);
        Route::middleware('permission:music.view')->get('/music/limits', [AdminMusicController::class, 'limits']);
        Route::middleware('permission:music.create')->post('/music', [AdminMusicController::class, 'store']);
        Route::middleware('permission:music.edit')->group(function () {
            Route::put('/music/reorder', [AdminMusicController::class, 'reorder']);
            Route::put('/music/{music}', [AdminMusicController::class, 'update']);
        });
        Route::middleware('permission:music.delete')->delete('/music/{music}', [AdminMusicController::class, 'destroy']);

        // ---- Sit presets (Sit & Scribe session templates) ----
        Route::middleware('permission:music.view')->get('/sit-presets', [AdminSitPresetController::class, 'index']);
        Route::middleware('permission:music.create')->post('/sit-presets', [AdminSitPresetController::class, 'store']);
        Route::middleware('permission:music.edit')->group(function () {
            Route::put('/sit-presets/reorder', [AdminSitPresetController::class, 'reorder']);
            Route::put('/sit-presets/{sitPreset}', [AdminSitPresetController::class, 'update']);
        });
        Route::middleware('permission:music.delete')->delete('/sit-presets/{sitPreset}', [AdminSitPresetController::class, 'destroy']);

        // ---- Testimonials ----
        Route::middleware('permission:testimonials.view')->get('/testimonials', [AdminTestimonialController::class, 'index']);
        Route::middleware('permission:testimonials.create')->get('/testimonials/youtube', [AdminTestimonialController::class, 'youtube']);
        Route::middleware('permission:testimonials.create')->post('/testimonials/drive-import', [AdminTestimonialController::class, 'driveImport']);
        Route::middleware('permission:testimonials.create')->post('/testimonials', [AdminTestimonialController::class, 'store']);
        Route::middleware('permission:testimonials.edit')->put('/testimonials/{testimonial}', [AdminTestimonialController::class, 'update']);
        Route::middleware('permission:testimonials.delete')->delete('/testimonials/{testimonial}', [AdminTestimonialController::class, 'destroy']);

        // ---- Contact channels ----
        Route::middleware('permission:contact_channels.view')->get('/contact-channels', [AdminContactChannelController::class, 'index']);
        Route::middleware('permission:contact_channels.create')->post('/contact-channels', [AdminContactChannelController::class, 'store']);
        Route::middleware('permission:contact_channels.edit')->group(function () {
            Route::put('/contact-channels/reorder', [AdminContactChannelController::class, 'reorder']);
            Route::put('/contact-channels/{contactChannel}', [AdminContactChannelController::class, 'update']);
        });
        Route::middleware('permission:contact_channels.delete')->delete('/contact-channels/{contactChannel}', [AdminContactChannelController::class, 'destroy']);

        // ---- Volunteer categories ----
        Route::middleware('permission:volunteers.view')->get('/volunteer-categories', [AdminVolunteerCategoryController::class, 'index']);
        Route::middleware('permission:volunteers.create')->post('/volunteer-categories', [AdminVolunteerCategoryController::class, 'store']);
        Route::middleware('permission:volunteers.edit')->group(function () {
            Route::put('/volunteer-categories/reorder', [AdminVolunteerCategoryController::class, 'reorder']);
            Route::put('/volunteer-categories/{volunteerCategory}', [AdminVolunteerCategoryController::class, 'update']);
        });
        Route::middleware('permission:volunteers.delete')->delete('/volunteer-categories/{volunteerCategory}', [AdminVolunteerCategoryController::class, 'destroy']);

        // ---- Volunteer applications ----
        Route::middleware('permission:volunteers.view')->group(function () {
            Route::get('/volunteer-applications', [AdminVolunteerApplicationController::class, 'index']);
            Route::get('/volunteer-applications/export', [AdminVolunteerApplicationController::class, 'export']);
            Route::get('/volunteer-applications/{volunteerApplication}', [AdminVolunteerApplicationController::class, 'show']);
        });
        // Events proposed by volunteers
        Route::middleware('permission:volunteers.view')->get('/volunteer-cities', [AdminVolunteerCityController::class, 'index']);
        Route::middleware('permission:volunteers.view')->get('/volunteer-events', [AdminVolunteerEventController::class, 'index']);
        Route::middleware('permission:volunteers.view')->get('/volunteer-events/{event}/registrations', [AdminVolunteerEventController::class, 'registrations']);
        Route::middleware('permission:volunteers.edit')->group(function () {
            Route::post('/volunteer-cities', [AdminVolunteerCityController::class, 'store']);
            Route::put('/volunteer-cities/{city}', [AdminVolunteerCityController::class, 'update']);
            Route::post('/volunteer-cities/{city}/decide', [AdminVolunteerCityController::class, 'decide']);
            Route::put('/volunteer-events/{event}', [AdminVolunteerEventController::class, 'update']);
            Route::post('/volunteer-events/{event}/decide', [AdminVolunteerEventController::class, 'decide']);
            Route::post('/volunteer-events/{event}/cancel', [AdminVolunteerEventController::class, 'cancel']);
        });

        Route::middleware('permission:volunteers.edit')->patch('/volunteer-applications/{volunteerApplication}/status', [AdminVolunteerApplicationController::class, 'update']);
        Route::middleware('permission:volunteers.delete')->delete('/volunteer-applications/{volunteerApplication}', [AdminVolunteerApplicationController::class, 'destroy']);

        // ---- Donation methods ----
        Route::middleware('permission:donations.view')->get('/donation-methods', [AdminDonationMethodController::class, 'index']);
        Route::middleware('permission:donations.create')->post('/donation-methods', [AdminDonationMethodController::class, 'store']);
        Route::middleware('permission:donations.edit')->put('/donation-methods/{donationMethod}', [AdminDonationMethodController::class, 'update']);
        Route::middleware('permission:donations.delete')->delete('/donation-methods/{donationMethod}', [AdminDonationMethodController::class, 'destroy']);

        // ---- Events ----
        Route::middleware('permission:cms.view')->get('/events', [AdminEventController::class, 'index']);
        Route::middleware('permission:cms.create')->post('/events', [AdminEventController::class, 'store']);
        Route::middleware('permission:cms.edit')->put('/events/{event}', [AdminEventController::class, 'update']);
        Route::middleware('permission:cms.delete')->delete('/events/{event}', [AdminEventController::class, 'destroy']);

        // ---- Languages ----
        Route::middleware('permission:languages.view')->get('/languages', [AdminLanguageController::class, 'index']);
        Route::middleware('permission:languages.create')->post('/languages', [AdminLanguageController::class, 'store']);
        Route::middleware('permission:languages.edit')->put('/languages/{language}', [AdminLanguageController::class, 'update']);
        Route::middleware('permission:languages.delete')->delete('/languages/{language}', [AdminLanguageController::class, 'destroy']);

        Route::middleware('permission:translations.view')->get('/ui-strings', [AdminUiStringController::class, 'index']);
        Route::middleware('permission:translations.edit')->put('/ui-strings', [AdminUiStringController::class, 'update']);

        // ---- Users & Roles ----
        Route::middleware('permission:users.view')->get('/users', [UserController::class, 'index']);
        Route::middleware('permission:users.create')->post('/users', [UserController::class, 'store']);
        Route::middleware('permission:users.edit')->put('/users/{user}', [UserController::class, 'update']);
        Route::middleware('permission:users.delete')->delete('/users/{user}', [UserController::class, 'destroy']);

        Route::middleware('permission:roles.view')->get('/roles', [RoleController::class, 'index']);
        Route::middleware('permission:roles.view')->get('/roles/{role}', [RoleController::class, 'show']);
        Route::middleware('permission:roles.create')->post('/roles', [RoleController::class, 'store']);
        Route::middleware('permission:roles.edit')->put('/roles/{role}', [RoleController::class, 'update']);
        Route::middleware('permission:roles.delete')->delete('/roles/{role}', [RoleController::class, 'destroy']);

        // ---- Kids Meditation Circle (children's data: members.view to see, members.edit to tick attendance) ----
        // Dhyana Mitra: what people ask, approve/hide answers, which talks are searched (cms.view / cms.edit).
        Route::middleware('permission:cms.view')->group(function () {
            Route::get('/mitra/stats', [MitraAdminController::class, 'stats']);
            Route::get('/mitra/answers', [MitraAdminController::class, 'answers']);
            Route::get('/mitra/videos', [MitraAdminController::class, 'videos']);
            Route::post('/mitra/test', [MitraAdminController::class, 'test'])->middleware('throttle:10,1,mitra-test');
            Route::get('/mitra/sharing', [MitraAdminController::class, 'sharing']);
            Route::get('/mitra/sharing/answers/{answer}', [MitraAdminController::class, 'sharingTree']);
        });
        // A member's Dhyana Mitra forwards, on their profile (members.view, like the rest of the profile).
        Route::get('/members/{member}/mitra-shares', [MitraAdminController::class, 'memberShares'])->middleware('permission:members.view');
        Route::middleware('permission:cms.edit')->group(function () {
            Route::patch('/mitra/answers/{answer}', [MitraAdminController::class, 'update']);
            Route::patch('/mitra/videos/{video}', [MitraAdminController::class, 'updateVideo']);
            Route::delete('/mitra/aliases/{alias}', [MitraAdminController::class, 'unlinkAlias']);
        });

        Route::middleware('permission:members.view')->group(function () {
            Route::get('/kids/analytics', [KidsAdminController::class, 'analytics']);
            Route::get('/kids/export', [KidsAdminController::class, 'export']);
            Route::get('/kids/roster', [KidsAdminController::class, 'roster']);
            Route::get('/kids/consents/{consent}', [KidsAdminController::class, 'consent']);
            Route::get('/kids/families/{registration}', [KidsAdminController::class, 'show']);
            Route::get('/kids', [KidsAdminController::class, 'index']);
        });
        Route::middleware('permission:members.edit')->put('/kids/whatsapp', [KidsAdminController::class, 'whatsapp']);
        Route::middleware('permission:members.edit')->post('/kids/attendance', [KidsAdminController::class, 'attendance']);

        // ---- Detox journeys (never feelings, private notes, photos, letters or the enema tick) ----
        Route::middleware('permission:detox.view')->group(function () {
            Route::get('/detox', [DetoxAdminController::class, 'index']);
            Route::get('/detox/journeys/{journey}', [DetoxAdminController::class, 'show']);
        });
        Route::middleware('permission:detox.edit')->group(function () {
            Route::put('/detox/whatsapp', [DetoxAdminController::class, 'whatsapp']);
            Route::post('/detox/groups', [DetoxAdminController::class, 'storeGroup']);
            Route::delete('/detox/groups/{group}', [DetoxAdminController::class, 'destroyGroup']);
            Route::post('/detox/journeys/{journey}/contacted', [DetoxAdminController::class, 'contacted']);
        });

        // ---- Members ----
        // ---- Membership drives (bulk sign-up by phone) ----
        Route::middleware('permission:members.view')->group(function () {
            Route::get('/membership-drives', [MembershipDriveController::class, 'index']);
            Route::get('/membership-drives/{drive}', [MembershipDriveController::class, 'show']);
            Route::get('/membership-drives/{drive}/export', [MembershipDriveController::class, 'export']);
        });
        Route::middleware('permission:members.edit')->group(function () {
            Route::post('/membership-drives', [MembershipDriveController::class, 'store']);
            Route::post('/membership-drives/read-file', [MembershipDriveController::class, 'readFile'])->middleware('throttle:10,1');
            Route::put('/membership-drives/{drive}', [MembershipDriveController::class, 'update']);
            Route::post('/membership-drives/{drive}/members', [MembershipDriveController::class, 'addMembers']);
        });
        Route::middleware('permission:members.delete')->delete('/membership-drives/{drive}', [MembershipDriveController::class, 'destroy']);

        // ---- Supabase (live site) data sync ----
        Route::middleware('permission:members.view')->get('/data-sync', [DataSyncController::class, 'show']);
        Route::middleware('permission:members.edit')->post('/data-sync', [DataSyncController::class, 'run']);

        Route::middleware('permission:members.view')->group(function () {
            Route::get('/members/export', [MemberController::class, 'export']);
            Route::get('/members', [MemberController::class, 'index']);
            Route::get('/members/{member}', [MemberController::class, 'show']);
            Route::get('/members/{member}/journey', [MemberJourneyController::class, 'index']);
        });
        Route::middleware('permission:members.edit')->group(function () {
            Route::post('/members', [MemberController::class, 'store']);
            Route::put('/members/{member}', [MemberController::class, 'update']);
            Route::post('/members/{member}/journey', [MemberJourneyController::class, 'store']);
        });
        Route::middleware('permission:members.assign')->post('/members/{member}/assign', [MemberController::class, 'assign']);
        Route::middleware('permission:members.delete')->delete('/members/{member}', [MemberController::class, 'destroy']);

        // ---- Queries ----
        Route::middleware('permission:members.view')->group(function () {
            Route::get('/queries', [ContactSubmissionController::class, 'index']);
            Route::get('/queries/{contactSubmission}', [ContactSubmissionController::class, 'show']);
        });
        Route::middleware('permission:members.edit')->group(function () {
            Route::patch('/queries/{contactSubmission}/status', [ContactSubmissionController::class, 'update']);
            Route::post('/queries/{contactSubmission}/convert-to-member', [ContactSubmissionController::class, 'convertToMember']);
        });
        Route::middleware('permission:members.assign')->patch('/queries/{contactSubmission}/assign', [ContactSubmissionController::class, 'assign']);
        // Legacy path some earlier tooling may still call:
        Route::middleware('permission:members.view')->get('/contact-submissions', [ContactSubmissionController::class, 'index']);
        Route::middleware('permission:members.edit')->patch('/contact-submissions/{contactSubmission}', [ContactSubmissionController::class, 'update']);

        // ---- Announcements ----
        Route::middleware('permission:announcements.view')->get('/announcements', [AnnouncementController::class, 'index']);
        Route::middleware('permission:announcements.create')->post('/announcements', [AnnouncementController::class, 'store']);
        Route::middleware('permission:announcements.edit')->group(function () {
            Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update']);
            Route::post('/announcements/{announcement}/send', [AnnouncementController::class, 'send']);
        });
        Route::middleware('permission:announcements.delete')->delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy']);

        // ---- Registration forms ----
        Route::middleware('permission:registration_forms.view')->group(function () {
            Route::get('/registration-forms', [AdminRegistrationFormController::class, 'index']);
            Route::get('/registration-forms/{registrationForm}', [AdminRegistrationFormController::class, 'show']);
            Route::get('/registration-forms/{registrationForm}/submissions', [RegistrationFormSubmissionController::class, 'index']);
            Route::get('/registration-forms/{registrationForm}/submissions/export', [RegistrationFormSubmissionController::class, 'export']);
            Route::get('/registration-forms/{registrationForm}/results', [RegistrationFormSubmissionController::class, 'results']);
        });
        Route::middleware('permission:registration_forms.create')->post('/registration-forms', [AdminRegistrationFormController::class, 'store']);
        Route::middleware('permission:registration_forms.edit')->group(function () {
            Route::put('/registration-forms/{registrationForm}', [AdminRegistrationFormController::class, 'update']);
            Route::patch('/registration-forms/{registrationForm}/submissions/{submission}/status', [RegistrationFormSubmissionController::class, 'update']);
        });
        Route::middleware('permission:registration_forms.delete')->group(function () {
            Route::delete('/registration-forms/{registrationForm}', [AdminRegistrationFormController::class, 'destroy']);
            Route::delete('/registration-forms/{registrationForm}/submissions/{submission}', [RegistrationFormSubmissionController::class, 'destroy']);
        });

        // ---- Broadcasts ----
        Route::middleware('permission:broadcast.view')->get('/broadcasts', [AdminBroadcastController::class, 'index']);
        Route::middleware('permission:broadcast.create')->post('/broadcasts', [AdminBroadcastController::class, 'store']);
        Route::middleware('permission:broadcast.edit')->group(function () {
            Route::put('/broadcasts/{broadcast}', [AdminBroadcastController::class, 'update']);
            Route::patch('/broadcasts/{broadcast}/status', [AdminBroadcastController::class, 'updateStatus']);
        });
        Route::middleware('permission:broadcast.delete')->delete('/broadcasts/{broadcast}', [AdminBroadcastController::class, 'destroy']);

        // ---- QR Codes ----
        Route::middleware('permission:qrcode.view')->get('/qr-codes', [QrCodeController::class, 'index']);
        Route::middleware('permission:qrcode.generate')->post('/qr-codes/generate', [QrCodeController::class, 'generate']);
        Route::middleware('permission:qrcode.view')->get('/qr-codes/{qrCode}/download', [QrCodeController::class, 'download']);
        Route::middleware('permission:qrcode.delete')->delete('/qr-codes/{qrCode}', [QrCodeController::class, 'destroy']);

        // ---- Reports ----
        Route::middleware('permission:reports.view')->group(function () {
            Route::get('/reports/overview', [ReportController::class, 'overview']);
            Route::get('/reports/members', [ReportController::class, 'members']);
            Route::get('/reports/practitioners', [ReportController::class, 'practitioners']);
            Route::get('/reports/queries', [ReportController::class, 'queries']);
            Route::get('/reports/activity-log', [ReportController::class, 'activityLog']);
            Route::get('/reports/export', [ReportController::class, 'export']);
        });

        // ---- Settings ----
        // Go live — open to every admin-panel user (no extra permission), by the team's choice; not to a Detox Viewer.
        Route::middleware(BlockDetoxViewer::class)->group(function () {
            Route::get('/go-live', [GoLiveController::class, 'show']);
            Route::post('/go-live/schedule', [GoLiveController::class, 'schedule']);
            Route::delete('/go-live/schedule', [GoLiveController::class, 'cancel']);
            Route::post('/go-live/now', [GoLiveController::class, 'now']);
            Route::post('/go-live/rollback', [GoLiveController::class, 'rollback']);
        });

        Route::middleware('permission:settings.view')->get('/settings', [AdminSettingController::class, 'index']);
        Route::middleware('permission:settings.edit')->group(function () {
            Route::put('/settings', [AdminSettingController::class, 'update']);
            Route::post('/settings/test-email', [AdminSettingController::class, 'testEmail']);
            Route::post('/settings/clear-cache', [AdminSettingController::class, 'clearCache']);
        });
    });

    // ---- Practitioner (own scope — ownership checked per-row in the controller, not by permission) ----
    Route::middleware(['auth:sanctum', 'admin'])->prefix('practitioner')->group(function () {
        Route::get('/dashboard-stats', [PractitionerController::class, 'dashboardStats']);
        Route::get('/members', [PractitionerController::class, 'members']);
        Route::get('/members/{member}', [PractitionerController::class, 'member']);
        Route::get('/members/{member}/journey', [PractitionerController::class, 'journey']);
        Route::post('/members/{member}/journey', [PractitionerController::class, 'addJourneyEntry']);
        Route::put('/members/{member}/summary', [PractitionerController::class, 'updateSummary']);
        Route::get('/announcements', [PractitionerController::class, 'announcements']);
        Route::patch('/announcements/{announcement}/read', [PractitionerController::class, 'markAnnouncementRead']);
    });
});

<?php

declare(strict_types=1);

use App\Modules\Hq\Http\Controllers\AbuseReportController;
use App\Modules\Hq\Http\Controllers\AddonController;
use App\Modules\Hq\Http\Controllers\CancelledDataController;
use App\Modules\Hq\Http\Controllers\CellsController;
use App\Modules\Hq\Http\Controllers\ChangelogController;
use App\Modules\Hq\Http\Controllers\CustomerController;
use App\Modules\Hq\Http\Controllers\FeedbackInboxController;
use App\Modules\Hq\Http\Controllers\HqAuthController;
use App\Modules\Hq\Http\Controllers\HqBuddyController;
use App\Modules\Hq\Http\Controllers\HqInsightsController;
use App\Modules\Hq\Http\Controllers\HqPasskeyController;
use App\Modules\Hq\Http\Controllers\IncidentController;
use App\Modules\Hq\Http\Controllers\LaunchController;
use App\Modules\Hq\Http\Controllers\LaunchReadinessController;
use App\Modules\Hq\Http\Controllers\LaunchScopeController;
use App\Modules\Hq\Http\Controllers\OverviewController;
use App\Modules\Hq\Http\Controllers\PackageController;
use App\Modules\Hq\Http\Controllers\PartnerPortalController;
use App\Modules\Hq\Http\Controllers\PartnersController;
use App\Modules\Hq\Http\Controllers\PaystackWebhookController;
use App\Modules\Hq\Http\Controllers\PilotController;
use App\Modules\Hq\Http\Controllers\PlatformController;
use App\Modules\Hq\Http\Controllers\PublicSiteController;
use App\Modules\Hq\Http\Controllers\QuarantineController;
use App\Modules\Hq\Http\Controllers\RegistryController;
use App\Modules\Hq\Http\Controllers\RewardsController;
use App\Modules\Hq\Http\Controllers\SecurityAlertController;
use App\Modules\Hq\Http\Controllers\SecurityCompromiseController;
use App\Modules\Hq\Http\Controllers\SecurityReportController;
use App\Modules\Hq\Http\Controllers\SignUpSettingsController;
use App\Modules\Hq\Http\Controllers\SiteEngineController;
use App\Modules\Hq\Http\Controllers\SitePageController;
use App\Modules\Hq\Http\Controllers\StripeWebhookController;
use App\Modules\Hq\Http\Controllers\WebsiteBotController;
use Illuminate\Support\Facades\Route;

// HQ console on the control plane (ADR-0021).
Route::prefix('hq')->name('hq.')->group(function (): void {
    Route::post('sign-in', [HqAuthController::class, 'store'])->middleware('throttle:hq-sign-in')->name('sign-in');
    Route::post('sign-in/passkey/options', [HqPasskeyController::class, 'signInOptions'])->middleware('throttle:hq-sign-in')->name('sign-in.passkey.options');
    Route::post('sign-in/passkey', [HqPasskeyController::class, 'signIn'])->middleware('throttle:hq-sign-in')->name('sign-in.passkey');
    Route::post('webhooks/paystack', PaystackWebhookController::class)->middleware('throttle:120,1')->name('webhooks.paystack');
    Route::post('webhooks/stripe', StripeWebhookController::class)->middleware('throttle:120,1')->name('webhooks.stripe');

    Route::middleware('hq')->group(function (): void {
        Route::get('me', [HqAuthController::class, 'me'])->name('me');
        Route::post('sign-out', [HqAuthController::class, 'destroy'])->name('sign-out');
        Route::post('two-factor', [HqAuthController::class, 'beginTwoFactor'])->name('two-factor.begin');
        Route::post('two-factor/confirm', [HqAuthController::class, 'confirmTwoFactor'])->name('two-factor.confirm');
        Route::get('passkeys', [HqPasskeyController::class, 'index'])->name('passkeys.index');
        Route::post('passkeys/options', [HqPasskeyController::class, 'options'])->middleware('throttle:10,1')->name('passkeys.options');
        Route::post('passkeys', [HqPasskeyController::class, 'store'])->middleware('throttle:10,1')->name('passkeys.store');
        Route::delete('passkeys/{passkey}', [HqPasskeyController::class, 'destroy'])->whereUuid('passkey')->name('passkeys.destroy');

        Route::get('overview', OverviewController::class)->name('overview');
        // HQ → Website (Sprint 55C, ADR-0155).
        Route::get('site-pages', [SitePageController::class, 'index'])->name('site-pages.index');
        Route::post('site-pages', [SitePageController::class, 'store'])->name('site-pages.store');
        Route::post('site-pages/industries', [SitePageController::class, 'industries'])->middleware('throttle:5,1')->name('site-pages.industries');
        Route::post('site-pages/preview', [SitePageController::class, 'preview'])->middleware('throttle:120,1')->name('site-pages.preview');
        Route::get('site-pages/{page}', [SitePageController::class, 'show'])->whereUuid('page')->name('site-pages.show');
        Route::put('site-pages/{page}', [SitePageController::class, 'update'])->whereUuid('page')->name('site-pages.update');
        Route::post('site-pages/{page}/publish', [SitePageController::class, 'publish'])->whereUuid('page')->name('site-pages.publish');
        Route::post('site-pages/{page}/unpublish', [SitePageController::class, 'unpublish'])->whereUuid('page')->name('site-pages.unpublish');
        Route::post('site-pages/{page}/reject', [SitePageController::class, 'reject'])->whereUuid('page')->name('site-pages.reject');
        Route::delete('site-pages/{page}', [SitePageController::class, 'destroy'])->whereUuid('page')->name('site-pages.destroy');
        // The AI content engine (Sprint 55D, ADR-0156).
        Route::get('site-engine', [SiteEngineController::class, 'show'])->name('site-engine.show');
        Route::put('site-engine', [SiteEngineController::class, 'update'])->name('site-engine.update');
        Route::post('site-engine/topics', [SiteEngineController::class, 'addTopic'])->name('site-engine.topics.store');
        Route::delete('site-engine/topics/{topic}', [SiteEngineController::class, 'removeTopic'])->whereUuid('topic')->name('site-engine.topics.destroy');
        Route::post('site-engine/draft-now', [SiteEngineController::class, 'draftNow'])->middleware('throttle:10,60')->name('site-engine.draft-now');
        Route::get('insights/{page}', HqInsightsController::class)->where('page', '[a-z-]{2,30}')->middleware('throttle:120,1')->name('insights');
        Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('customers/{group}', [CustomerController::class, 'show'])->whereUuid('group')->name('customers.show');
        Route::post('customers/{group}/pause', [CustomerController::class, 'pause'])->whereUuid('group')->name('customers.pause');
        Route::post('customers/{group}/resume', [CustomerController::class, 'resume'])->whereUuid('group')->name('customers.resume');
        Route::put('customers/{group}/subscription', [CustomerController::class, 'subscription'])->whereUuid('group')->name('customers.subscription');
        Route::post('buddy', [HqBuddyController::class, 'ask'])->middleware('throttle:20,1')->name('buddy.ask');
        Route::get('cells', [CellsController::class, 'index'])->name('cells.index');
        Route::post('cells', [CellsController::class, 'store'])->middleware('throttle:10,1')->name('cells.store');
        Route::get('customers/{group}/moves', [CellsController::class, 'moves'])->whereUuid('group')->name('customers.moves');
        Route::post('customers/{group}/move', [CellsController::class, 'move'])->whereUuid('group')->middleware('throttle:10,1')->name('customers.move');
        Route::get('launch', [LaunchController::class, 'show'])->name('launch.show');
        Route::post('launch/open', [LaunchController::class, 'open'])->middleware('throttle:5,1')->name('launch.open');
        Route::put('launch/sign-ups', [LaunchController::class, 'signUps'])->middleware('throttle:10,1')->name('launch.sign-ups');
        Route::put('launch/rota/{date}', [LaunchController::class, 'rota'])->where('date', '\d{4}-\d{2}-\d{2}')->middleware('throttle:60,1')->name('launch.rota');
        Route::get('launch-readiness', [LaunchReadinessController::class, 'index'])->name('launch-readiness.index');
        Route::put('launch-readiness/{key}', [LaunchReadinessController::class, 'confirm'])->where('key', '[a-z_]{3,40}')->middleware('throttle:30,1')->name('launch-readiness.confirm');
        Route::post('launch-readiness/load-test', [LaunchReadinessController::class, 'loadTest'])->middleware('throttle:5,1')->name('launch-readiness.load-test');
        Route::get('launch-scope', [LaunchScopeController::class, 'index'])->name('launch-scope.index');
        Route::put('launch-scope/items', [LaunchScopeController::class, 'decideMany'])->middleware('throttle:30,1')->name('launch-scope.decide-many');
        Route::put('launch-scope/items/{key}', [LaunchScopeController::class, 'decide'])->where('key', '(module|pack):[a-z0-9_-]{2,60}')->middleware('throttle:60,1')->name('launch-scope.decide');
        Route::put('launch-scope/items/{key}/fit', [LaunchScopeController::class, 'fit'])->where('key', 'pack:[a-z0-9_-]{2,60}')->middleware('throttle:60,1')->name('launch-scope.fit');
        Route::post('launch-scope/confirm', [LaunchScopeController::class, 'confirm'])->middleware('throttle:10,1')->name('launch-scope.confirm');
        Route::get('pilot', [PilotController::class, 'index'])->name('pilot.index');
        Route::post('pilot', [PilotController::class, 'store'])->middleware('throttle:30,1')->name('pilot.store');
        Route::delete('pilot/{group}', [PilotController::class, 'destroy'])->whereUuid('group')->name('pilot.destroy');
        Route::get('customers/{group}/check-ins', [PilotController::class, 'checkins'])->whereUuid('group')->name('customers.check-ins');
        Route::post('customers/{group}/check-ins', [PilotController::class, 'record'])->whereUuid('group')->middleware('throttle:30,1')->name('customers.check-ins.store');
        Route::patch('check-ins/{checkin}/actions/{index}', [PilotController::class, 'tick'])->whereUuid('checkin')->whereNumber('index')->middleware('throttle:60,1')->name('check-ins.actions.update');
        Route::get('cells/{cell}/safeguards', [CellsController::class, 'safeguards'])->whereUuid('cell')->name('cells.safeguards');
        Route::put('cells/{cell}/safeguards/{key}', [CellsController::class, 'confirmSafeguard'])->whereUuid('cell')->where('key', '[a-z_]{3,40}')->middleware('throttle:30,1')->name('cells.safeguards.confirm');
        Route::delete('cells/{cell}/safeguards/{key}', [CellsController::class, 'withdrawSafeguard'])->whereUuid('cell')->where('key', '[a-z_]{3,40}')->middleware('throttle:30,1')->name('cells.safeguards.withdraw');
        Route::put('customers/{group}/stage', [CellsController::class, 'stage'])->whereUuid('group')->middleware('throttle:10,1')->name('customers.stage');
        Route::post('cells/{cell}/retry', [CellsController::class, 'retry'])->whereUuid('cell')->middleware('throttle:10,1')->name('cells.retry');
        Route::get('security-reports', [SecurityReportController::class, 'index'])->name('security-reports.index');
        Route::patch('security-reports/{report}', [SecurityReportController::class, 'update'])->whereUuid('report')->middleware('throttle:60,1')->name('security-reports.update');
        Route::get('partners', [PartnersController::class, 'index'])->name('partners.index');
        Route::post('partners', [PartnersController::class, 'store'])->middleware('throttle:30,1')->name('partners.store');
        Route::get('partners/{partner}', [PartnersController::class, 'show'])->whereUuid('partner')->name('partners.show');
        Route::patch('partners/{partner}', [PartnersController::class, 'update'])->whereUuid('partner')->name('partners.update');
        Route::post('partners/{partner}/payouts', [PartnersController::class, 'payout'])->whereUuid('partner')->middleware('throttle:30,1')->name('partners.payouts');
        Route::get('customers/{group}/rewards', [RewardsController::class, 'show'])->whereUuid('group')->name('customers.rewards');
        Route::post('customers/{group}/rewards', [RewardsController::class, 'goodwill'])->whereUuid('group')->middleware('throttle:30,1')->name('customers.rewards.goodwill');
        Route::put('customers/{group}/features/{feature}', [CustomerController::class, 'feature'])->whereUuid('group')->name('customers.feature');

        Route::get('packages', [PackageController::class, 'index'])->name('packages.index');
        Route::post('packages', [PackageController::class, 'store'])->name('packages.store');
        Route::put('packages/{package}', [PackageController::class, 'update'])->whereUuid('package')->name('packages.update');
        Route::post('packages/{package}/publish', [PackageController::class, 'publish'])->whereUuid('package')->name('packages.publish');
        Route::post('packages/{package}/new-version', [PackageController::class, 'newVersion'])->whereUuid('package')->name('packages.new-version');
        Route::post('packages/{package}/retire', [PackageController::class, 'retire'])->whereUuid('package')->name('packages.retire');
        Route::get('addons', [AddonController::class, 'index'])->name('addons.index');
        Route::post('addons', [AddonController::class, 'store'])->middleware('throttle:30,1')->name('addons.store');
        Route::put('addons/{addon}', [AddonController::class, 'update'])->whereUuid('addon')->middleware('throttle:30,1')->name('addons.update');
        Route::post('addons/{addon}/status', [AddonController::class, 'status'])->whereUuid('addon')->middleware('throttle:30,1')->name('addons.status');

        Route::get('modules', [RegistryController::class, 'modules'])->name('modules.index');
        Route::get('templates', [RegistryController::class, 'templates'])->name('templates.index');
        Route::get('templates/starters', [RegistryController::class, 'starters'])->name('templates.starters');
        Route::put('templates', [RegistryController::class, 'saveTemplate'])->name('templates.save');
        Route::get('audit-events', [RegistryController::class, 'audit'])->name('audit-events.index');
        Route::get('feedback', [FeedbackInboxController::class, 'index'])->name('feedback.index');

        Route::get('platform', [PlatformController::class, 'index'])->name('platform.index');
        Route::get('sign-ups', [SignUpSettingsController::class, 'show'])->name('sign-ups.show');
        Route::get('cancelled-data', [CancelledDataController::class, 'show'])->name('cancelled-data.show');
        Route::put('cancelled-data', [CancelledDataController::class, 'update'])->middleware('throttle:10,1')->name('cancelled-data.update');
        Route::put('sign-ups', [SignUpSettingsController::class, 'update'])->middleware('throttle:20,1')->name('sign-ups.update');
        Route::put('platform/{group}', [PlatformController::class, 'update'])->whereIn('group', ['microsoft', 'google', 'meta', 'ai', 'transcribe', 'paystack', 'billing', 'whatsapp_prices', 'our_whatsapp', 'expo', 'privacy', 'turnstile', 'email', 'rewards', 'provisioning'])->middleware('throttle:20,1')->name('platform.update');
        Route::post('platform/{group}/test', [PlatformController::class, 'test'])->whereIn('group', ['microsoft', 'google', 'meta', 'ai', 'transcribe', 'paystack', 'billing', 'whatsapp_prices', 'our_whatsapp', 'expo', 'privacy', 'turnstile', 'email', 'rewards', 'provisioning'])->middleware('throttle:20,1')->name('platform.test');
        Route::put('feedback/{item}', [FeedbackInboxController::class, 'answer'])->whereUuid('item')->name('feedback.answer');
        Route::put('feedback/{item}/merge', [FeedbackInboxController::class, 'merge'])->whereUuid('item')->name('feedback.merge');
        Route::get('changelog', [ChangelogController::class, 'index'])->name('changelog.index');
        Route::get('website/bot', [WebsiteBotController::class, 'index'])->name('website.index');
        Route::get('status', [IncidentController::class, 'index'])->name('status.index');
        Route::get('security-compromises', [SecurityCompromiseController::class, 'index'])->name('security-compromises.index');
        Route::post('security-compromises', [SecurityCompromiseController::class, 'store'])->name('security-compromises.store');
        Route::post('security-compromises/{compromise}/tell-customers', [SecurityCompromiseController::class, 'tellCustomers'])->whereUuid('compromise')->name('security-compromises.tell');
        Route::post('security-compromises/{compromise}/regulator', [SecurityCompromiseController::class, 'regulator'])->whereUuid('compromise')->name('security-compromises.regulator');
        Route::post('security-compromises/{compromise}/contain', [SecurityCompromiseController::class, 'contain'])->whereUuid('compromise')->name('security-compromises.contain');
        Route::post('security-compromises/{compromise}/close', [SecurityCompromiseController::class, 'close'])->whereUuid('compromise')->name('security-compromises.close');
        Route::get('security-alerts', [SecurityAlertController::class, 'index'])->name('security-alerts.index');
        Route::post('security-alerts/{alert}/acknowledge', [SecurityAlertController::class, 'acknowledge'])->whereUuid('alert')->middleware('throttle:60,1')->name('security-alerts.acknowledge');
        Route::get('abuse-reports', [AbuseReportController::class, 'index'])->name('abuse-reports.index');
        Route::patch('abuse-reports/{report}', [AbuseReportController::class, 'update'])->whereUuid('report')->middleware('throttle:60,1')->name('abuse-reports.update');
        Route::get('quarantines', [QuarantineController::class, 'index'])->name('quarantines.index');
        Route::post('quarantines', [QuarantineController::class, 'store'])->name('quarantines.store');
        Route::post('quarantines/{quarantine}/approve', [QuarantineController::class, 'approve'])->whereUuid('quarantine')->name('quarantines.approve');
        Route::post('quarantines/{quarantine}/cancel', [QuarantineController::class, 'cancel'])->whereUuid('quarantine')->name('quarantines.cancel');
        Route::post('quarantines/{quarantine}/release', [QuarantineController::class, 'release'])->whereUuid('quarantine')->name('quarantines.release');
        Route::post('status/incidents', [IncidentController::class, 'store'])->name('status.incidents.store');
        Route::put('status/incidents/{incident}', [IncidentController::class, 'update'])->whereUuid('incident')->name('status.incidents.update');
        Route::post('website/answers', [WebsiteBotController::class, 'store'])->name('website.answers.store');
        Route::put('website/answers/{answer}', [WebsiteBotController::class, 'update'])->whereUuid('answer')->name('website.answers.update');
        Route::delete('website/answers/{answer}', [WebsiteBotController::class, 'destroy'])->whereUuid('answer')->name('website.answers.destroy');
        Route::put('website/questions/{question}/ignore', [WebsiteBotController::class, 'ignore'])->whereUuid('question')->name('website.questions.ignore');
        Route::get('website/demos', [WebsiteBotController::class, 'demos'])->name('website.demos');
        Route::put('website/demos/{demo}', [WebsiteBotController::class, 'demo'])->whereUuid('demo')->name('website.demos.update');
        Route::post('changelog', [ChangelogController::class, 'store'])->middleware('throttle:20,1')->name('changelog.store');
        Route::delete('changelog/{entry}', [ChangelogController::class, 'destroy'])->whereUuid('entry')->name('changelog.destroy');
    });
});

// The partner portal, partners.<platform domain> (Sprint 46A, ADR-0131).
Route::prefix('partners')->name('partners.')->group(function (): void {
    Route::post('sign-in/link', [PartnerPortalController::class, 'link'])->middleware('throttle:10,1')->name('sign-in.link');
    Route::post('sign-in', [PartnerPortalController::class, 'signIn'])->middleware('throttle:20,1')->name('sign-in');
    Route::middleware('partner')->group(function (): void {
        Route::get('me', [PartnerPortalController::class, 'overview'])->name('me');
        Route::post('invitations', [PartnerPortalController::class, 'invite'])->middleware('throttle:30,1')->name('invitations');
        Route::post('sign-out', [PartnerPortalController::class, 'signOut'])->name('sign-out');
    });
});

// The security bug bounty, public on the app address (Sprint 46B, ADR-0132).
Route::prefix('security')->name('security.')->group(function (): void {
    Route::post('reports', [SecurityReportController::class, 'store'])->middleware(['throttle:10,1', 'human-check'])->name('reports.store');
    Route::post('abuse-reports', [AbuseReportController::class, 'store'])->middleware(['throttle:10,1', 'human-check'])->name('abuse-reports.store');
    Route::get('thanks', [SecurityReportController::class, 'thanks'])->middleware('throttle:60,1')->name('thanks');
});

// The public website pages, server-rendered (Sprint 55C, ADR-0155). Reached through the edge.
Route::prefix('site')->name('site.')->middleware('throttle:300,1')->group(function (): void {
    Route::get('html/blog', [PublicSiteController::class, 'blog'])->name('blog');
    Route::get('html/{section}/{slug}', [PublicSiteController::class, 'page'])->where(['section' => 'solutions|blog', 'slug' => '[a-z0-9-]{1,80}'])->name('page');
    Route::get('sitemap.xml', [PublicSiteController::class, 'sitemap'])->name('sitemap');
    Route::get('robots.txt', [PublicSiteController::class, 'robots'])->name('robots');
    Route::get('llms.txt', [PublicSiteController::class, 'llms'])->name('llms');
});

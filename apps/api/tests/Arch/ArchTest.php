<?php

declare(strict_types=1);

arch('application code uses strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('no debugging leftovers')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'die', 'exit'])
    ->not->toBeUsed();

foreach (glob(__DIR__.'/../../app/Modules/*/Http/Controllers', GLOB_ONLYDIR) ?: [] as $dir) {
    $module = basename(dirname($dir, 2));

    arch("{$module} controllers are thin: no direct database access")
        ->expect("App\\Modules\\{$module}\\Http\\Controllers")
        ->not->toUse(['Illuminate\Support\Facades\DB', 'Illuminate\Database\Eloquent\Builder']);
}

arch('shared support code does not depend on modules')
    ->expect('App\Support')
    ->not->toUse('App\Modules');

arch('php preset')->preset()->php();
// Payfast's API signs requests with MD5 (their protocol, not our hashing).
arch('security preset')->preset()->security()->ignoring(['App\Support\Tenancy\Rls', 'App\Modules\Integrations\Catalogue\PayFast']);

// Module boundaries: a module's models and services are private to it. Other
// modules go through its Contracts (published interfaces) and events.
foreach (['Approvals', 'Audit', 'Billing', 'Calendar', 'Chat', 'Clients', 'Documents', 'Home', 'Hq', 'Identity', 'Inbox', 'Integrations', 'Organisation', 'Purchasing', 'Routing', 'Sales', 'Setup', 'Targets', 'Feedback', 'Work', 'Workflows'] as $module) {
    arch("{$module} models are used only inside the {$module} module")
        ->expect("App\\Modules\\{$module}\\Models")
        ->toOnlyBeUsedIn("App\\Modules\\{$module}")
        ->ignoring('Tests');

    arch("{$module} services are used only inside the {$module} module")
        ->expect("App\\Modules\\{$module}\\Services")
        ->toOnlyBeUsedIn("App\\Modules\\{$module}")
        ->ignoring('Tests');
}

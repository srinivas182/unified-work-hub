<?php

declare(strict_types=1);

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Services\SignUpSettings;

it('puts Starter, Growth and Business on sale with a 30-day Business trial, once (57F)', function (): void {
    HqStaff::create(['name' => 'Owner', 'email' => 'owner@uwh.example', 'password' => 'a-very-long-hq-password', 'role' => HqStaff::ROLE_OWNER]);

    $this->artisan('uwh:hq:sample-packages')->expectsOutputToContain('Business: on sale')->assertSuccessful();
    $this->artisan('uwh:hq:sample-packages')->expectsOutputToContain('already there')->assertSuccessful();

    $on = Package::query()->where('status', 'published')->orderBy('price_per_seat_minor')->get();
    expect($on->pluck('key')->all())->toBe(['starter', 'growth', 'business'])
        ->and($on->every(fn (Package $p): bool => $p->trial_days === 30 && $p->currency === 'ZAR'))->toBeTrue()
        ->and($on[2]->modules)->toContain('payroll')->toContain('work')
        ->and($on[0]->modules)->not->toContain('payroll');
    $trial = app(SignUpSettings::class)->show();
    expect($trial)->toMatchArray(['trial' => true, 'trial_package' => 'business', 'after_trial_package' => 'starter']);
});

it('refuses production and needs an HQ owner', function (): void {
    $this->artisan('uwh:hq:sample-packages')->expectsOutputToContain('no HQ owner')->assertFailed();
    app()->detectEnvironment(fn () => 'production');
    $this->artisan('uwh:hq:sample-packages')->expectsOutputToContain('never created on production')->assertFailed();
    expect(Package::query()->count())->toBe(0);
});

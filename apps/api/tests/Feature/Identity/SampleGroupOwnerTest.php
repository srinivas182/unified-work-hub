<?php

declare(strict_types=1);

use App\Modules\Identity\Console\CreateSampleGroupOwner;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Workspace;

afterEach(fn () => putenv('UWH_SAMPLE_PASSWORD'));

it('adds Muzi Sample as group owner once, and only resets the password the second time', function (): void {
    $ws = Workspace::create();
    $slug = explode('.', (string) $ws->group->primaryHost)[0];

    putenv('UWH_SAMPLE_PASSWORD=Sample-pass-2026');
    $this->artisan('uwh:acceptance-workspace:group-owner', ['--slug' => $slug])
        ->expectsOutputToContain('Added the sample group owner')->assertSuccessful();
    putenv('UWH_SAMPLE_PASSWORD=Another-pass-2027');
    $this->artisan('uwh:acceptance-workspace:group-owner', ['--slug' => $slug])
        ->expectsOutputToContain('password reset')->assertSuccessful();

    $user = User::query()->where('email', CreateSampleGroupOwner::EMAIL)->firstOrFail();
    expect(Hash::check('Another-pass-2027', (string) $user->password))->toBeTrue();
    $roles = app(TenantContextManager::class)->run(new TenantContext($ws->group->id), fn () => Membership::query()->where('user_id', $user->id)->pluck('role')->all());
    expect($roles)->toBe([Membership::ROLE_GROUP_OWNER]);
});

it('refuses an unknown workspace, a short password and production', function (): void {
    putenv('UWH_SAMPLE_PASSWORD=Sample-pass-2026');
    $this->artisan('uwh:acceptance-workspace:group-owner', ['--slug' => 'nobody-here'])
        ->expectsOutputToContain('No workspace answers')->assertFailed();

    putenv('UWH_SAMPLE_PASSWORD=short');
    $this->artisan('uwh:acceptance-workspace:group-owner')->assertFailed();

    putenv('UWH_SAMPLE_PASSWORD=Sample-pass-2026');
    app()->detectEnvironment(fn () => 'production');
    $this->artisan('uwh:acceptance-workspace:group-owner')->expectsOutputToContain('never created on production')->assertFailed();
    expect(User::query()->where('email', CreateSampleGroupOwner::EMAIL)->exists())->toBeFalse();
});

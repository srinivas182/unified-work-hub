<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Hash;

afterEach(fn () => putenv('UWH_SAMPLE_PASSWORD'));

it('sets one password for the sample accounts only, never a real person’s', function (): void {
    $sample = UserFactory::new()->create(['email' => 'lerato.nkosi-075533@example.invalid']);
    $real = UserFactory::new()->create(['email' => 'admin@unifiedworkhub.co.za']);
    $realHash = $real->password;

    putenv('UWH_SAMPLE_PASSWORD=Sample-pass-2026');
    $this->artisan('uwh:acceptance-workspace:password')->expectsOutputToContain('1 sample accounts now use the new password.')->assertSuccessful();

    expect(Hash::check('Sample-pass-2026', (string) User::query()->find($sample->id)?->password))->toBeTrue()
        ->and(User::query()->find($real->id)?->password)->toBe($realHash);
});

it('refuses a short password and production', function (): void {
    putenv('UWH_SAMPLE_PASSWORD=short');
    $this->artisan('uwh:acceptance-workspace:password')->assertFailed();

    putenv('UWH_SAMPLE_PASSWORD=Sample-pass-2026');
    app()->detectEnvironment(fn () => 'production');
    $this->artisan('uwh:acceptance-workspace:password')->expectsOutputToContain('never set on production')->assertFailed();
});

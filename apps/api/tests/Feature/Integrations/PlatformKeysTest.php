<?php

declare(strict_types=1);

use App\Support\Platform\PlatformConfig;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

it('takes platform keys from the control plane and uses them without a restart', function (): void {
    fromControlPlane('PUT', '/internal/v1/platform/settings', ['settings' => [
        'microsoft.client_id' => 'from-hq-client', 'ai.anthropic_key' => 'sk-ant-from-hq', 'not.a.key' => 'ignored',
    ]])->assertNoContent();

    expect(config('uwh.inbox.microsoft.client_id'))->toBe('from-hq-client')
        ->and(config('uwh.ai.anthropic_key'))->toBe('sk-ant-from-hq')
        ->and(app(PlatformConfig::class)->stored())->not->toHaveKey('not.a.key');

    // A fresh request lays them over config again.
    config(['uwh.inbox.microsoft.client_id' => 'server-file']);
    app(PlatformConfig::class)->apply();
    expect(config('uwh.inbox.microsoft.client_id'))->toBe('from-hq-client');

    fromControlPlane('PUT', '/internal/v1/platform/settings', ['settings' => []], 'wrong-key')->assertUnauthorized();
});

it('fetches platform keys on a schedule and keeps the last ones when the control plane is away', function (): void {
    Http::fake(['control.uwh.test/internal/v1/platform/*' => Http::sequence()
        ->push(['data' => ['google.client_id' => 'abc.apps.googleusercontent.com']])
        ->push(null, 503)]);

    Artisan::call('integrations:platform-keys');
    expect(config('uwh.inbox.google.client_id'))->toBe('abc.apps.googleusercontent.com');
    Artisan::call('integrations:platform-keys');
    expect(app(PlatformConfig::class)->stored())->toBe(['google.client_id' => 'abc.apps.googleusercontent.com']);
});

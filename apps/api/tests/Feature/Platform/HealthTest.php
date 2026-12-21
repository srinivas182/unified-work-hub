<?php

declare(strict_types=1);

use Illuminate\Contracts\Cache\Repository;

it('reports healthy dependencies', function (): void {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertExactJson([
            'status' => 'ok',
            'version' => config('app.version'),
            'checks' => ['database' => 'ok', 'cache' => 'ok'],
        ]);
});

it('returns 503 and names the failed check when a dependency is down', function (): void {
    $broken = Mockery::mock(Repository::class);
    $broken->shouldReceive('put')->andThrow(new RuntimeException('cache down'));
    $this->app->instance(Repository::class, $broken);

    $this->getJson('/api/v1/health')
        ->assertStatus(503)
        ->assertJsonPath('status', 'degraded')
        ->assertJsonPath('checks.cache', 'failed')
        ->assertJsonPath('checks.database', 'ok')
        ->assertDontSee('cache down');
});

it('sends security headers', function (): void {
    $this->getJson('/api/v1/health')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
        ->assertHeaderMissing('X-Powered-By');
});

it('has no web routes', function (): void {
    $this->get('/')->assertNotFound();
    $this->get('/up')->assertNotFound();
});

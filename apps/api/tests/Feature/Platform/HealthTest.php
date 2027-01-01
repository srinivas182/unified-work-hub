<?php

declare(strict_types=1);

use App\Modules\Platform\Services\HealthCheck;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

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

it('reports background work: a stale scheduler is flagged without failing the main check', function (): void {
    $this->getJson('/api/v1/health/background')->assertStatus(503)->assertJsonPath('checks.scheduler', 'failed');
    $this->getJson('/api/v1/health')->assertOk();

    Cache::put(HealthCheck::HEARTBEAT_KEY, time(), 600);
    $this->getJson('/api/v1/health/background')->assertOk()->assertJsonPath('checks.queue', 'ok')->assertJsonPath('queue_size', 0);

    Cache::put(HealthCheck::HEARTBEAT_KEY, (string) time(), 600); // Redis hands numbers back as text
    $this->getJson('/api/v1/health/background')->assertOk()->assertJsonPath('checks.scheduler', 'ok');
});

it('schedules the heartbeat and the audit clean-up', function (): void {
    $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->description ?? $e->command);
    expect($events->implode(' '))->toContain('scheduler-heartbeat')->toContain('audit:prune');
});

it('can build the S3 brand disk for production', function (): void {
    config(['filesystems.disks.brand_s3.bucket' => 'uwh-brand', 'filesystems.disks.brand_s3.key' => 'k', 'filesystems.disks.brand_s3.secret' => 's',
        'filesystems.disks.brand_s3.endpoint' => 'https://fra1.digitaloceanspaces.com', 'filesystems.disks.brand_s3.url' => 'https://brand.example']);
    expect(Storage::disk('brand_s3')->url('g/c/logo.png'))->toBe('https://brand.example/brand/g/c/logo.png');
});

<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Organisation\Contracts\WorkspaceStage;
use App\Modules\Setup\Jobs\ReportWentLive;
use App\Modules\Setup\Models\Baseline;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Workspace;

/*
 * Sprint 49A (ADR-0141): go live with Gatsheni Holdings, Ekasi iT Solutions and Julocode.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
});

it('shows what each company still needs, and turns each check green as it’s done', function (): void {
    app(WorkspaceStage::class)->set($this->ws->group->id, 'setup');
    actAs($this->ws, $this->ws->owner);
    $list = api('GET', 'setup/go-live')->assertOk()->json('data');
    $ekasi = collect($list['companies'])->firstWhere('name', 'Ekasi iT Solutions');
    expect($list)->toMatchArray(['stage' => 'setup', 'safeguards' => false, 'total' => 15])
        ->and(collect($ekasi['checks'])->pluck('done', 'key')->all())->toBe(['setup' => false, 'people' => true, 'work' => false, 'messages' => false, 'baseline' => false])
        ->and($ekasi['checks'][0]['link'])->toBe('/settings/copy-setup');

    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Router swap'])->assertCreated();
    api('PUT', "setup/baseline/{$this->ekasi}", ['values' => ['late_percent' => 30]])->assertOk();
    $ekasi = collect(api('GET', 'setup/go-live')->json('data.companies'))->firstWhere('name', 'Ekasi iT Solutions');
    expect(collect($ekasi['checks'])->pluck('done', 'key')->all())->toMatchArray(['work' => true, 'baseline' => true])->and($ekasi['done'])->toBe(3);
});

it('goes live only once the safeguards are confirmed, measures every company and tells HQ', function (): void {
    Queue::fake();
    app(WorkspaceStage::class)->set($this->ws->group->id, 'setup');
    actAs($this->ws, $this->ws->owner);
    api('POST', 'setup/go-live')->assertStatus(409)->assertJsonPath('detail', fn (string $d): bool => str_contains($d, 'hosting safeguards'));
    Queue::assertNothingPushed();

    app(WorkspaceStage::class)->set($this->ws->group->id, 'ready');
    $done = api('POST', 'setup/go-live')->assertOk()->json('data');
    expect($done)->toMatchArray(['stage' => 'live', 'measured' => 3])
        ->and(api('GET', 'me')->json('data.workspace.stage'))->toBe('live');
    $this->ws->within(function (): void {
        expect(Baseline::query()->where('kind', 'measured')->count())->toBe(3)
            ->and(AuditEvent::query()->where('action', 'setup.workspace.went_live')->exists())->toBeTrue();
    });
    Queue::assertPushed(ReportWentLive::class, fn (ReportWentLive $job): bool => $job->groupId === $this->ws->group->id);

    // Again: nothing more happens.
    expect(api('POST', 'setup/go-live')->assertOk()->json('data.measured'))->toBe(0);

    // Staff and company owners can't take the whole workspace live.
    actAs($this->ws, $this->sipho);
    api('GET', 'setup/go-live')->assertForbidden();
    api('POST', 'setup/go-live')->assertForbidden();
});

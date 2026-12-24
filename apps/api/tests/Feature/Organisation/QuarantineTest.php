<?php

declare(strict_types=1);

use App\Modules\Approvals\Jobs\ChaseApprovals;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Organisation\Jobs\HoldWhileQuarantined;
use App\Modules\Organisation\Notifications\WorkspaceQuarantineNotice;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 31C (ADR-0084): a quarantined workspace is read-only. People can sign
 * in, look and download; nothing can be changed; background work and sending
 * wait; the owners are told in plain words; lifting it puts everything back.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->status = fn (array $body) => fromControlPlane('PUT', "/internal/v1/groups/{$this->ws->group->id}/status", $body);
});

it('makes the workspace read-only, tells the owners, and puts it back when lifted', function (): void {
    actAs($this->ws, $this->ws->owner);
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Before'])->assertCreated()->json('data.id');

    ($this->status)(['status' => 'quarantined', 'reason' => 'Quarantine q1', 'message' => 'We saw unusual sign-ins from abroad and are checking them with you.'])->assertOk();
    Notification::assertSentTo($this->ws->owner, WorkspaceQuarantineNotice::class, fn (WorkspaceQuarantineNotice $n): bool => $n->quarantined
        && str_contains(implode(' ', $n->toMail($this->ws->owner)->introLines), 'unusual sign-ins from abroad'));

    // Looking, signing in and out still work; changing anything doesn't.
    api('GET', "jobs/{$job}")->assertOk();
    api('GET', 'workspace')->assertJsonPath('data.read_only', true);
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'During'])->assertStatus(423)
        ->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/workspace-read-only');
    api('PATCH', "jobs/{$job}", ['title' => 'Changed'])->assertStatus(423);
    actAs($this->ws, $this->ws->owner); // signing in again works
    expect($this->ws->within(fn () => AuditEvent::query()->where('action', 'organisation.group.quarantined')->exists()))->toBeTrue();

    ($this->status)(['status' => 'active', 'reason' => 'Quarantine q1 lifted'])->assertOk();
    Notification::assertSentTo($this->ws->owner, WorkspaceQuarantineNotice::class, fn (WorkspaceQuarantineNotice $n): bool => ! $n->quarantined);
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'After'])->assertCreated();
    api('GET', 'workspace')->assertJsonPath('data.read_only', false);
    expect($this->ws->within(fn () => AuditEvent::query()->where('action', 'organisation.group.released')->exists()))->toBeTrue();
});

it('holds background work for the quarantined workspace only', function (): void {
    $other = Workspace::create('Other Group');
    ($this->status)(['status' => 'quarantined', 'message' => 'Checking something.'])->assertOk();

    $ran = [];
    $pipe = app(HoldWhileQuarantined::class);
    $pipe->handle(new ChaseApprovals($this->ws->group->id), function () use (&$ran) {
        $ran[] = 'quarantined';
    });
    $pipe->handle(new ChaseApprovals($other->group->id), function () use (&$ran) {
        $ran[] = 'other';
    });
    expect($ran)->toBe(['other']);

    // The pipe is on the bus: a job for the quarantined workspace doesn't run, another group's does.
    $probe = fn (string $groupId) => new class($groupId)
    {
        public static array $ran = [];

        public function __construct(public string $groupId) {}

        public function handle(): void
        {
            self::$ran[] = $this->groupId;
        }
    };
    Bus::dispatchSync($probe($this->ws->group->id));
    Bus::dispatchSync($probe($other->group->id));
    expect($probe('')::$ran)->toBe([$other->group->id]);
});

it('accepts quarantine only from the control plane', function (): void {
    fromControlPlane('PUT', "/internal/v1/groups/{$this->ws->group->id}/status", ['status' => 'quarantined'], 'wrong-key')->assertUnauthorized();
    ($this->status)(['status' => 'frozen'])->assertUnprocessable();
});

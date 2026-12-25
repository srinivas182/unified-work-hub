<?php

declare(strict_types=1);

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Identity\Models\Membership;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

beforeEach(function (): void {
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
});

function auditLog(array $query = []): TestResponse
{
    return test()->withHeader('Origin', test()->origin)->getJson(test()->ws->url('audit-events').($query === [] ? '' : '?'.http_build_query($query)));
}

it('records who changed what, with before and after', function (): void {
    actAs($this->ws, $this->ws->owner);
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url("companies/{$this->ekasi}/branding"), ['brand_color' => '#112233', 'wording' => ['job.singular' => 'ticket']])->assertOk();

    $event = collect(auditLog(['action' => 'organisation.branding.updated'])->assertOk()->json('data'))->first();
    expect($event['label'])->toBe('Changed branding')
        ->and($event['actor']['name'])->toBe($this->ws->owner->name)
        ->and($event['company_id'])->toBe($this->ekasi)
        ->and($event['changes']['after'])->toEqual(['brand_color' => '#112233', 'wording' => ['job.singular' => 'ticket']])
        ->and($event['ip'])->toBe('127.0.0.1');
});

it('records sign-ins, and wrong passwords without revealing the account', function (): void {
    $staff = $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions');
    signInWeb($this->ws, (string) $staff->email, 'wrong-password-123')->assertUnprocessable();
    signInWeb($this->ws, 'nobody@example.com', 'wrong-password-123')->assertUnprocessable();
    actAs($this->ws, $this->ws->owner);

    $actions = collect(auditLog()->json('data'))->map(fn (array $e) => $e['action'].':'.$e['actor']['id']);
    expect($actions)->toContain('identity.sign_in.failed:'.$staff->id, 'identity.sign_in.succeeded:'.$this->ws->owner->id)
        // Only the real account; unique() because the test app keeps after-response callbacks between requests.
        ->and($actions->filter(fn ($a) => str_starts_with($a, 'identity.sign_in.failed'))->unique())->toHaveCount(1);
});

it('shows company admins their company’s events only, and group events to group roles', function (): void {
    $this->ws->within(function (): void {
        app(AuditTrail::class)->record('organisation.company.renamed', 'company', $this->ekasi, $this->ekasi);
        app(AuditTrail::class)->record('organisation.company.renamed', 'company', $this->julocode, $this->julocode);
        app(AuditTrail::class)->record('identity.policy.updated', 'group_policy', $this->ws->group->id);
    });

    actAs($this->ws, $this->ws->addMember(Membership::ROLE_COMPANY_ADMIN, 'Ekasi iT Solutions'));
    expect(collect(auditLog()->json('data'))->pluck('company_id')->unique()->values()->all())->toBe([$this->ekasi]);

    actAs($this->ws, $this->ws->addMember('auditor', 'Julocode'));
    expect(collect(auditLog()->json('data'))->pluck('company_id')->unique()->values()->all())->toBe([$this->julocode]);

    actAs($this->ws, $this->ws->addMember(Membership::ROLE_STAFF, 'Julocode'));
    auditLog()->assertForbidden();

    actAs($this->ws, $this->ws->owner);
    expect(collect(auditLog()->json('data'))->pluck('company_id')->all())->toContain(null, $this->ekasi, $this->julocode);
});

it('never shows one group’s events to another', function (): void {
    $this->ws->within(fn () => app(AuditTrail::class)->record('organisation.company.renamed', 'company', $this->ekasi, $this->ekasi));
    $other = Workspace::create('Other Group');
    actAs($other, $other->owner);

    $events = $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url('audit-events'))->assertOk()->json('data');
    expect(collect($events)->pluck('subject_id'))->not->toContain($this->ekasi);
    expect($other->within(fn () => AuditEvent::query()->withoutGlobalScopes()->where('group_id', $this->ws->group->id)->count()))->toBe(0);
});

it('hides passwords, tokens and secrets', function (): void {
    $this->ws->within(fn () => app(AuditTrail::class)->record('identity.policy.updated', changes: [
        'password' => 'hunter2', 'nested' => ['api_token' => 'abc', 'name' => 'ok'], 'two_factor_secret' => 'x',
    ]));
    $changes = $this->ws->within(fn () => AuditEvent::query()->where('action', 'identity.policy.updated')->firstOrFail()->changes);
    expect($changes)->toEqual(['password' => '[hidden]', 'nested' => ['api_token' => '[hidden]', 'name' => 'ok'], 'two_factor_secret' => '[hidden]']);
});

it('cannot be changed or deleted by the application', function (): void {
    $this->ws->within(fn () => app(AuditTrail::class)->record('identity.policy.updated'));

    $this->ws->within(function (): void {
        // Each attempt in its own savepoint, so the test transaction survives the refusal.
        expect(fn () => DB::transaction(fn () => DB::update('update audit_events set action = ?', ['tampered'])))->toThrow(QueryException::class);
    });
    $this->ws->within(function (): void {
        expect(fn () => DB::transaction(fn () => DB::delete('delete from audit_events')))->toThrow(QueryException::class);
    });
    expect($this->ws->within(fn () => AuditEvent::query()->where('action', 'identity.policy.updated')->count()))->toBe(1);
});

it('removes events only after the retention period, never under 90 days', function (): void {
    // The database clock decides what is old, so write the old event in the past.
    $this->travel(-100)->days();
    $this->ws->within(fn () => app(AuditTrail::class)->record('identity.policy.updated'));
    $this->travelBack();
    $this->ws->within(fn () => app(AuditTrail::class)->record('organisation.group.renamed'));

    actAs($this->ws, $this->ws->owner);
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url('audit-settings'), ['retention_days' => 30])->assertUnprocessable();
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url('audit-settings'), ['retention_days' => 90])->assertOk();

    Artisan::call('audit:prune');
    $actions = $this->ws->within(fn () => AuditEvent::query()->pluck('action')->all());
    expect($actions)->not->toContain('identity.policy.updated')->toContain('organisation.group.renamed', 'audit.settings.updated');
});

it('keeps changes to money for five years, whatever the shorter setting (Sprint 39B)', function (): void {
    $this->travel(-800)->days();
    $this->ws->within(fn () => app(AuditTrail::class)->record('accounting.vat.category_changed'));
    $this->ws->within(fn () => app(AuditTrail::class)->record('identity.policy.updated'));
    $this->travelBack();
    $this->travel(-1830)->days();
    $this->ws->within(fn () => app(AuditTrail::class)->record('billing.invoice.issued'));
    $this->travelBack();
    actAs($this->ws, $this->ws->owner);
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url('audit-settings'), ['retention_days' => 365])->assertOk();
    Artisan::call('audit:prune');
    $actions = $this->ws->within(fn () => AuditEvent::query()->pluck('action')->all());
    expect($actions)->toContain('accounting.vat.category_changed')->not->toContain('identity.policy.updated')->not->toContain('billing.invoice.issued');
});

it('lets only group admins change retention', function (): void {
    actAs($this->ws, $this->ws->addMember(Membership::ROLE_COMPANY_ADMIN, 'Ekasi iT Solutions'));
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url('audit-settings'), ['retention_days' => 400])->assertForbidden();
    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('audit-settings'))->assertForbidden();
});

it('pages through events with a cursor', function (): void {
    $this->ws->within(function (): void {
        foreach (range(1, 5) as $i) {
            app(AuditTrail::class)->record('organisation.company.renamed', 'company', $this->ekasi, $this->ekasi);
        }
    });
    actAs($this->ws, $this->ws->owner);

    $first = auditLog(['per_page' => 3, 'action' => 'organisation.company.renamed'])->assertOk();
    expect($first->json('data'))->toHaveCount(3)->and($first->json('next_cursor'))->not->toBeNull();
    $second = auditLog(['per_page' => 3, 'action' => 'organisation.company.renamed', 'cursor' => $first->json('next_cursor')]);
    expect($second->json('data'))->toHaveCount(2);
});

<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\AccessGrants;
use App\Modules\Identity\Services\MembershipContext;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Models\GuestProbe;
use Tests\Support\Workspace;

beforeEach(function (): void {
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');

    [$this->shared, $this->private, $this->julo] = $this->ws->within(fn (): array => [
        GuestProbe::create(['label' => 'Client job', 'company_id' => $this->ekasi])->id,
        GuestProbe::create(['label' => 'Other client job', 'company_id' => $this->ekasi])->id,
        GuestProbe::create(['label' => 'Julocode job', 'company_id' => $this->julocode])->id,
    ]);
    $this->guest = $this->ws->addMember('guest_client', 'Ekasi iT Solutions');
    $this->ws->within(fn () => app(AccessGrants::class)->grant($this->guest->id, $this->ekasi, 'test.probe', $this->shared));
});

/** Runs as a person, the way the `member` middleware sets the context. */
function asPerson(Workspace $ws, string $userId, Closure $callback): mixed
{
    $tenancy = app(TenantContextManager::class);
    $tenancy->set(new TenantContext($ws->group->id));
    expect(app(MembershipContext::class)->applyFor($userId))->toBeTrue();

    try {
        return $callback();
    } finally {
        $tenancy->clear();
    }
}

it('shows a guest only the records shared with them, in the app and the database', function (): void {
    asPerson($this->ws, $this->guest->id, function (): void {
        expect(GuestProbe::query()->pluck('id')->all())->toBe([$this->shared]);
        // Row-level security alone, without the app's scopes:
        expect(array_column(DB::select('select id from guest_probes'), 'id'))->toBe([$this->shared]);
    });
});

it('shows staff in the same company everything in it', function (): void {
    $staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    asPerson($this->ws, $staff->id, function (): void {
        expect(GuestProbe::query()->pluck('id')->all())->toEqualCanonicalizing([$this->shared, $this->private]);
    });
});

it('limits a guest only in the company where they are a guest', function (): void {
    $this->ws->addMember('staff', 'Julocode', $this->guest);
    asPerson($this->ws, $this->guest->id, function (): void {
        expect(GuestProbe::query()->pluck('id')->all())->toEqualCanonicalizing([$this->shared, $this->julo]);
        expect(array_column(DB::select('select id from guest_probes'), 'id'))->toEqualCanonicalizing([$this->shared, $this->julo]);
    });
});

it('stops showing a record when sharing ends or expires', function (): void {
    $this->ws->within(fn () => app(AccessGrants::class)->grant($this->guest->id, $this->ekasi, 'test.probe', $this->shared, now()->subMinute()));
    asPerson($this->ws, $this->guest->id, fn () => expect(GuestProbe::query()->count())->toBe(0));

    $this->ws->within(fn () => app(AccessGrants::class)->grant($this->guest->id, $this->ekasi, 'test.probe', $this->private));
    $this->ws->within(fn () => app(AccessGrants::class)->revoke($this->guest->id, 'test.probe', $this->private));
    asPerson($this->ws, $this->guest->id, fn () => expect(GuestProbe::query()->count())->toBe(0));
});

it('keeps guests out of people, invitations and the audit log', function (): void {
    actAs($this->ws, $this->guest);

    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('people'))->assertForbidden();
    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('audit-events'))->assertForbidden();
    expect($this->withHeader('Origin', $this->origin)->getJson($this->ws->url('invitations'))->assertOk()->json('data'))->toBe([]);
    expect($this->withHeader('Origin', $this->origin)->getJson($this->ws->url('me'))->json('data.permissions.guest_company_ids'))->toBe([$this->ekasi]);
});

it('never lets grants cross into another group', function (): void {
    $other = Workspace::create('Other Group');
    expect($other->within(fn () => app(AccessGrants::class)->holders('test.probe', $this->shared)))->toBe([]);
    expect($this->ws->within(fn () => app(AccessGrants::class)->holders('test.probe', $this->shared)))->toBe([$this->guest->id]);
});

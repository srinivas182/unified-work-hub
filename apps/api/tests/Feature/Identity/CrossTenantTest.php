<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Membership;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Two customers on the same cell must never see or touch each other's people,
 * invitations or settings, through the API or the database.
 */

beforeEach(function (): void {
    Notification::fake();
    $this->a = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->b = Workspace::create('Other Customer');
});

it('does not let a member of one workspace sign in to another', function (): void {
    signInWeb($this->b, (string) $this->a->owner->email)->assertUnprocessable();
});

it('does not accept a session from one workspace on another', function (): void {
    // Same person in both groups; the session belongs to the address it was made on.
    $this->b->addMember(Membership::ROLE_STAFF, 'Other Customer', $this->a->owner);
    signInWeb($this->a, (string) $this->a->owner->email)->assertOk();

    $this->withHeader('Origin', 'http://'.$this->b->host())->getJson($this->b->url('me'))->assertUnauthorized();
});

it('does not accept a mobile token from one workspace on another', function (): void {
    $this->b->addMember(Membership::ROLE_STAFF, 'Other Customer', $this->a->owner);
    $token = $this->postJson($this->a->url('auth/mobile/sign-in'), [
        'identifier' => $this->a->owner->email, 'password' => UserFactory::PASSWORD,
        'device_name' => 'Phone', 'device_id' => str_repeat('x', 36),
    ])->json('tokens');

    $this->withToken($token['access_token'])->getJson($this->b->url('me'))->assertUnauthorized();
    $this->postJson($this->b->url('auth/mobile/refresh'), ['refresh_token' => $token['refresh_token']])->assertUnauthorized();
});

it('does not open another workspace’s invitation link', function (): void {
    signInWeb($this->a, (string) $this->a->owner->email);
    $link = $this->withHeader('Origin', 'http://'.$this->a->host())->postJson($this->a->url('invitations'), [
        'company_id' => $this->a->companyId('Ekasi iT Solutions'), 'email' => 'x@example.com', 'role' => 'staff',
    ])->json('link');
    parse_str((string) parse_url($link, PHP_URL_QUERY), $q);

    $this->getJson($this->b->url('invitations/open/'.$q['token']))->assertNotFound();
});

it('does not list or cancel another workspace’s invitations', function (): void {
    signInWeb($this->a, (string) $this->a->owner->email);
    $id = $this->withHeader('Origin', 'http://'.$this->a->host())->postJson($this->a->url('invitations'), [
        'company_id' => $this->a->companyId('Ekasi iT Solutions'), 'email' => 'x@example.com', 'role' => 'staff',
    ])->json('data.id');
    $this->postJson($this->a->url('auth/sign-out'));
    $this->app['auth']->forgetGuards();

    signInWeb($this->b, (string) $this->b->owner->email);
    $this->withHeader('Origin', 'http://'.$this->b->host())->getJson($this->b->url('invitations'))->assertOk()->assertJsonCount(0, 'data');
    $this->withHeader('Origin', 'http://'.$this->b->host())->deleteJson($this->b->url("invitations/{$id}"))->assertNotFound();
});

it('does not invite into another workspace’s company', function (): void {
    signInWeb($this->b, (string) $this->b->owner->email);

    $this->withHeader('Origin', 'http://'.$this->b->host())->postJson($this->b->url('invitations'), [
        'company_id' => $this->a->companyId('Ekasi iT Solutions'), 'email' => 'x@example.com', 'role' => 'staff',
    ])->assertUnprocessable();
});

it('keeps people in one company from seeing another company’s invitations', function (): void {
    $this->a->within(fn () => Invitation::create([
        'company_id' => $this->a->companyId('Gatsheni Holdings'), 'invited_by' => $this->a->owner->id,
        'email' => 'hq@example.com', 'role' => 'staff', 'token_hash' => hash('sha256', 'x'), 'expires_at' => now()->addDay(),
    ]));
    $admin = $this->a->addMember(Membership::ROLE_COMPANY_ADMIN, 'Ekasi iT Solutions');
    signInWeb($this->a, (string) $admin->email);

    $this->withHeader('Origin', 'http://'.$this->a->host())->getJson($this->a->url('invitations'))->assertJsonCount(0, 'data');
});

it('shows each workspace only its own memberships at the database', function (): void {
    $this->a->within(function (): void {
        expect(DB::table('memberships')->count())->toBe(1)
            ->and(DB::table('groups')->count())->toBe(1)
            ->and(DB::table('companies')->count())->toBe(2);
    });
    $this->b->within(fn () => expect(DB::table('memberships')->count())->toBe(1)->and(DB::table('companies')->count())->toBe(1));
});

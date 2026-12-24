<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Models\Room;
use App\Modules\Chat\Privacy\ChatPersonalData;
use App\Modules\Feedback\Models\FeedbackItem;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\PrivacyRequest;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\DataDeletionRequested;
use App\Modules\Identity\Notifications\DataRequestAnswered;
use App\Modules\Identity\Notifications\SecurityCompromiseNotice;
use App\Modules\Identity\Services\Privacy\PrivacyRequests;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

/*
 * Sprint 31D (ADR-0085): people download a copy of their data themselves
 * (POPIA s23) and ask for it to be deleted (s24). The owners decide; what the
 * law makes us keep is named; the account is blanked when nobody else has it.
 */
beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->thandi = $this->ws->addMember('company_member', 'Ekasi iT Solutions');
    $this->thandi->forceFill(['name' => 'Thandi Mokoena', 'email' => 'thandi@example.co.za', 'phone' => '+27821234567'])->save();
    asPerson($this->ws, $this->thandi->id, function (): void {
        $room = Room::query()->create(['kind' => 'group', 'name' => 'Team', 'created_by' => $this->thandi->id, 'members' => [$this->thandi->id, $this->ws->owner->id], 'muted' => []]);
        ChatMessage::query()->create(['room_id' => $room->id, 'author_id' => $this->thandi->id, 'body' => 'My new cell is 082 123 4567']);
        $notes = Room::query()->create(['kind' => 'group', 'name' => 'My notes', 'created_by' => $this->thandi->id, 'members' => [$this->thandi->id], 'muted' => []]);
        ChatMessage::query()->create(['room_id' => $notes->id, 'author_id' => $this->thandi->id, 'body' => 'Note to self: ID copy in the drawer']);
        FeedbackItem::query()->create(['kind' => 'idea', 'title' => 'Dark mode on phones', 'details' => 'From Thandi at the Soweto branch', 'created_by' => $this->thandi->id, 'status' => 'new', 'votes' => 1]);
    });
});

it('gives a person a copy of their own data through a short-lived signed link', function (): void {
    actAs($this->ws, $this->thandi);
    api('GET', 'me/privacy')->assertOk()->assertJsonPath('data.export_days', 7)
        ->assertJsonFragment(['Your account'])->assertJsonFragment(['Chat messages you wrote']);

    $made = api('POST', 'me/privacy/export')->assertCreated()->assertJsonPath('data.status', 'ready');
    $url = (string) $made->json('data.download_url');
    expect($url)->toContain('signature=')->toContain('expires=');

    $file = $this->get($url);
    $file->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $json = json_decode((string) $file->streamedContent(), true);
    $text = json_encode($json);
    expect($text)->toContain('thandi@example.co.za')->toContain('My new cell is 082 123 4567')->toContain('Dark mode on phones')
        ->not->toContain((string) $this->ws->owner->email); // only her own data

    // A link that's been tampered with, or has run out, gives nothing.
    $this->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();
    $this->travel(11)->minutes();
    $this->get($url)->assertForbidden();
    expect($this->ws->within(fn () => AuditEvent::query()->where('action', 'identity.privacy.export_requested')->exists()))->toBeTrue();
});

it('lets copies run out after seven days and deletes the files', function (): void {
    actAs($this->ws, $this->thandi);
    $id = api('POST', 'me/privacy/export')->assertCreated()->json('data.id');
    $path = $this->ws->within(fn () => PrivacyRequest::query()->findOrFail($id)->path);
    Storage::disk('local')->assertExists((string) $path);

    $this->travel(8)->days();
    $this->artisan('identity:purge-privacy-exports')->assertSuccessful();
    Storage::disk('local')->assertMissing((string) $path);
    actAs($this->ws, $this->thandi);
    api('GET', 'me/privacy')->assertJsonPath('data.requests.0.status', 'expired')->assertJsonPath('data.requests.0.download_url', null);
});

it('sends a deletion request to the owners, who delete and name what the law keeps', function (): void {
    actAs($this->ws, $this->thandi);
    api('POST', 'me/privacy/delete', ['note' => 'I left the company'])->assertUnprocessable(); // must tick the box
    $id = api('POST', 'me/privacy/delete', ['note' => 'I left the company', 'confirm' => true])->assertCreated()
        ->assertJsonPath('data.status', 'waiting')->json('data.id');
    // Asking twice doesn't start the clock again.
    expect(api('POST', 'me/privacy/delete', ['confirm' => true])->json('data.id'))->toBe($id);
    Notification::assertSentTo($this->ws->owner, DataDeletionRequested::class, fn (DataDeletionRequested $n): bool => $n->personName === 'Thandi Mokoena');

    // People can't answer their own, or anyone's, without the permission.
    api('GET', 'privacy-requests')->assertForbidden();
    api('POST', "privacy-requests/{$id}/approve")->assertForbidden();

    actAs($this->ws, $this->ws->owner);
    api('GET', 'privacy-requests')->assertOk()->assertJsonPath('data.0.person', 'Thandi Mokoena')->assertJsonPath('data.0.note', 'I left the company');
    api('POST', "privacy-requests/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'done');
    api('POST', "privacy-requests/{$id}/approve")->assertConflict();

    $thandi = User::query()->findOrFail($this->thandi->id);
    expect($thandi->name)->toBe(PrivacyRequests::FORMER_NAME)->and($thandi->email)->toEndWith('@deleted.invalid')->and($thandi->phone)->toBeNull();
    $this->ws->within(function (): void {
        expect(Membership::query()->where('user_id', $this->thandi->id)->exists())->toBeFalse();
        expect(FeedbackItem::query()->where('created_by', $this->thandi->id)->value('details'))->toBeNull();
        expect(AuditEvent::query()->where('action', 'identity.privacy.deletion_done')->exists())->toBeTrue();
    });
    // Her chat messages are blanked, even in a chat the approving owner isn't in.
    $bodies = app(TenantContextManager::class)->run(new TenantContext($this->ws->group->id, [], $this->thandi->id),
        fn () => ChatMessage::query()->where('author_id', $this->thandi->id)->pluck('body')->unique()->values()->all());
    expect($bodies)->toBe([ChatPersonalData::REMOVED]);
    // She hears, at the address she had, what was kept and why.
    Notification::assertSentOnDemand(DataRequestAnswered::class, fn (DataRequestAnswered $n, array $channels, AnonymousNotifiable $to): bool => $n->deleted
        && $to->routes['mail'] === 'thandi@example.co.za' && str_contains(implode(' ', $n->kept), 'audit log'));
    expect(signInWeb($this->ws, 'thandi@example.co.za')->isSuccessful())->toBeFalse();
});

it('keeps the sign-in account when another workspace still has the person', function (): void {
    $other = Workspace::create('Julocode');
    $other->addMember('company_member', null, $this->thandi);
    actAs($this->ws, $this->thandi);
    $id = api('POST', 'me/privacy/delete', ['confirm' => true])->assertCreated()->json('data.id');

    actAs($this->ws, $this->ws->owner);
    api('POST', "privacy-requests/{$id}/approve")->assertOk()->assertJsonFragment(['Your sign-in account stays, because another workspace you belong to still uses it.']);
    expect(User::query()->findOrFail($this->thandi->id)->email)->toBe('thandi@example.co.za');
    expect($other->within(fn () => Membership::query()->where('user_id', $this->thandi->id)->exists()))->toBeTrue();
    expect($this->ws->within(fn () => Membership::query()->where('user_id', $this->thandi->id)->exists()))->toBeFalse();
});

it('needs a reason the person can read to decline, and tells them how to complain', function (): void {
    actAs($this->ws, $this->thandi);
    $id = api('POST', 'me/privacy/delete', ['confirm' => true])->json('data.id');
    actAs($this->ws, $this->ws->owner);
    api('POST', "privacy-requests/{$id}/decline", ['reason' => 'no'])->assertUnprocessable();
    api('POST', "privacy-requests/{$id}/decline", ['reason' => 'We are still paying out your final salary this month.'])->assertOk()->assertJsonPath('data.status', 'declined');
    Notification::assertSentOnDemand(DataRequestAnswered::class, fn (DataRequestAnswered $n): bool => ! $n->deleted
        && str_contains(implode(' ', $n->toMail(new AnonymousNotifiable)->introLines), 'Information Regulator'));
    expect(User::query()->findOrFail($this->thandi->id)->email)->toBe('thandi@example.co.za');
});

it('won’t delete the only owner', function (): void {
    actAs($this->ws, $this->ws->owner);
    $id = api('POST', 'me/privacy/delete', ['confirm' => true])->json('data.id');
    api('POST', "privacy-requests/{$id}/approve")->assertConflict()->assertJsonPath('title', 'Make someone else the owner first');
});

it('keeps requests and copies inside their own workspace', function (): void {
    actAs($this->ws, $this->thandi);
    $export = api('POST', 'me/privacy/export')->json('data.id');
    $delete = api('POST', 'me/privacy/delete', ['confirm' => true])->json('data.id');

    $other = Workspace::create('Other Group');
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', 'privacy-requests')->assertOk()->assertJsonCount(0, 'data');
    api('POST', "privacy-requests/{$delete}/approve")->assertNotFound();
    api('POST', "privacy-requests/{$delete}/decline", ['reason' => 'Trying another workspace’s request.'])->assertNotFound();
    // A validly signed link for one workspace's copy, used on another's host, finds nothing.
    URL::forceRootUrl('http://'.$other->host());
    $url = URL::temporarySignedRoute('api.v1.privacy.file', now()->addMinutes(5), ['privacyRequest' => $export]);
    URL::forceRootUrl(null);
    $this->get($url)->assertNotFound();
    expect($other->within(fn () => PrivacyRequest::query()->count()))->toBe(0);
});

it('tells only the affected workspace’s owners about a security compromise, from a signed HQ call', function (): void {
    $other = Workspace::create('Other Group');
    $notice = (string) Str::uuid7();
    $body = ['what_happened' => 'A backup was readable for two hours.', 'data_kinds' => 'Staff names and cell numbers', 'found_on' => '2026-12-20', 'what_to_do' => 'Warn staff about phishing.'];

    fromControlPlane('PUT', "/internal/v1/groups/{$this->ws->group->id}/security-notices/{$notice}", $body, 'wrong-key')->assertUnauthorized();
    fromControlPlane('PUT', "/internal/v1/groups/{$this->ws->group->id}/security-notices/{$notice}", $body)->assertOk()->assertJsonPath('told', 1);
    Notification::assertSentTo($this->ws->owner, SecurityCompromiseNotice::class,
        fn ($n): bool => str_contains(implode(' ', $n->toMail($this->ws->owner)->introLines), 'eServices portal'));
    Notification::assertNotSentTo([$other->owner, $this->thandi], SecurityCompromiseNotice::class);
    expect($this->ws->within(fn () => AuditEvent::query()->where('action', 'identity.privacy.security_notice')->where('subject_id', $notice)->exists()))->toBeTrue();
});

it('shows our Information Officer on the website', function (): void {
    config(['uwh.privacy.officer_name' => 'Muzi Gatsheni', 'uwh.privacy.officer_email' => 'privacy@example.co.za']);
    $this->getJson(sharedUrl('website/privacy'))->assertOk()->assertJsonPath('data.officer', 'Muzi Gatsheni')->assertJsonPath('data.registration', null);
});

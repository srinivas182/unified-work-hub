<?php

declare(strict_types=1);

require_once __DIR__.'/../Leave/helpers.php';

use App\Modules\Approvals\Notifications\ApprovalNeeded;
use App\Modules\Leave\Notifications\LeaveNews;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/* Batch C (ADR-0171): "While I'm away, send my approvals to…". */

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Carbon::setTestNow(Carbon::parse('2027-01-11 09:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->lerato = $this->ws->addMember('company_owner', 'Ekasi iT Solutions'); // approves by default
    $this->thabo = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->juloStaff = $this->ws->addMember('staff', 'Julocode');
    $this->ask = fn (string $title): array => api('POST', 'approvals', ['company_id' => $this->ekasi, 'subject_type' => 'other', 'title' => $title])->assertCreated()->json('data');
    $this->approvers = fn (string $id): array => $this->ws->within(fn () => DB::table('approval_decisions')->where('request_id', $id)->orderBy('created_at')
        ->get(['approver_id', 'status', 'covering_for'])->map(fn ($d): array => (array) $d)->all());
});

afterEach(fn () => Carbon::setTestNow());

it('sends new requests to the cover while someone is away, and either of them settles it', function (): void {
    actAs($this->ws, $this->lerato);
    api('GET', 'approvals/cover')->assertOk()->assertJsonPath('data.is_approver', true)->assertJsonPath('data.covers', []);
    api('POST', 'approvals/cover', ['cover_user_id' => $this->lerato->id, 'starts_on' => '2027-01-11', 'ends_on' => '2027-01-15'])->assertStatus(422); // not yourself
    api('POST', 'approvals/cover', ['cover_user_id' => $this->thabo->id, 'starts_on' => '2027-01-12', 'ends_on' => '2027-01-15'])->assertCreated();
    api('POST', 'approvals/cover', ['cover_user_id' => $this->thabo->id, 'starts_on' => '2027-01-14', 'ends_on' => '2027-01-20'])->assertStatus(409)
        ->assertJsonPath('detail', fn (string $d): bool => str_contains($d, '12 January to 15 January 2027'));

    // Not away yet on the 11th: Lerato is asked herself.
    actAs($this->ws, $this->sipho);
    $before = ($this->ask)('Laptop for Sipho');
    expect(array_column(($this->approvers)($before['id']), 'approver_id'))->toBe([$this->lerato->id]);

    // On the 12th she's away: Thabo is asked for her, and told why.
    Carbon::setTestNow(Carbon::parse('2027-01-12 08:00', 'Africa/Johannesburg'));
    $during = ($this->ask)('Cable tester');
    expect(($this->approvers)($during['id']))->toBe([['approver_id' => $this->thabo->id, 'status' => 'waiting', 'covering_for' => $this->lerato->id]]);
    Notification::assertSentTo($this->thabo, ApprovalNeeded::class, fn (ApprovalNeeded $n): bool => in_array('You’re deciding for '.$this->lerato->name.' while they’re away.', $n->summary, true));

    actAs($this->ws, $this->thabo);
    api('GET', 'approvals/cover')->assertOk()->assertJsonPath('data.covering.0.user_id', $this->lerato->id);
    api('POST', "approvals/{$during['id']}/decide", ['decision' => 'approve'])->assertOk()->assertJsonPath('data.status', 'approved');

    // The request asked before she left: at the first reminder it goes to Thabo too, and his answer counts for both.
    $this->travel(5)->hours();
    $this->artisan('approvals:chase')->assertSuccessful();
    expect(($this->approvers)($before['id']))->toHaveCount(2)
        ->and(($this->approvers)($before['id'])[1])->toMatchArray(['approver_id' => $this->thabo->id, 'covering_for' => $this->lerato->id]);
    api('POST', "approvals/{$before['id']}/decide", ['decision' => 'approve'])->assertOk()->assertJsonPath('data.status', 'approved');
    expect(array_column(($this->approvers)($before['id']), 'status'))->toBe(['skipped', 'approved']);
});

it('hands over what’s already waiting when cover starts today, and never lets people approve their own', function (): void {
    actAs($this->ws, $this->thabo);
    $own = ($this->ask)('Thabo’s own conference');
    actAs($this->ws, $this->sipho);
    $other = ($this->ask)('Sipho’s boots');

    actAs($this->ws, $this->lerato);
    $set = api('POST', 'approvals/cover', ['cover_user_id' => $this->thabo->id, 'starts_on' => '2027-01-11', 'ends_on' => '2027-01-13', 'note' => 'At the Durban site'])->assertCreated()->json('data');
    expect($set['handed_over'])->toBe(1); // Sipho's boots; not Thabo's own request
    expect(array_column(($this->approvers)($own['id']), 'approver_id'))->toBe([$this->lerato->id])
        ->and(array_column(($this->approvers)($other['id']), 'approver_id'))->toBe([$this->lerato->id, $this->thabo->id]);

    // While she's away, Thabo's new request still goes to Lerato, not to Thabo.
    actAs($this->ws, $this->thabo);
    $mine = ($this->ask)('Thabo’s taxi fare');
    expect(array_column(($this->approvers)($mine['id']), 'approver_id'))->toBe([$this->lerato->id]);
    api('POST', "approvals/{$mine['id']}/decide", ['decision' => 'approve'])->assertStatus(409);

    // Ending cover early: new requests go back to Lerato.
    actAs($this->ws, $this->lerato);
    api('DELETE', "approvals/cover/{$set['id']}")->assertNoContent();
    actAs($this->ws, $this->sipho);
    expect(array_column(($this->approvers)(($this->ask)('Gloves')['id']), 'approver_id'))->toBe([$this->lerato->id]);
});

it('keeps covers to the person and the group', function (): void {
    actAs($this->ws, $this->lerato);
    $set = api('POST', 'approvals/cover', ['cover_user_id' => $this->thabo->id, 'starts_on' => '2027-01-11', 'ends_on' => '2027-01-13'])->json('data');
    actAs($this->ws, $this->thabo);
    api('DELETE', "approvals/cover/{$set['id']}")->assertNotFound(); // only Lerato ends her cover
    $other = Workspace::create('Other Group');
    $stranger = $other->owner;
    actAs($this->ws, $this->lerato);
    api('POST', 'approvals/cover', ['cover_user_id' => $stranger->id, 'starts_on' => '2027-01-20', 'ends_on' => '2027-01-21'])->assertStatus(422);
    actAs($other, $stranger);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url('approvals/cover'))->assertOk()->assertJsonPath('data.covering', []);
    $this->withHeader('Origin', 'http://'.$other->host())->deleteJson($other->url("approvals/cover/{$set['id']}"))->assertNotFound();
});

it('suggests setting cover when an approver’s leave is approved', function (): void {
    actAs($this->ws, $this->ws->owner);
    leaveRecord($this, $this->lerato->id, 'Lerato Dube', '2024-01-01', null);
    $types = collect(api('GET', "leave/settings?company_id={$this->ekasi}")->json('data.types'))->keyBy('kind');
    actAs($this->ws, $this->lerato);
    $r = api('POST', 'leave/requests', ['type_id' => $types['annual']['id'], 'from' => '2027-01-18', 'to' => '2027-01-22', 'cover_user_id' => $this->thabo->id])->assertCreated()->json('data');
    actAs($this->ws, $this->ws->owner);
    api('POST', "approvals/{$r['approval_id']}/decide", ['decision' => 'approve'])->assertOk();
    Notification::assertSentTo($this->lerato, LeaveNews::class, fn (LeaveNews $n): bool => $n->kind === 'approved'
        && str_contains((string) $n->approvalCoverUrl, '/approvals?cover=1&from=2027-01-18&to=2027-01-22&to_user='.$this->thabo->id));
});

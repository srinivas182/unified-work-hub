<?php

declare(strict_types=1);

use App\Modules\Approvals\Notifications\ApprovalNeeded;
use App\Modules\Approvals\Notifications\ApprovalOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    config(['uwh.inbox.whatsapp.app_secret' => 'meta-app-secret', 'uwh.inbox.whatsapp.verify_token' => 'verify-me-123']);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->muzi = $this->ws->owner;
    $this->muzi->forceFill(['name' => 'Muzi', 'phone' => '+27820000001', 'phone_verified_at' => now()])->save();
    $this->ekasiOwner = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->ekasiOwner->forceFill(['name' => 'Lerato'])->save();
    $this->sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->sipho->forceFill(['name' => 'Sipho'])->save();
    $this->juloStaff = $this->ws->addMember('staff', 'Julocode');
    $this->sent = [];

    Http::fake(function (Request $r) {
        $url = $r->url();

        return match (true) {
            str_contains($url, '/1234567890?') => Http::response(['display_phone_number' => '+27 82 555 0101', 'verified_name' => 'Ekasi iT']),
            str_ends_with($url, '/9876543210/subscribed_apps') => Http::response(['success' => true]),
            str_ends_with($url, '/1234567890/messages') => (function () use ($r) {
                $this->sent[] = $r->data();

                return Http::response(['messages' => [['id' => 'wamid.OUT'.count($this->sent)]]]);
            })(),
            default => Http::response(['error' => ['message' => 'unexpected '.$url]], 500),
        };
    });
});

/** A WhatsApp button press arriving through Meta's signed webhook. */
function pressWhatsAppButton(string $fromDigits, string $payload, string $id): TestResponse
{
    $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '9876543210', 'changes' => [['field' => 'messages', 'value' => [
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '27825550101', 'phone_number_id' => '1234567890'],
        'contacts' => [['profile' => ['name' => 'Muzi'], 'wa_id' => $fromDigits]],
        'messages' => [['from' => $fromDigits, 'id' => $id, 'timestamp' => (string) time(), 'type' => 'button', 'button' => ['text' => 'Approve', 'payload' => $payload]]],
    ]]]]]], JSON_THROW_ON_ERROR);

    return test()->call('POST', test()->ws->url('whatsapp/webhook'), [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'meta-app-secret'),
    ], $body);
}

function groupQuoteRule(array $extra = []): array
{
    actAs(test()->ws, test()->muzi);

    return api('POST', 'approval-rules', [
        'name' => 'Big quotes need the group owner',
        'subject_type' => 'quote',
        'min_amount' => 100_000_00,
        'steps' => [
            ['name' => 'Company owner', 'approvers' => [['kind' => 'role', 'role' => 'company_owner']]],
            ['name' => 'Group owner', 'approvers' => [['kind' => 'role', 'role' => 'group_owner']]],
        ],
        ...$extra,
    ])->assertCreated()->json('data');
}

it('takes a R185 000 quote to Muzi on WhatsApp, and he approves it there', function (): void {
    actAs($this->ws, $this->muzi);
    api('POST', 'inbox/mailboxes/whatsapp', [
        'company_id' => $this->ekasi, 'name' => 'WhatsApp', 'phone_number_id' => '1234567890', 'account_id' => '9876543210',
        'access_token' => 'EAAG-system-user-token-0123456789',
    ])->assertCreated();
    groupQuoteRule();

    actAs($this->ws, $this->sipho);
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Campus Wi-Fi rollout'])->assertCreated()->json('data');
    $request = api('POST', 'approvals', [
        'company_id' => $this->ekasi, 'subject_type' => 'quote', 'title' => 'Quote Q-1042: campus Wi-Fi',
        'amount' => 185_000_00, 'job_id' => $job['id'], 'details' => '24 access points, 3 switches, installation.',
    ])->assertCreated()->json('data');
    expect($request)->toMatchArray(['status' => 'pending', 'step_name' => 'Company owner', 'steps_total' => 2, 'amount_text' => 'R185 000,00']);
    Notification::assertSentTo($this->ekasiOwner, ApprovalNeeded::class);
    Notification::assertNotSentTo($this->muzi, ApprovalNeeded::class);

    // Step 1 in the app.
    actAs($this->ws, $this->ekasiOwner);
    expect(api('GET', 'approvals')->json('waiting_count'))->toBe(1);
    api('POST', "approvals/{$request['id']}/decide", ['decision' => 'approve'])->assertOk()->assertJsonPath('data.step_name', 'Group owner');

    // Step 2 reaches Muzi on WhatsApp (outside the 24-hour window: the approved template with quick replies).
    Notification::assertSentTo($this->muzi, ApprovalNeeded::class);
    $template = collect($this->sent)->firstWhere('type', 'template');
    expect($template['to'])->toBe('27820000001')
        ->and($template['template']['name'])->toBe('uwh_approval_request')
        ->and($template['template']['components'][0]['parameters'][1]['text'])->toBe('Quote Q-1042: campus Wi-Fi – R185 000,00');
    $approve = $template['template']['components'][1]['parameters'][0]['payload'];
    expect($approve)->toStartWith('uwh:apr:')->toEndWith(':a');

    // Pressed from someone else's number: refused.
    pressWhatsAppButton('27829999999', $approve, 'wamid.X1')->assertOk();
    actAs($this->ws, $this->sipho);
    expect(api('GET', "approvals/{$request['id']}")->json('data.status'))->toBe('pending');

    // Pressed by Muzi: approved, and the button press never shows in the inbox.
    pressWhatsAppButton('27820000001', $approve, 'wamid.X2')->assertOk();
    $done = api('GET', "approvals/{$request['id']}")->json('data');
    expect($done['status'])->toBe('approved')
        ->and($done['steps'][1]['people'][0])->toMatchArray(['name' => 'Muzi', 'status' => 'approved', 'channel' => 'whatsapp']);
    expect(collect($this->sent)->last()['text']['body'])->toBe('Approved: Quote Q-1042: campus Wi-Fi. Thank you.');
    Notification::assertSentTo($this->sipho, ApprovalOutcome::class, fn (ApprovalOutcome $n): bool => $n->status === 'approved');
    expect(collect(api('GET', "jobs/{$job['id']}")->json('data.activity'))->pluck('type'))->toContain('approval_requested', 'approval_approved');
    actAs($this->ws, $this->muzi);
    expect(api('GET', 'inbox/conversations')->json('data'))->toBe([]);

    // Pressing again does nothing.
    pressWhatsAppButton('27820000001', $approve, 'wamid.X3')->assertOk();
    expect(collect($this->sent)->last()['text']['body'])->toContain('already approved');
});

it('picks the rule by amount, company and type, and shows who would approve', function (): void {
    groupQuoteRule();
    actAs($this->ws, $this->muzi);
    api('POST', 'approval-rules', [
        'company_id' => $this->ekasi, 'name' => 'Everyday quotes', 'subject_type' => 'quote',
        'steps' => [['name' => 'Supervisor', 'approvers' => [['kind' => 'user', 'id' => $this->ekasiOwner->id]]]],
    ])->assertCreated();

    $small = api('GET', 'approval-rules/preview?'.http_build_query(['company_id' => $this->ekasi, 'subject_type' => 'quote', 'amount' => 5_000_00]))->json('data');
    expect($small['rule']['name'])->toBe('Everyday quotes')->and($small['steps'][0]['people'])->toBe(['Lerato']);
    $big = api('GET', 'approval-rules/preview?'.http_build_query(['company_id' => $this->ekasi, 'subject_type' => 'quote', 'amount' => 185_000_00]))->json('data');
    expect($big['rule']['name'])->toBe('Big quotes need the group owner')->and(array_column($big['steps'], 'people'))->toBe([['Lerato'], ['Muzi']]);

    // Staff can't change rules; company owners can't change group rules.
    actAs($this->ws, $this->sipho);
    api('GET', 'approval-rules/preview?'.http_build_query(['company_id' => $this->ekasi, 'subject_type' => 'quote']))->assertForbidden();
    actAs($this->ws, $this->ekasiOwner);
    api('POST', 'approval-rules', ['name' => 'X', 'steps' => [['name' => 'A', 'approvers' => [['kind' => 'role', 'role' => 'supervisor']]]]])->assertForbidden();
});

it('approves from the email link without signing in, within the quick limit', function (): void {
    actAs($this->ws, $this->muzi);
    api('POST', 'approval-rules', [
        'name' => 'Expenses', 'subject_type' => 'expense', 'quick_approve_limit' => 10_000_00,
        'steps' => [['name' => 'Company owner', 'approvers' => [['kind' => 'role', 'role' => 'company_owner']]]],
    ])->assertCreated();

    actAs($this->ws, $this->sipho);
    $small = api('POST', 'approvals', ['company_id' => $this->ekasi, 'subject_type' => 'expense', 'title' => 'Cable tester', 'amount' => 2_450_00])->json('data');
    $big = api('POST', 'approvals', ['company_id' => $this->ekasi, 'subject_type' => 'expense', 'title' => 'Fibre splicer', 'amount' => 48_000_00])->json('data');

    $links = [];
    Notification::assertSentTo($this->ekasiOwner, ApprovalNeeded::class, function (ApprovalNeeded $n) use (&$links): bool {
        $links[$n->title] = [$n->url, $n->quick];

        return true;
    });
    expect($links['Fibre splicer'][1])->toBeFalse()->and($links['Fibre splicer'][0])->toEndWith("/approvals/{$big['id']}");
    [$url, $quick] = $links['Cable tester'];
    expect($quick)->toBeTrue();
    $token = basename((string) parse_url($url, PHP_URL_PATH));

    app('auth')->forgetGuards();
    $this->get($this->ws->url("approve/{$token}"))->assertOk()->assertJsonPath('data.amount_text', 'R2 450,00')->assertJsonPath('data.requested_by', 'Sipho');
    $this->postJson($this->ws->url("approve/{$token}"), ['decision' => 'reject'])->assertUnprocessable();
    $this->postJson($this->ws->url("approve/{$token}"), ['decision' => 'reject', 'comment' => 'Borrow the one at Julocode'])->assertOk()->assertJson(['status' => 'rejected']);
    $this->postJson($this->ws->url("approve/{$token}"), ['decision' => 'approve'])->assertStatus(409);
    $this->get($this->ws->url('approve/'.str_repeat('x', 40)))->assertNotFound();
    Notification::assertSentTo($this->sipho, ApprovalOutcome::class, fn (ApprovalOutcome $n): bool => $n->comment === 'Borrow the one at Julocode');
});

it('reminds, then brings in the group owner when a step waits too long', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00', 'Africa/Johannesburg'));
    actAs($this->ws, $this->muzi);
    api('POST', 'approval-rules', [
        'name' => 'Purchases', 'subject_type' => 'purchase',
        'steps' => [['name' => 'Company owner', 'approvers' => [['kind' => 'role', 'role' => 'company_owner']], 'remind_after_minutes' => 120, 'escalate_after_minutes' => 480]],
    ])->assertCreated();
    actAs($this->ws, $this->sipho);
    $request = api('POST', 'approvals', ['company_id' => $this->ekasi, 'subject_type' => 'purchase', 'title' => 'Switches', 'amount' => 30_000_00])->json('data');

    $this->travelTo(CarbonImmutable::parse('2027-03-01 10:01', 'Africa/Johannesburg'));
    $this->artisan('approvals:chase')->assertSuccessful();
    Notification::assertSentTo($this->ekasiOwner, ApprovalNeeded::class, fn (ApprovalNeeded $n): bool => $n->stage === 'reminder');
    Notification::assertNotSentTo($this->muzi, ApprovalNeeded::class);

    $this->travelTo(CarbonImmutable::parse('2027-03-01 16:01', 'Africa/Johannesburg'));
    $this->artisan('approvals:chase')->assertSuccessful();
    Notification::assertSentTo($this->muzi, ApprovalNeeded::class, fn (ApprovalNeeded $n): bool => $n->stage === 'escalated' && str_contains($n->summary[0], '8 h'));

    actAs($this->ws, $this->muzi);
    api('POST', "approvals/{$request['id']}/decide", ['decision' => 'approve'])->assertOk()->assertJsonPath('data.status', 'approved');
});

it('keeps approvals private to the people involved and the company', function (): void {
    actAs($this->ws, $this->sipho);
    $request = api('POST', 'approvals', ['company_id' => $this->ekasi, 'subject_type' => 'other', 'title' => 'Leave on Friday'])->json('data');

    actAs($this->ws, $this->juloStaff);
    api('GET', "approvals/{$request['id']}")->assertNotFound();
    api('POST', "approvals/{$request['id']}/decide", ['decision' => 'approve'])->assertNotFound();
    expect(api('GET', 'approvals?show=all')->json('data'))->toBe([]);
    api('POST', 'approvals', ['company_id' => $this->ekasi, 'subject_type' => 'other', 'title' => 'X'])->assertForbidden();

    // Another workspace can't see it at all, even by raw SQL under its own context.
    $other = Workspace::create('Other Group');
    $other->within(fn () => expect(DB::table('approval_requests')->count())->toBe(0));

    // Sipho can't approve his own request; Lerato (company owner) is asked instead.
    api('GET', 'approvals')->assertOk();
    actAs($this->ws, $this->sipho);
    api('POST', "approvals/{$request['id']}/decide", ['decision' => 'approve'])->assertStatus(409);
    api('POST', "approvals/{$request['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
});

it('asks the group owner once when they stand in for a company owner who asked', function (): void {
    groupQuoteRule();

    // Lerato (the company owner) asks, so the company-owner step falls back to Muzi,
    // who is also the group owner at step 2: one answer from him settles both steps.
    actAs($this->ws, $this->ekasiOwner);
    $request = api('POST', 'approvals', [
        'company_id' => $this->ekasi, 'subject_type' => 'quote', 'title' => 'Quote Q-2001: hall access points', 'amount' => 185_000_00,
    ])->assertCreated()->json('data');
    expect(api('GET', 'approvals')->json('waiting_count'))->toBe(0);

    actAs($this->ws, $this->muzi);
    expect(api('GET', 'approvals')->json('waiting_count'))->toBe(1);
    api('POST', "approvals/{$request['id']}/decide", ['decision' => 'approve'])->assertOk()->assertJsonPath('data.status', 'approved');
    $done = api('GET', "approvals/{$request['id']}")->json('data');
    expect($done['steps'][1]['people'][0])->toMatchArray(['name' => 'Muzi', 'status' => 'approved'])
        ->and(api('GET', 'approvals')->json('waiting_count'))->toBe(0);
    Notification::assertSentToTimes($this->muzi, ApprovalNeeded::class, 1);
});

it('approves several at once, each checked on its own', function (): void {
    actAs($this->ws, $this->sipho);
    $a = api('POST', 'approvals', ['company_id' => $this->ekasi, 'subject_type' => 'other', 'title' => 'Leave on Friday'])->json('data.id');
    $b = api('POST', 'approvals', ['company_id' => $this->ekasi, 'subject_type' => 'other', 'title' => 'New drill'])->json('data.id');

    // Sipho can't approve his own: each comes back refused, nothing changes.
    expect(collect(api('POST', 'approvals/decide-many', ['ids' => [$a, $b]])->assertOk()->json('data'))->pluck('ok')->all())->toBe([false, false]);

    actAs($this->ws, $this->ekasiOwner);
    $stranger = '01900000-0000-7000-8000-000000000000'; // not an approval anyone here can see
    $result = api('POST', 'approvals/decide-many', ['ids' => [$a, $b, $stranger]])->assertOk()->json('data');
    expect(array_column($result, 'ok'))->toBe([true, true, false]);
    expect(api('GET', "approvals/{$a}")->json('data.status'))->toBe('approved');

    api('POST', 'approvals/decide-many', ['ids' => []])->assertUnprocessable();
    api('POST', 'approvals/decide-many', ['ids' => array_fill(0, 51, $a)])->assertUnprocessable();
});

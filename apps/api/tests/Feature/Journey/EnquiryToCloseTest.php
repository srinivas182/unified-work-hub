<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Milestone M2: the full journey, across companies, through the real API.
 * A client's WhatsApp becomes a job at Ekasi; the work is planned, quoted and
 * approved by Muzi on WhatsApp; it runs late and escalates; it is done and the
 * client is told; Julocode's part runs alongside; dashboards and search agree.
 */
beforeEach(function (): void {
    Notification::fake();
    config(['uwh.inbox.whatsapp.app_secret' => 'meta-app-secret']);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->muzi = $this->ws->owner;
    $this->muzi->forceFill(['name' => 'Muzi', 'phone' => '+27820000001', 'phone_verified_at' => now()])->save();
    $this->lerato = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->supervisor = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->dev = $this->ws->addMember('staff', 'Julocode');
    $this->sent = [];
    Http::fake(function (Request $r) {
        $url = $r->url();

        return match (true) {
            str_contains($url, '/1234567890?') => Http::response(['display_phone_number' => '+27 82 555 0101', 'verified_name' => 'Ekasi iT']),
            str_ends_with($url, '/subscribed_apps') => Http::response(['success' => true]),
            str_contains($url, '/9876543210/message_templates') => Http::response(['data' => [
                ['name' => 'job_update', 'language' => 'en', 'category' => 'UTILITY', 'components' => [['type' => 'BODY', 'text' => 'Hi! Your job {{1}} is now: {{2}}.']]],
            ]]),
            str_ends_with($url, '/1234567890/messages') => (function () use ($r) {
                $this->sent[] = $r->data();

                return Http::response(['messages' => [['id' => 'wamid.OUT'.count($this->sent)]]]);
            })(),
            default => Http::response([], 500),
        };
    });
});

function journeyWebhook(array $message): TestResponse
{
    $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '9876543210', 'changes' => [['field' => 'messages', 'value' => [
        'messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '27825550101', 'phone_number_id' => '1234567890'],
        'contacts' => [['profile' => ['name' => 'Thandi Mokoena'], 'wa_id' => $message['from']]], 'messages' => [$message],
    ]]]]]], JSON_THROW_ON_ERROR);

    return test()->call('POST', test()->ws->url('whatsapp/webhook'), [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'meta-app-secret'),
    ], $body);
}

it('runs enquiry to close across companies, end to end', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00', 'Africa/Johannesburg'));

    // Set-up by the owners: a WhatsApp number with job updates, a group approval limit, a time target.
    actAs($this->ws, $this->muzi);
    $box = api('POST', 'inbox/mailboxes/whatsapp', ['company_id' => $this->ekasi, 'name' => 'Ekasi WhatsApp', 'phone_number_id' => '1234567890', 'account_id' => '9876543210', 'access_token' => 'EAAG-system-user-token-0123456789'])->assertCreated()->json('data');
    api('PUT', "inbox/mailboxes/{$box['id']}/job-updates", ['job_updates' => ['template' => 'job_update', 'language' => 'en', 'when' => 'done']])->assertOk();
    api('POST', 'approval-rules', ['name' => 'Big quotes', 'subject_type' => 'quote', 'min_amount' => 100_000_00, 'steps' => [
        ['name' => 'Company owner', 'approvers' => [['kind' => 'role', 'role' => 'company_owner']]],
        ['name' => 'Group owner', 'approvers' => [['kind' => 'role', 'role' => 'group_owner']]],
    ]])->assertCreated();
    api('POST', 'time-targets/rules', ['name' => 'Urgent', 'priority' => 'urgent', 'resolve_minutes' => 480, 'remind_at' => 50, 'warn_at' => 75])->assertCreated();

    // 1. The enquiry arrives on WhatsApp and becomes an urgent job, given to the technician.
    journeyWebhook(['from' => '27821234567', 'id' => 'wamid.E1', 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'Our whole office Wi-Fi is down, and the booking app crashes too']])->assertOk();
    actAs($this->ws, $this->supervisor);
    $conversation = api('GET', 'inbox/conversations')->json('data.0.id');
    $job = api('POST', "inbox/conversations/{$conversation}/job")->assertCreated()->json('data');
    api('PATCH', "jobs/{$job['id']}", ['priority' => 'urgent', 'owner_id' => $this->tech->id])->assertOk();

    // 2. Julocode takes the app part as its own linked job.
    actAs($this->ws, $this->muzi);
    $appJob = api('POST', 'jobs', ['company_id' => $this->julocode, 'title' => 'Booking app crash (from '.$job['reference'].')', 'owner_id' => $this->dev->id])->assertCreated()->json('data');

    // 3. A site visit is booked and a quote goes for approval; Muzi approves on WhatsApp.
    actAs($this->ws, $this->supervisor);
    $start = now()->addHours(2);
    api('POST', 'calendar/events', ['kind' => 'site_visit', 'job_id' => $job['id'], 'starts_at' => $start->toIso8601String(), 'ends_at' => $start->copy()->addHour()->toIso8601String(), 'attendees' => [$this->tech->id]])->assertCreated();
    $approval = api('POST', 'approvals', ['company_id' => $this->ekasi, 'subject_type' => 'quote', 'title' => 'Quote: new access points', 'amount' => 185_000_00, 'job_id' => $job['id']])->assertCreated()->json('data');
    actAs($this->ws, $this->lerato);
    api('POST', "approvals/{$approval['id']}/decide", ['decision' => 'approve'])->assertOk();
    $payload = collect($this->sent)->firstWhere('type', 'template')['template']['components'][1]['parameters'][0]['payload'];
    journeyWebhook(['from' => '27820000001', 'id' => 'wamid.A1', 'timestamp' => (string) time(), 'type' => 'button', 'button' => ['text' => 'Approve', 'payload' => $payload]])->assertOk();
    actAs($this->ws, $this->supervisor);
    expect(api('GET', "approvals/{$approval['id']}")->json('data.status'))->toBe('approved');

    // 4. Work starts but runs past its 8-hour time target: it escalates on its own.
    actAs($this->ws, $this->tech);
    api('PATCH', "jobs/{$job['id']}", ['status' => 'in-progress'])->assertOk();
    $this->travelTo(CarbonImmutable::parse('2027-03-02 08:05', 'Africa/Johannesburg'));
    $this->artisan('targets:check')->assertSuccessful();
    actAs($this->ws, $this->supervisor);
    expect(collect(api('GET', "jobs/{$job['id']}")->json('data.activity'))->pluck('type'))->toContain('time_target_escalated');

    // 5. The dashboards agree: the group owner sees the late job at Ekasi and Julocode's open job.
    actAs($this->ws, $this->muzi);
    $group = api('GET', 'dashboard?view=group')->json();
    expect(collect($group['companies_table'])->firstWhere('name', 'Ekasi iT Solutions'))->toMatchArray(['open' => 1, 'late' => 1])
        ->and(collect($group['companies_table'])->firstWhere('name', 'Julocode')['open'])->toBe(1)
        ->and($group['late'][0]['reference'])->toBe($job['reference']);
    expect(collect(api('GET', 'search?q=booking app')->json('jobs'))->pluck('id'))->toContain($appJob['id']);

    // 6. Done: the client is told on WhatsApp, and the record shows the whole story.
    actAs($this->ws, $this->tech);
    api('PATCH', "jobs/{$job['id']}", ['status' => 'done'])->assertOk();
    $update = collect($this->sent)->filter(fn (array $m): bool => ($m['template']['name'] ?? null) === 'job_update')->last();
    expect($update['to'])->toBe('27821234567')->and($update['template']['components'][0]['parameters'][0]['text'])->toBe($job['reference']);
    expect(api('GET', "jobs/{$job['id']}/time-targets")->json('data.0.stage'))->toBe('missed');
    expect(collect(api('GET', "jobs/{$job['id']}")->json('data.activity'))->pluck('type')->all())
        ->toContain('visit_booked', 'approval_requested', 'approval_approved', 'time_target_escalated');

    // Julocode's developer never sees Ekasi's job.
    actAs($this->ws, $this->dev);
    api('GET', "jobs/{$job['id']}")->assertNotFound();
});

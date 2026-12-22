<?php

declare(strict_types=1);

require_once __DIR__.'/../Inbox/helpers.php';

use App\Modules\Routing\Notifications\RequestsToSort;
use App\Modules\Work\Notifications\WorkOrderUpdate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

/*
 * Sprint 16 (ADR-0031): every request finds the right company and person.
 * Done when: "App and Wi-Fi" is split between Julocode and Ekasi
 * automatically; Julocode sends Ekasi a work order.
 */
beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->muzi = $this->ws->owner;
    $this->tech1 = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->tech2 = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->ekasiLead = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->dev = $this->ws->addMember('staff', 'Julocode');
    $this->juloLead = $this->ws->addMember('supervisor', 'Julocode');

    actAs($this->ws, $this->muzi);
    $this->groupBox = api('POST', 'inbox/mailboxes', ['company_id' => null, 'name' => 'Gatsheni'])->assertCreated()->json('data');
    api('POST', 'routing/rules', ['name' => 'Apps and websites', 'words' => ['app', 'website'], 'targets' => [
        ['company_id' => $this->julocode, 'assign' => ['strategy' => 'workload', 'role' => 'staff']],
    ]])->assertCreated();
    api('POST', 'routing/rules', ['name' => 'Networks', 'words' => ['wi-fi', 'wifi', 'printer'], 'targets' => [
        ['company_id' => $this->ekasi, 'assign' => ['strategy' => 'turns', 'role' => 'staff']],
    ]])->assertCreated();
});

function routedMail(array $o): void
{
    fromEdge(test()->groupBox['address'], mimeEmail($o))->assertStatus(202);
}

it('splits "App and Wi-Fi" between Julocode and Ekasi, and Julocode sends Ekasi a work order', function (): void {
    routedMail(['from' => 'Principal Dlamini <principal@school.co.za>', 'subject' => 'New school app and Wi-Fi', 'text' => 'We need a booking app for parents and Wi-Fi in the new hall.']);

    actAs($this->ws, $this->muzi);
    $done = api('GET', 'routing/requests?status=done')->assertOk()->json('data');
    expect($done)->toHaveCount(1)
        ->and($done[0]['status'])->toBe('split')
        ->and($done[0]['reason'])->toContain('Mentions “app” → Julocode')->toContain('mentions “wi-fi” → Ekasi iT Solutions')
        ->and(collect($done[0]['jobs'])->pluck('company')->sort()->values()->all())->toBe(['Ekasi iT Solutions', 'Julocode']);

    // Julocode's developer has the app job and sees Ekasi's part, without being able to open it.
    actAs($this->ws, $this->dev);
    $appJob = api('GET', 'jobs')->assertOk()->json('data.0');
    expect($appJob['owner']['id'])->toBe($this->dev->id);
    $links = api('GET', "jobs/{$appJob['id']}/links")->assertOk()->json('data');
    expect($links)->toHaveCount(1)
        ->and($links[0])->toMatchArray(['kind' => 'split', 'company' => 'Ekasi iT Solutions', 'status' => 'To do', 'url' => null]);

    // Julocode asks Ekasi to set up the server for the app.
    actAs($this->ws, $this->juloLead);
    $order = api('POST', "jobs/{$appJob['id']}/work-orders", ['company_id' => $this->ekasi, 'title' => 'Host the booking app', 'details' => 'Small VM, nightly backups.'])->assertCreated()->json('data');
    Notification::assertSentTo($this->ekasiLead, WorkOrderUpdate::class, fn (WorkOrderUpdate $n): bool => $n->subject === 'New work order from Julocode');

    actAs($this->ws, $this->ekasiLead);
    $orderPage = api('GET', "jobs/{$order['id']}")->assertOk()->json('data');
    expect($orderPage['source']['label'])->toBe("Work order from Julocode ({$appJob['reference']})");
    api('PATCH', "jobs/{$order['id']}", ['status' => 'done'])->assertOk();

    actAs($this->ws, $this->dev);
    $links = collect(api('GET', "jobs/{$appJob['id']}/links")->json('data'))->keyBy('kind');
    expect($links['work_order'])->toMatchArray(['direction' => 'out', 'reference' => $order['reference'], 'status_category' => 'done']);
    $activity = collect(api('GET', "jobs/{$appJob['id']}")->json('data.activity'))->pluck('type');
    expect($activity)->toContain('work_order_sent')->toContain('work_order_done');
    Notification::assertSentTo($this->dev, WorkOrderUpdate::class, fn (WorkOrderUpdate $n): bool => str_starts_with($n->subject, 'Work order done'));

    // Ekasi's job can't be opened by Julocode's staff.
    api('GET', "jobs/{$order['id']}")->assertNotFound();
});

it('sends a one-company request to that company, its inbox and the next person in turn', function (): void {
    routedMail(['subject' => 'Printer offline', 'text' => 'The printer at reception is offline.', 'id' => 'p1@client.co.za']);
    routedMail(['from' => 'Sipho <sipho@client.co.za>', 'subject' => 'Wifi slow', 'text' => 'Our wifi is very slow today.']);

    actAs($this->ws, $this->ekasiLead);
    $jobs = collect(api('GET', 'jobs')->json('data'));
    expect($jobs)->toHaveCount(2)
        ->and($jobs->pluck('owner.id')->sort()->values()->all())->toBe(collect([$this->tech1->id, $this->tech2->id])->sort()->values()->all());

    // The conversation moved to Ekasi's inbox, and a reply in the same thread stays in it.
    $conversations = api('GET', "inbox/conversations?company_id={$this->ekasi}")->json('data');
    expect($conversations)->toHaveCount(2);
    routedMail(['subject' => 'Re: Printer offline', 'text' => 'Still offline.', 'in_reply_to' => 'p1@client.co.za']);
    $conversation = collect(api('GET', "inbox/conversations?company_id={$this->ekasi}")->json('data'))->firstWhere('subject', 'Printer offline');
    expect($conversation['message_count'])->toBe(2);

    actAs($this->ws, $this->dev);
    expect(api('GET', 'jobs')->json('data'))->toBe([]);
});

it('puts requests nobody can place in triage with a time limit, escalates them, and learns the client', function (): void {
    routedMail(['from' => 'Thandi <thandi@client.co.za>', 'subject' => 'Quote please', 'text' => 'Can you send us a quote for next month?']);

    actAs($this->ws, $this->ekasiLead);
    api('GET', 'routing/requests')->assertForbidden();

    actAs($this->ws, $this->muzi);
    $waiting = api('GET', 'routing/requests')->assertOk()->json();
    expect($waiting['waiting'])->toBe(1)
        ->and($waiting['data'][0])->toMatchArray(['status' => 'triage', 'reason' => 'Not sure: no rule or known client matched.', 'late' => false])
        ->and($waiting['data'][0]['conversation']['contact'])->toBe('Thandi');
    Notification::assertSentTo($this->muzi, RequestsToSort::class, fn (RequestsToSort $n): bool => ! $n->late);

    // An hour of working time later it escalates, once.
    $this->travel(61)->minutes();
    $this->artisan('routing:chase')->assertSuccessful();
    Notification::assertSentTo($this->muzi, RequestsToSort::class, fn (RequestsToSort $n): bool => $n->late);
    expect(api('GET', 'routing/requests')->json('data.0'))->toMatchArray(['late' => true, 'escalated' => true]);

    // Muzi sends it to Ekasi and remembers Thandi as Ekasi's client.
    $id = $waiting['data'][0]['id'];
    $sorted = api('POST', "routing/requests/{$id}/sort", ['company_ids' => [$this->ekasi], 'remember_client' => true])->assertOk()->json('data');
    expect($sorted['status'])->toBe('sorted')->and($sorted['jobs'][0]['company'])->toBe('Ekasi iT Solutions')->and($sorted['decided_by'])->toBe($this->muzi->name);
    api('POST', "routing/requests/{$id}/sort", ['company_ids' => [$this->julocode]])->assertStatus(409);

    actAs($this->ws, $this->dev);
    expect(api('GET', 'clients?q=thandi@client.co.za')->assertOk()->json('data.0'))->toMatchArray(['name' => 'Thandi', 'home_company_id' => $this->ekasi]);

    // Next time Thandi writes, she goes straight to Ekasi as a known client.
    routedMail(['from' => 'Thandi <thandi@client.co.za>', 'subject' => 'Another thing', 'text' => 'Can someone call me?']);
    actAs($this->ws, $this->muzi);
    expect(api('GET', 'routing/requests?status=done')->json('data.0'))->toMatchArray(['status' => 'routed'])
        ->and(api('GET', 'routing/requests?status=done')->json('data.0.reason'))->toContain('Known client Thandi → Ekasi iT Solutions');
});

it('holds every request for a person to check when the group switches automatic routing off', function (): void {
    api('PUT', 'routing/settings', ['auto_route' => false, 'known_clients_first' => true, 'triage_minutes' => 30])->assertOk();
    routedMail(['subject' => 'Website down', 'text' => 'Our website is down.']);

    $request = api('GET', 'routing/requests')->json('data.0');
    expect($request['status'])->toBe('triage')
        ->and($request['suggested'][0]['name'])->toBe('Julocode')
        ->and($request['reason'])->toStartWith('Suggested: ');
    expect(api('POST', 'routing/test', ['text' => 'The website and the wifi are down'])->json('data'))
        ->toMatchArray(['outcome' => 'triage', 'companies' => [$this->julocode, $this->ekasi]]);
});

it('only lets group admins change routing, and checks rules make sense', function (): void {
    actAs($this->ws, $this->ekasiLead);
    api('GET', 'routing/rules')->assertForbidden();
    api('POST', 'routing/rules', ['name' => 'Mine', 'words' => ['x'], 'targets' => [['company_id' => $this->ekasi, 'assign' => ['strategy' => 'none']]]])->assertForbidden();

    actAs($this->ws, $this->muzi);
    api('POST', 'routing/rules', ['name' => 'Everything', 'targets' => [['company_id' => $this->ekasi, 'assign' => ['strategy' => 'none']]]])
        ->assertStatus(422)->assertJsonPath('errors.words.0', 'Add words to look for, or choose a channel or mailbox, so the rule doesn’t catch everything.');
    api('POST', 'routing/rules', ['name' => 'By skill', 'words' => ['cctv'], 'targets' => [['company_id' => $this->ekasi, 'assign' => ['strategy' => 'skill']]]])
        ->assertStatus(422)->assertJsonPath('errors', ['targets.0.assign.skill' => ['Say which skill.']]);
    expect(api('GET', 'routing/rules')->json('data'))->toHaveCount(2);
});

it('gives work by skill', function (): void {
    actAs($this->ws, $this->ekasiLead);
    api('PUT', "companies/{$this->ekasi}/skills/{$this->tech2->id}", ['skills' => ['CCTV', 'fibre']])->assertNoContent();
    expect(collect(api('GET', "companies/{$this->ekasi}/skills")->json('data'))->firstWhere('id', $this->tech2->id)['skills'])->toBe(['cctv', 'fibre']);
    api('PUT', "companies/{$this->julocode}/skills/{$this->dev->id}", ['skills' => ['react']])->assertForbidden();

    actAs($this->ws, $this->muzi);
    api('POST', 'routing/rules', ['name' => 'Cameras', 'words' => ['cctv', 'camera'], 'position' => 0, 'targets' => [['company_id' => $this->ekasi, 'assign' => ['strategy' => 'skill', 'skill' => 'cctv']]]])->assertCreated();
    routedMail(['subject' => 'Camera broken', 'text' => 'The CCTV camera at the gate is broken.']);

    actAs($this->ws, $this->ekasiLead);
    expect(api('GET', 'jobs')->json('data.0.owner.id'))->toBe($this->tech2->id);
});

it('moves a job to another company with its full history', function (): void {
    routedMail(['from' => 'Thandi <thandi@client.co.za>', 'subject' => 'App crashes', 'text' => 'The app crashes. Actually I think it is the wifi.']);
    actAs($this->ws, $this->muzi);
    api('PUT', 'routing/settings', ['auto_route' => true, 'known_clients_first' => true, 'triage_minutes' => 60])->assertOk();

    actAs($this->ws, $this->juloLead);
    $job = collect(api('GET', 'jobs')->json('data'))->firstWhere('title', 'App crashes');
    api('POST', "jobs/{$job['id']}/comments", ['body' => 'Looked at the logs: it is the network.'])->assertCreated();
    api('POST', "jobs/{$job['id']}/transfer", ['company_id' => $this->julocode, 'reason' => 'x'])->assertStatus(422);
    actAs($this->ws, $this->dev);
    api('POST', "jobs/{$job['id']}/transfer", ['company_id' => $this->ekasi, 'reason' => 'Network, not the app'])->assertForbidden();

    actAs($this->ws, $this->juloLead);
    api('POST', "jobs/{$job['id']}/transfer", ['company_id' => $this->ekasi, 'owner_id' => $this->dev->id, 'reason' => 'Network, not the app'])
        ->assertStatus(422)->assertJsonPath('errors.owner_id.0', 'Choose someone who works in that company.');
    api('POST', "jobs/{$job['id']}/transfer", ['company_id' => $this->ekasi, 'owner_id' => $this->tech1->id, 'reason' => 'Network, not the app'])->assertOk();
    api('GET', "jobs/{$job['id']}")->assertNotFound();
    Notification::assertSentTo($this->tech1, WorkOrderUpdate::class);

    actAs($this->ws, $this->tech1);
    $page = api('GET', "jobs/{$job['id']}")->assertOk()->json('data');
    expect($page['company_id'])->toBe($this->ekasi)
        ->and($page['reference'])->toStartWith('EKA-')
        ->and($page['owner']['id'])->toBe($this->tech1->id)
        ->and(collect($page['comments'])->pluck('body'))->toContain('Looked at the logs: it is the network.')
        ->and(collect($page['activity'])->firstWhere('type', 'transferred')['data'])->toMatchArray(['from' => 'Julocode', 'to' => 'Ekasi iT Solutions', 'reason' => 'Network, not the app', 'was' => $job['reference']]);
    // The email it came from now points at the job in its new company.
    $conversation = collect(api('GET', "inbox/conversations?company_id={$this->julocode}")->json('data'))->firstWhere('subject', 'App crashes');
    actAs($this->ws, $this->muzi);
    $conversation ??= collect(api('GET', 'inbox/conversations')->json('data'))->firstWhere('subject', 'App crashes');
    expect(api('GET', "inbox/conversations/{$conversation['id']}")->json('data.job.id'))->toBe($job['id']);
});

it('keeps one shared client list that only the right people change', function (): void {
    actAs($this->ws, $this->ekasiLead);
    $client = api('POST', 'clients', ['name' => 'Soweto Primary', 'emails' => ['Office@SowetoPrimary.co.za'], 'phones' => ['082 123 4567'], 'home_company_id' => $this->ekasi])->assertCreated()->json('data');
    expect($client)->toMatchArray(['emails' => ['office@sowetoprimary.co.za'], 'phones' => ['+27821234567'], 'company_ids' => [$this->ekasi]]);
    api('POST', 'clients', ['name' => 'Copy', 'phones' => ['+27 82 123 4567'], 'home_company_id' => $this->ekasi])
        ->assertStatus(422)->assertJsonPath('errors.phones.0', '+27821234567 is already on Soweto Primary.');
    api('PUT', "clients/{$client['id']}", ['name' => 'Soweto Primary', 'home_company_id' => $this->julocode])->assertForbidden();

    actAs($this->ws, $this->dev);
    expect(api('GET', 'clients?q=soweto')->json('data.0.name'))->toBe('Soweto Primary');
    api('POST', 'clients', ['name' => 'Mine', 'home_company_id' => $this->julocode])->assertForbidden();

    actAs($this->ws, $this->muzi);
    api('PUT', "clients/{$client['id']}", ['name' => 'Soweto Primary School', 'emails' => ['office@sowetoprimary.co.za'], 'home_company_id' => $this->ekasi, 'company_ids' => [$this->julocode]])->assertOk()
        ->assertJsonPath('data.company_ids', [$this->julocode, $this->ekasi]);
    api('DELETE', "clients/{$client['id']}")->assertNoContent();
});

it('keeps routing, clients and links inside their own group', function (): void {
    routedMail(['subject' => 'Wifi down', 'text' => 'wifi down']);
    actAs($this->ws, $this->muzi);
    $client = api('POST', 'clients', ['name' => 'Soweto Primary', 'home_company_id' => $this->ekasi])->json('data');
    $request = api('GET', 'routing/requests?status=done')->json('data.0');
    $rule = api('GET', 'routing/rules')->json('data.0');
    $jobId = $request['jobs'][0]['id'];

    $other = Workspace::create('Other Holdings', ['Other Co']);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    expect(api('GET', 'clients')->json('data'))->toBe([])
        ->and(api('GET', 'routing/rules')->json('data'))->toBe([])
        ->and(api('GET', 'routing/requests?status=done')->json('data'))->toBe([]);
    api('PUT', "clients/{$client['id']}", ['name' => 'Taken', 'home_company_id' => null])->assertNotFound();
    api('PUT', "routing/rules/{$rule['id']}", ['name' => 'Taken', 'words' => ['x'], 'targets' => [['company_id' => $this->ekasi, 'assign' => ['strategy' => 'none']]]])->assertNotFound();
    api('POST', "routing/requests/{$request['id']}/dismiss")->assertNotFound();
    api('GET', "jobs/{$jobId}/links")->assertNotFound();
});

it('lists routed requests with the same number of queries however many there are', function (): void {
    $count = function (): int {
        actAs($this->ws, $this->muzi);
        DB::flushQueryLog();
        DB::enableQueryLog();
        api('GET', 'routing/requests?status=done')->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    routedMail(['subject' => 'App and Wi-Fi 0', 'text' => 'A new app and wifi please.', 'id' => 'q0@client.co.za']);
    $count();
    $small = $count();
    foreach (range(1, 8) as $i) {
        routedMail(['subject' => "App and Wi-Fi {$i}", 'text' => 'A new app and wifi please.', 'id' => "q{$i}@client.co.za"]);
    }
    expect(api('GET', 'routing/requests?status=done')->json('data'))->toHaveCount(9)
        ->and($count())->toBe($small);
});

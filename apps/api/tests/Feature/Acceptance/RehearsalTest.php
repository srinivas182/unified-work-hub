<?php

declare(strict_types=1);

require_once __DIR__.'/../Inbox/helpers.php';

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

/*
 * Sprint 19: a rehearsal of each company's main scenario on the acceptance
 * workspace, through the API, before Muzi walks it himself
 * (docs/delivery/acceptance/walkthrough-scripts.md). Enquiry to job to
 * approval to close, and the work between the two companies.
 */
beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00', 'Africa/Johannesburg'));
    expect(Artisan::call('uwh:acceptance-workspace', ['--owner-email' => 'muzi@gatsheni.example.invalid']))->toBe(0);
    preg_match('/\(group ([0-9a-f-]{36})\)/', Artisan::output(), $m);
    $this->people = User::query()->where('email', 'like', '%example.invalid')->get()->keyBy('name');
    foreach ($this->people as $person) {
        $person->forceFill(['password' => UserFactory::PASSWORD])->save();
    }
    $this->ws = Workspace::adopt($m[1], $this->people['Muzi']);
    $this->origin = 'http://'.$this->ws->host();
    actAs($this->ws, $this->people['Muzi']);
    $this->companies = collect(api('GET', 'companies')->json('data'))->pluck('id', 'name');
    $this->groupBox = collect(api('GET', 'inbox/mailboxes')->json('data'))->firstWhere('name', 'Gatsheni enquiries');
});

function as_(string $name): void
{
    actAs(test()->ws, test()->people[$name]);
}

it('walks Ekasi: enquiry to ticket, urgent, a big quote approved by Muzi, done and the client told', function (): void {
    // 1. Soweto Primary emails the group about Wi-Fi: it goes straight to Ekasi.
    fromEdge($this->groupBox['address'], mimeEmail(['from' => 'Soweto Primary <office@sowetoprimary.example.invalid>', 'subject' => 'Wi-Fi down in the hall', 'text' => 'The Wi-Fi in the school hall is down since this morning.']))->assertStatus(202);
    as_('Sipho Dube');
    $ticket = collect(api('GET', 'jobs')->json('data'))->firstWhere('title', 'Wi-Fi down in the hall');
    expect($ticket)->not->toBeNull()->and($ticket['owner'])->not->toBeNull();

    // 2. The supervisor makes it urgent; the time target starts.
    api('PATCH', "jobs/{$ticket['id']}", ['priority' => 'urgent'])->assertOk();
    expect(api('GET', "jobs/{$ticket['id']}/time-targets")->json('data'))->not->toBeEmpty();

    // 3. Lerato switches on "Big quotes need approval" after a test run.
    as_('Lerato Nkosi');
    $flow = collect(api('GET', 'workflows')->json('data'))->first(fn (array $w): bool => $w['name'] === 'Big quotes need approval' && $w['company_id'] === $this->companies['Ekasi iT Solutions']);
    api('POST', "workflows/{$flow['id']}/publish", ['notes' => 'Agreed in the walkthrough'])->assertOk();

    // 4. A project for the hall's new access points, quoted at R185 000.
    $types = collect(api('GET', "companies/{$this->companies['Ekasi iT Solutions']}/job-types")->json('data'))->keyBy('name');
    $project = api('POST', 'jobs', ['company_id' => $this->companies['Ekasi iT Solutions'], 'title' => 'New access points for the hall', 'job_type_id' => $types['Project']['id'], 'custom_fields' => ['quote_amount' => 18500000, 'site' => 'Soweto Primary']])
        ->assertCreated()->json('data');
    api('PATCH', "jobs/{$project['id']}", ['status' => 'quoted'])->assertOk();

    // 5. Lerato asked, so she can't approve her own quote: Muzi stands in for the company
    //    owner and is also Gatsheni's limit, so one answer from him settles both steps.
    expect(api('GET', 'approvals')->json('data'))->toBe([]);
    $approval = api('GET', 'approvals?show=all')->json('data.0');
    expect($approval)->toMatchArray(['amount' => 18500000, 'subject_type' => 'quote', 'step_name' => 'Company owner', 'steps_total' => 2]);
    as_('Muzi');
    expect(api('GET', 'approvals')->json('data.0.id'))->toBe($approval['id']);
    api('POST', "approvals/{$approval['id']}/decide", ['decision' => 'approve'])->assertOk()->assertJsonPath('data.status', 'approved');
    expect(collect(api('GET', "jobs/{$project['id']}/workflow-runs")->json('data.0.steps'))->pluck('step_id')->all())->toContain('tell-client');

    // 6. The technician finishes the ticket.
    as_('Sipho Dube');
    api('PATCH', "jobs/{$ticket['id']}", ['status' => 'done'])->assertOk();
    $page = api('GET', "jobs/{$ticket['id']}")->json('data');
    expect($page['status_category'])->toBe('done');

    // 7. Muzi sees it on the group dashboard and raises an idea from the walkthrough.
    as_('Muzi');
    api('GET', 'dashboard?view=group')->assertOk();
    api('POST', 'feedback', ['kind' => 'idea', 'title' => 'Show the school name on the ticket card', 'page' => '/jobs'])->assertCreated();
});

it('walks Julocode: a request for an app, a work order to Ekasi for hosting, done and reported back', function (): void {
    fromEdge($this->groupBox['address'], mimeEmail(['from' => 'Vilakazi Logistics <it@vilakazi.example.invalid>', 'subject' => 'Driver app', 'text' => 'We want a mobile app for our drivers to log deliveries.']))->assertStatus(202);
    as_('Kagiso Molefe');
    $app = collect(api('GET', 'jobs')->json('data'))->firstWhere('title', 'Driver app');
    expect($app)->not->toBeNull();

    $order = api('POST', "jobs/{$app['id']}/work-orders", ['company_id' => $this->companies['Ekasi iT Solutions'], 'title' => 'Host the driver app', 'details' => 'Small VM, nightly backups.'])->assertCreated()->json('data');

    as_('Sipho Dube');
    api('PATCH', "jobs/{$order['id']}", ['status' => 'done'])->assertOk();

    as_('Kagiso Molefe');
    $links = collect(api('GET', "jobs/{$app['id']}/links")->json('data'));
    expect($links->firstWhere('kind', 'work_order'))->toMatchArray(['status_category' => 'done', 'company' => 'Ekasi iT Solutions']);
});

it('walks the group: a request for both companies splits, and one nobody can place is sorted by Muzi', function (): void {
    fromEdge($this->groupBox['address'], mimeEmail(['subject' => 'App and Wi-Fi for the new campus', 'text' => 'We need a booking app and Wi-Fi at the new campus.']))->assertStatus(202);
    fromEdge($this->groupBox['address'], mimeEmail(['from' => 'New Client <hello@newclient.example.invalid>', 'subject' => 'Can you help?', 'text' => 'Please call me about a project.']))->assertStatus(202);

    as_('Muzi');
    $done = api('GET', 'routing/requests?status=done')->json('data');
    expect(collect($done)->firstWhere('status', 'split')['jobs'])->toHaveCount(2);
    $waiting = api('GET', 'routing/requests')->json('data.0');
    api('POST', "routing/requests/{$waiting['id']}/sort", ['company_ids' => [$this->companies['Julocode']], 'remember_client' => true])->assertOk();
    expect(api('GET', 'clients?q=hello@newclient.example.invalid')->json('data.0.home_company_id'))->toBe($this->companies['Julocode']);
});

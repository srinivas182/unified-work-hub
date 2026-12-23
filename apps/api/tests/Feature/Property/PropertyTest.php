<?php

declare(strict_types=1);

use App\Modules\Property\Models\LeaseDue;
use App\Modules\Property\Notifications\LeaseComing;
use App\Modules\Property\Notifications\OwnerApprovalAsked;
use App\Modules\Property\Notifications\RepairUpdate;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Sprint 28A (ADR-0070): units and leases with reminders; a tenant's repair
 * goes contractor → quote → owner approval over the limit → fixed with a photo
 * → ticket fixed, with no phone call; inspections done on a phone (also
 * offline), compared side by side and signed by both.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Storage::fake('local');
    Carbon::setTestNow(Carbon::parse('2027-02-01 09:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekhaya Rentals', 'Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->co = $this->ws->companyId('Ekhaya Rentals');
    $this->owner = $this->ws->addMember('company_owner', 'Ekhaya Rentals');
    $this->manager = $this->ws->addMember('supervisor', 'Ekhaya Rentals');
    $this->inspector = $this->ws->addMember('staff', 'Ekhaya Rentals');
    $this->other = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    actAs($this->ws, $this->owner);
    api('PUT', "companies/{$this->co}/modules/property", ['on' => true])->assertOk();
    actAs($this->ws, $this->manager);
    $this->unit = api('POST', 'property/units', ['company_id' => $this->co, 'building' => 'Sunset Court', 'label' => 'Unit 4', 'address' => '12 Florida Road, Durban',
        'owner_name' => 'Mr Pillay', 'owner_phone' => '083 444 1212', 'owner_email' => 'pillay@example.invalid', 'approval_limit_minor' => 250_000])->assertCreated()->json('data');
    $this->lease = api('POST', "property/units/{$this->unit['id']}/leases", ['tenant_name' => 'Zanele Dube', 'tenant_phone' => '072 111 2233',
        'starts_on' => '2026-06-01', 'ends_on' => '2027-05-31', 'rent_minor' => 850_000, 'deposit_minor' => 1_700_000, 'escalation_bp' => 800])->assertCreated()->json('data');
});

afterEach(fn () => Carbon::setTestNow());

function propertyPost(string $path, array $data): TestResponse
{
    return test()->post(test()->ws->url($path), $data, ['Origin' => test()->origin, 'Accept' => 'application/json']);
}

it('lists units with the lease and reminds managers before renewal and move-out', function (): void {
    expect($this->lease)->toMatchArray(['tenant_phone' => '+27721112233', 'rent_now_minor' => 850_000, 'days_left' => 119])
        ->and($this->lease['next_reminder'])->toBe(['kind' => 'renewal', 'on' => '2027-03-02']);
    $list = api('GET', 'property/units?q=zanele')->assertOk()->json('data');
    expect($list['units'])->toHaveCount(1)->and($list['units'][0])->toMatchArray(['name' => 'Unit 4, Sunset Court', 'open_repairs' => 0, 'ending_soon' => false])
        ->and($list['units'][0]['lease']['tenant_name'])->toBe('Zanele Dube');
    api('POST', "property/units/{$this->unit['id']}/leases", ['tenant_name' => 'Someone Else', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'rent_minor' => 1])
        ->assertStatus(409);
    api('POST', "property/units/{$this->unit['id']}/leases", ['tenant_name' => 'X', 'starts_on' => '2027-06-01', 'ends_on' => '2027-05-01', 'rent_minor' => 1])->assertUnprocessable();

    // 90 days before the end: renewal; the scheduler sends it once.
    Carbon::setTestNow(Carbon::parse('2027-03-02 08:00', 'Africa/Johannesburg'));
    expect(LeaseDue::query()->value('remind_on'))->toBe('2027-03-02');
    Artisan::call('property:lease-reminders');
    Artisan::call('property:lease-reminders');
    Notification::assertSentTo($this->manager, LeaseComing::class, fn (LeaseComing $n): bool => $n->kind === 'renewal' && str_contains($n->sentence(), 'ends in 90 days'));
    Notification::assertSentToTimes($this->manager, LeaseComing::class, 1);

    // 14 days before: send the ingoing report to the tenant; 7 days: book the joint outgoing inspection.
    Carbon::setTestNow(Carbon::parse('2027-05-24 08:00', 'Africa/Johannesburg'));
    Artisan::call('property:lease-reminders');
    Notification::assertSentTo($this->manager, LeaseComing::class, fn (LeaseComing $n): bool => $n->kind === 'outgoing' && str_contains($n->sentence(), 'Book the joint outgoing inspection'));
});

it('works out the escalated rent and reminds a month before it goes up', function (): void {
    $long = api('POST', 'property/units', ['company_id' => $this->co, 'label' => 'Shop 2', 'approval_limit_minor' => 0])->json('data');
    $lease = api('POST', "property/units/{$long['id']}/leases", ['tenant_name' => 'Spaza Plus', 'starts_on' => '2026-03-01', 'ends_on' => '2029-02-28',
        'rent_minor' => 1_000_000, 'escalation_bp' => 800])->json('data');
    expect($lease['next_reminder'])->toBe(['kind' => 'escalation', 'on' => '2027-02-01']); // its day (30 Jan) was before the lease was added: sent now
    Artisan::call('property:lease-reminders');
    Notification::assertSentTo($this->manager, LeaseComing::class, fn (LeaseComing $n): bool => $n->kind === 'escalation' && $n->newRentMinor === 1_080_000
        && str_contains($n->sentence(), 'R 10 800.00'));
    Carbon::setTestNow(Carbon::parse('2027-03-05 09:00', 'Africa/Johannesburg'));
    expect(api('GET', "property/units/{$long['id']}")->json('data.leases.0.rent_now_minor'))->toBe(1_080_000);
});

it('takes a tenant’s repair to a contractor, the owner approves over the limit with one tap, and the fix closes the ticket', function (): void {
    actAs($this->ws, $this->owner);
    api('POST', 'desk/setup', ['company_id' => $this->co])->assertOk();
    actAs($this->ws, $this->manager);
    $ticket = api('POST', 'desk/tickets', ['company_id' => $this->co, 'title' => 'Geyser leaking in Unit 4', 'requester_name' => 'Zanele Dube',
        'requester_email' => 'zanele@example.invalid', 'owner_id' => $this->manager->id])->assertCreated()->json('data.job_id');
    $job = api('POST', "desk/tickets/{$ticket}/job", ['owner_id' => $this->manager->id])->assertCreated()->json('data.ticket.work_job.id')
        ?? api('GET', "desk/tickets/{$ticket}")->json('data.ticket.work_job.id');
    expect($job)->toBeString();
    expect(api('GET', "jobs/{$job}/repair")->assertOk()->json('data'))->toMatchArray(['can_manage' => true, 'repair' => null]);

    $ask = api('POST', "jobs/{$job}/repair", ['unit_id' => $this->unit['id'], 'contractor_name' => 'Ndlovu Plumbing', 'contractor_phone' => '082 123 4567'])->assertOk()->json('data');
    expect($ask['message'])->toContain('please quote for')->toContain('Unit 4, Sunset Court')->toContain('/r/')
        ->and($ask['whatsapp'])->toStartWith('https://wa.me/27821234567?text=');
    $token = basename($ask['url']);

    // The contractor sees the job and the address, not the tenant, until it's approved.
    $page = api('GET', "repair-links/{$token}")->assertOk()->json('data');
    expect($page)->toMatchArray(['unit' => 'Unit 4, Sunset Court', 'address' => '12 Florida Road, Durban', 'status' => 'asked', 'tenant' => null]);
    api('POST', "repair-links/{$token}/fixed", ['photos' => [UploadedFile::fake()->image('done.jpg')]])->assertStatus(409);
    propertyPost("repair-links/{$token}/quote", ['amount_minor' => 480_000, 'note' => 'New 150 l geyser element and valve', 'photos' => [UploadedFile::fake()->image('geyser.jpg')]])
        ->assertOk()->assertJsonPath('data.status', 'waiting_owner');
    Notification::assertSentTo(new AnonymousNotifiable, OwnerApprovalAsked::class, function (OwnerApprovalAsked $n, array $channels, AnonymousNotifiable $to): bool {
        return $to->routes['mail'] === 'pillay@example.invalid' && $n->amount === 'R 4 800.00' && str_contains($n->url, '/o/');
    });
    Notification::assertSentTo($this->manager, RepairUpdate::class, fn (RepairUpdate $n): bool => str_contains($n->sentence, 'waiting for the owner'));

    $link = api('POST', 'property/repairs/'.api('GET', "jobs/{$job}/repair")->json('data.repair.id').'/owner-link')->assertOk()->json('data');
    expect($link['whatsapp'])->toStartWith('https://wa.me/27834441212?text=');
    $owner = basename($link['url']);
    expect(api('GET', "owner-links/{$owner}")->assertOk()->json('data'))->toMatchArray(['quote_minor' => 480_000, 'limit_minor' => 250_000, 'contractor' => 'Ndlovu Plumbing']);
    api('POST', "owner-links/{$owner}/decide", ['decision' => 'decline', 'name' => 'Raj Pillay'])->assertUnprocessable();
    api('POST', "owner-links/{$owner}/decide", ['decision' => 'approve', 'name' => 'Raj Pillay'])->assertOk()->assertJsonPath('data.status', 'approved');
    api('POST', "owner-links/{$owner}/decide", ['decision' => 'approve', 'name' => 'Raj Pillay'])->assertStatus(409);

    // Approved: now the contractor gets the tenant's contact details, and marks it fixed with a photo.
    expect(api('GET', "repair-links/{$token}")->json('data.tenant'))->toBe(['name' => 'Zanele Dube', 'phone' => '+27721112233']);
    api('POST', "repair-links/{$token}/fixed", ['note' => 'Done'])->assertUnprocessable();
    propertyPost("repair-links/{$token}/fixed", ['note' => 'Replaced and tested', 'photos' => [UploadedFile::fake()->image('after.jpg')]])->assertOk()->assertJsonPath('data.status', 'fixed');

    actAs($this->ws, $this->manager);
    $r = api('GET', "jobs/{$job}/repair")->json('data.repair');
    expect($r)->toMatchArray(['status' => 'fixed', 'approved_by' => 'owner', 'decided_by' => 'Raj Pillay', 'quote_minor' => 480_000])->and($r['fixed_photos'])->toHaveCount(1);
    $this->get($r['fixed_photos'][0])->assertOk();
    expect(api('GET', "jobs/{$job}")->json('data.status'))->toBe('done')
        ->and(api('GET', "jobs/{$ticket}")->json('data.status'))->toBe('fixed'); // the ticket is fixed and the tenant is asked to rate it
});

it('approves a quote within the owner’s limit at once, and suggests the unit from the tenant’s cell number', function (): void {
    actAs($this->ws, $this->owner);
    $plan = api('POST', 'setup/suggest', ['description' => 'We manage rental flats and their tenants in Durban.', 'pack' => 'property'])->assertOk()->json('data');
    api('POST', 'setup/apply', ['company_id' => $this->co, 'pack' => 'property', 'wording' => false, 'job_types' => $plan['job_types'], 'workflows' => [], 'routing_words' => []])->assertOk();
    $type = collect(api('GET', "companies/{$this->co}/job-types")->json('data'))->firstWhere('name', 'Work order');
    actAs($this->ws, $this->manager);
    $job = api('POST', 'jobs', ['company_id' => $this->co, 'title' => 'Kitchen tap dripping', 'job_type_id' => $type['id'],
        'custom_fields' => ['unit' => '4', 'tenant_phone' => '072 111 2233']])->assertCreated()->json('data.id');
    expect(api('GET', "jobs/{$job}/repair")->json('data.suggested_unit'))->toMatchArray(['id' => $this->unit['id'], 'why' => 'Zanele Dube’s cell number']);
    $token = basename(api('POST', "jobs/{$job}/repair", ['unit_id' => $this->unit['id'], 'contractor_name' => 'Handy Andy'])->json('data.url'));
    api('POST', "repair-links/{$token}/quote", ['amount_minor' => 0])->assertUnprocessable();
    api('POST', "repair-links/{$token}/quote", ['amount_minor' => 65_000])->assertOk()->assertJsonPath('data.status', 'approved');
    expect(api('GET', "jobs/{$job}/repair")->json('data.repair'))->toMatchArray(['status' => 'approved', 'approved_by' => 'limit']);
    Notification::assertNotSentTo(new AnonymousNotifiable, OwnerApprovalAsked::class);
});

it('does an ingoing inspection, then an outgoing one beside it, signed by the agent and the tenant', function (): void {
    actAs($this->ws, $this->inspector);
    $in = api('POST', "property/leases/{$this->lease['id']}/inspections", ['kind' => 'ingoing'])->assertCreated()->json('data');
    expect(array_column($in['rooms'], 'name'))->toBe(['Entrance', 'Lounge', 'Kitchen', 'Bedroom 1', 'Bathroom', 'Outside'])->and($in['done'])->toBe(0);
    api('POST', "property/inspections/{$in['id']}/sign")->assertUnprocessable()->assertJsonPath('errors.rooms.0', "{$in['total']} items have no condition yet.");

    $rooms = array_map(fn (array $r): array => ['name' => $r['name'], 'items' => array_map(fn (array $i): array => ['name' => $i['name'], 'condition' => 'good', 'note' => null, 'photos' => []], $r['items'])], $in['rooms']);
    $rooms[1]['items'][0] = ['name' => 'Walls', 'condition' => 'fair', 'note' => 'Small mark by the door', 'photos' => ['new:lounge1']];
    $saved = propertyPost("property/inspections/{$in['id']}/save", ['rooms' => json_encode($rooms), 'photos' => ['lounge1' => UploadedFile::fake()->image('wall.jpg')]])->assertOk()->json('data');
    expect($saved['done'])->toBe($saved['total'])->and($saved['rooms'][1]['items'][0]['photos'])->toHaveCount(1);
    $signed = api('POST', "property/inspections/{$in['id']}/sign")->assertOk()->json('data');
    expect($signed['url'])->toContain('/insp/')->and($signed['whatsapp'])->toStartWith('https://wa.me/27721112233')->and($signed['inspection']['status'])->toBe('agent_signed');
    api('POST', "property/inspections/{$in['id']}/save", ['rooms' => json_encode($rooms)])->assertStatus(409);

    // The tenant reads it and signs from the link (no account).
    $token = basename($signed['url']);
    $page = api('GET', "inspection-links/{$token}")->assertOk()->json('data');
    expect($page)->toMatchArray(['kind' => 'ingoing', 'unit' => 'Unit 4, Sunset Court', 'agent_name' => $this->inspector->name]);
    api('POST', "inspection-links/{$token}/sign", ['name' => 'Zanele Dube', 'comment' => 'Agreed'])->assertOk()->assertJsonPath('data.status', 'signed');
    api('POST', "inspection-links/{$token}/sign", ['name' => 'Zanele Dube'])->assertStatus(409);

    // Moving out: the outgoing inspection starts from the ingoing one, which sits beside each item.
    actAs($this->ws, $this->inspector);
    $out = api('POST', "property/leases/{$this->lease['id']}/inspections", ['kind' => 'outgoing'])->assertCreated()->json('data');
    expect($out)->toMatchArray(['compared_with' => $in['id'], 'ingoing_signed' => true])
        ->and($out['rooms'][1]['items'][0]['was'])->toMatchArray(['condition' => 'fair', 'note' => 'Small mark by the door'])
        ->and($out['rooms'][1]['items'][0]['was']['photos'])->toHaveCount(1);
    $rooms[1]['items'][0] = ['name' => 'Walls', 'condition' => 'broken', 'note' => 'Hole behind the door', 'photos' => []];
    $rooms[2]['items'][6] = ['name' => 'Stove and oven', 'condition' => 'poor', 'note' => 'Oven door glass cracked', 'photos' => []];
    $out = api('POST', "property/inspections/{$out['id']}/save", ['rooms' => json_encode($rooms)])->assertOk()->json('data');
    expect($out['changes'])->toBe([
        ['room' => 'Lounge', 'item' => 'Walls', 'was' => 'fair', 'now' => 'broken', 'note' => 'Hole behind the door'],
        ['room' => 'Kitchen', 'item' => 'Stove and oven', 'was' => 'good', 'now' => 'poor', 'note' => 'Oven door glass cracked'],
    ]);
    api('POST', "property/inspections/{$out['id']}/tenant-sign", ['name' => 'Zanele Dube'])->assertStatus(409); // the agent signs first
    api('POST', "property/inspections/{$out['id']}/sign")->assertOk();
    api('POST', "property/inspections/{$out['id']}/tenant-sign", ['name' => 'Zanele Dube'])->assertOk()->assertJsonPath('data.inspection.tenant_signed_how', 'phone');
});

it('saves an inspection done without signal once, even when the phone sends it twice', function (): void {
    actAs($this->ws, $this->inspector);
    $t = api('GET', "property/leases/{$this->lease['id']}/inspection-template?kind=ingoing")->assertOk()->json('data');
    $rooms = array_map(fn (array $r): array => ['name' => $r['name'], 'items' => array_map(fn (array $i): array => ['name' => $i['name'], 'condition' => 'good', 'note' => null, 'photos' => []], $r['items'])], $t['rooms']);
    $rooms[0]['items'][0]['photos'] = ['new:p0', 'some/other/path.jpg'];
    $body = ['client_ref' => '0193f3b2-0000-7000-8000-0000000000aa', 'kind' => 'ingoing', 'rooms' => json_encode($rooms), 'sign' => '1', 'tenant_name' => 'Zanele Dube',
        'photos' => ['p0' => UploadedFile::fake()->image('door.jpg')]];
    $first = propertyPost("property/leases/{$this->lease['id']}/inspections/offline", $body)->assertCreated()->json('data');
    expect($first)->toMatchArray(['status' => 'signed', 'tenant_signed_name' => 'Zanele Dube'])
        ->and($first['rooms'][0]['items'][0]['photos'])->toHaveCount(1); // a path that isn't this inspection's is dropped
    propertyPost("property/leases/{$this->lease['id']}/inspections/offline", $body)->assertCreated()->assertJsonPath('data.id', $first['id']);
    $this->ws->within(fn () => expect(DB::table('property_inspections')->count())->toBe(1));
});

it('keeps property to its company, its workspace and people allowed', function (): void {
    actAs($this->ws, $this->inspector);
    api('POST', 'property/units', ['company_id' => $this->co, 'label' => 'Unit 9'])->assertForbidden();
    api('GET', "property/units/{$this->unit['id']}")->assertOk();

    actAs($this->ws, $this->other);
    // Property is off at Ekasi iT Solutions, and the unit isn't theirs anyway.
    api('GET', 'property/units')->assertForbidden();
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'companies/'.$this->ws->companyId('Ekasi iT Solutions').'/modules/property', ['on' => true])->assertOk();
    actAs($this->ws, $this->other);
    expect(api('GET', 'property/units')->assertOk()->json('data.units'))->toBe([]);
    api('GET', "property/units/{$this->unit['id']}")->assertNotFound();
    api('POST', "property/units/{$this->unit['id']}/leases", ['tenant_name' => 'X', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'rent_minor' => 1])->assertNotFound();

    api('GET', 'repair-links/'.str_repeat('a', 48))->assertNotFound();
    $other = Workspace::create('Other Group', ['Other Co']);
    $other->within(fn () => expect(DB::table('property_units')->count() + DB::table('property_leases')->count())->toBe(0));
});

it('switches Property and the service desk on when a company sets up from the property pack', function (): void {
    actAs($this->ws, $this->ws->owner);
    $it = $this->ws->companyId('Ekasi iT Solutions');
    expect(api('GET', 'me')->json('data.modules_off')[$it])->toContain('property');
    $done = api('POST', 'setup/apply', ['company_id' => $it, 'pack' => 'property', 'wording' => false, 'job_types' => [], 'workflows' => [], 'routing_words' => []])->assertOk()->json('data');
    expect(collect($done)->where('part', 'module')->pluck('text')->all())->toContain('Property switched on.')
        ->and(api('GET', 'me')->json('data.modules_off')[$it] ?? [])->not->toContain('property');
});

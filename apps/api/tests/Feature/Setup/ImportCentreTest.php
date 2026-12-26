<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Organisation\Contracts\WorkspaceStage;
use App\Modules\Setup\Models\Baseline;
use App\Modules\Work\Models\Job;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Sprint 48B (ADR-0140): real data imported, staff invited, baseline recorded.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->sipho->forceFill(['name' => 'Sipho Dlamini'])->save();
});

function importFile(string $path, string $csv, array $fields = []): TestResponse
{
    return test()->withHeader('Origin', test()->origin)->post(test()->ws->url($path), ['file' => UploadedFile::fake()->createWithContent('import.csv', $csv), ...$fields], ['Accept' => 'application/json']);
}

function stage(string $stage): void
{
    app(WorkspaceStage::class)->set(test()->ws->group->id, $stage);
}

it('keeps real lists out until the hosting safeguards are confirmed', function (): void {
    stage('setup');
    actAs($this->ws, $this->ws->owner);
    importFile('invitations/import', "Email\nthandi@ekasi.co.za", ['company_id' => $this->ekasi])->assertStatus(409)->assertJsonPath('detail', fn (string $d): bool => str_contains($d, 'hosting safeguards'));
    importFile('jobs/import', "Title\nFix router", ['company_id' => $this->ekasi])->assertStatus(409);
    importFile('clients/import', "Name,Email\nOrlando Clinic,admin@orlando.co.za", ['company_id' => $this->ekasi])->assertStatus(409);
    expect(Invitation::query()->withoutGlobalScopes()->where('email', 'thandi@ekasi.co.za')->exists())->toBeFalse();
});

it('checks a staff list row by row, then invites the good rows', function (): void {
    stage('ready');
    actAs($this->ws, $this->ws->owner);
    $csv = "\xEF\xBB\xBFEmail;Company;Role\n"
        ."thandi@ekasi.co.za;;\n"
        ."082 555 1234;Julocode;Supervisor\n"
        ."not-an-email;;\n"
        ."THANDI@ekasi.co.za;;\n"
        ."lindo@julocode.co.za;Nowhere Ltd;\n"
        ."ayanda@julocode.co.za;Julocode;Pilot\n";

    $check = importFile('invitations/import', $csv, ['company_id' => $this->ekasi])->assertOk()->json('data');
    expect($check)->toMatchArray(['ready' => 2, 'invited' => 0, 'errors' => 4, 'saved' => false])
        ->and(collect($check['rows'])->pluck('message')->all())->toBe([
            'Will get an invitation.', 'Will get an invitation.', 'No valid email address or cell number.', 'Already in this file.',
            'No company called “Nowhere Ltd” in your group.', 'No role called “Pilot”. Use one of: Company owner, Company admin, Supervisor, Job lead, Staff, Finance, HR, Auditor.',
        ])
        ->and($check['rows'][1])->toMatchArray(['contact' => '+27825551234', 'company' => 'Julocode', 'role' => 'Supervisor']);

    $done = importFile('invitations/import', $csv, ['company_id' => $this->ekasi, 'save' => true])->assertOk()->json('data');
    expect($done)->toMatchArray(['invited' => 2, 'saved' => true])
        ->and($done['rows'][1]['message'])->toBe('Invitation ready to send on WhatsApp.');
    $this->ws->within(function (): void {
        expect(Invitation::query()->where('email', 'thandi@ekasi.co.za')->value('role'))->toBe('staff')
            ->and(Invitation::query()->where('phone', '+27825551234')->value('company_id'))->toBe($this->julocode)
            ->and(AuditEvent::query()->where('action', 'identity.staff.imported')->exists())->toBeTrue();
    });

    // A company owner can only invite to their own company.
    $lerato = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    actAs($this->ws, $lerato);
    $mixed = importFile('invitations/import', "Email,Company\nzanele@ekasi.co.za,Ekasi iT Solutions\nbongi@julocode.co.za,Julocode", ['company_id' => $this->ekasi])->assertOk()->json('data');
    expect(collect($mixed['rows'])->pluck('status')->all())->toBe(['ready', 'error'])->and($mixed['rows'][1]['message'])->toBe('You can’t invite people to Julocode.');
});

it('moves open jobs over with their client, person, status and due date', function (): void {
    stage('live');
    actAs($this->ws, $this->ws->owner);
    $csv = "Title,Details,Client,Client email,Who,Status,Priority,Due date,Ref,Site manager\n"
        ."Wi-Fi for Soweto Primary,Two access points,Soweto Primary,office@sowetoprimary.co.za,Sipho Dlamini,In progress,Urgent,31/01/2027,EK-1042\n"
        ."Printer at the clinic,,Orlando Clinic,,sipho,,,2027-02-03,\n"
        ."Old job,,,,,Done,,,\n"
        .",No title here,,,,,,,\n"
        ."Laptop repair,,,,Zola,,,,\n"
        ."Cabling,,,,,,,next week,\n"
        ."Server move,,,,,,Whenever,,\n";

    $check = importFile('jobs/import', $csv, ['company_id' => $this->ekasi])->assertOk()->json('data');
    expect($check)->toMatchArray(['ready' => 2, 'errors' => 5, 'unused_columns' => ['site manager']])
        ->and(collect($check['rows'])->pluck('message')->all())->toBe([
            'Will become a job.', 'No client email or cell, so the client name goes in the details.',
            'Finished jobs stay in your old system; only open work moves over.', 'No title.',
            'Nobody called “zola” works in Ekasi iT Solutions yet. Invite them first, or leave it blank.',
            'Write the due date like 2027-01-31 or 31/01/2027.', 'Priority should be low, normal, high or urgent.',
        ]);

    $done = importFile('jobs/import', $csv, ['company_id' => $this->ekasi, 'save' => true])->assertOk()->json('data');
    expect($done['added'])->toBe(2);
    $this->ws->within(function (): void {
        $wifi = Job::query()->where('title', 'Wi-Fi for Soweto Primary')->firstOrFail();
        expect($wifi->company_id)->toBe($this->ekasi)
            ->and($wifi->owner_id)->toBe($this->sipho->id)
            ->and($wifi->status)->toBe('in-progress')
            ->and($wifi->priority)->toBe('urgent')
            ->and($wifi->due_at?->setTimezone('Africa/Johannesburg')->format('Y-m-d H:i'))->toBe('2027-01-31 17:00')
            ->and($wifi->client_id)->not->toBeNull()
            ->and($wifi->description)->toContain('Old reference: EK-1042');
        $printer = Job::query()->where('title', 'Printer at the clinic')->firstOrFail();
        expect($printer->client_id)->toBeNull()->and($printer->description)->toContain('Client: Orlando Clinic')->and($printer->owner_id)->toBe($this->sipho->id);
    });

    // Staff can't import, and a company from another workspace isn't found.
    $other = Workspace::create('Mzansi Bank');
    importFile('jobs/import', $csv, ['company_id' => $other->companyId('Mzansi Bank')])->assertForbidden();
    actAs($this->ws, $this->sipho);
    importFile('jobs/import', $csv, ['company_id' => $this->ekasi])->assertForbidden();
});

it('records how each company works before the pilot and what the app measures', function (): void {
    actAs($this->ws, $this->ws->owner);
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Router swap'])->assertCreated();

    $page = api('GET', 'setup/baseline')->assertOk();
    expect(collect($page->json('questions'))->pluck('key')->all())->toContain('enquiries_per_week', 'late_percent', 'admin_hours_per_week')
        ->and(collect($page->json('data'))->pluck('company')->all())->toContain('Ekasi iT Solutions', 'Julocode');

    api('PUT', "setup/baseline/{$this->ekasi}", ['values' => ['late_percent' => 140]])->assertStatus(422);
    api('PUT', "setup/baseline/{$this->ekasi}", ['values' => ['enquiries_per_week' => 35, 'late_percent' => 30, 'admin_hours_per_week' => 18,
        'tools' => ['WhatsApp groups', 'Excel or Google Sheets', 'Fax'], 'pain' => 'Jobs get lost in WhatsApp groups.']])->assertOk();
    $measured = api('POST', "setup/baseline/{$this->ekasi}/measure")->assertCreated()->json('data');
    expect($measured)->toMatchArray(['jobs_open' => 1, 'jobs_created_7d' => 1, 'jobs_done_7d' => 0, 'late_percent' => null]);

    $ekasi = collect(api('GET', 'setup/baseline')->json('data'))->firstWhere('company_id', $this->ekasi);
    expect($ekasi['before']['values'])->toMatchArray(['enquiries_per_week' => 35, 'late_percent' => 30, 'tools' => ['WhatsApp groups', 'Excel or Google Sheets'], 'pain' => 'Jobs get lost in WhatsApp groups.'])
        ->and($ekasi['measured'])->toHaveCount(1);

    // Staff can't see or record it; another workspace sees nothing of it.
    actAs($this->ws, $this->sipho);
    expect(api('GET', 'setup/baseline')->json('data'))->toBe([]);
    api('PUT', "setup/baseline/{$this->ekasi}", ['values' => ['late_percent' => 5]])->assertForbidden();
    api('POST', "setup/baseline/{$this->ekasi}/measure")->assertForbidden();
    $other = Workspace::create('Mzansi Bank');
    expect($other->within(fn () => Baseline::query()->count()))->toBe(0);
});

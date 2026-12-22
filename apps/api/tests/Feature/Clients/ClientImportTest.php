<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Tests\Support\Workspace;

/* Sprint 18 (ADR-0033): bring clients over from a spreadsheet; check first, then add. */
beforeEach(function (): void {
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->lead = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
});

function clientCsv(string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent('clients.csv', $content);
}

it('checks a spreadsheet, shows each row, then adds the good ones', function (): void {
    actAs($this->ws, $this->lead);
    api('POST', 'clients', ['name' => 'Soweto Primary', 'emails' => ['office@sowetoprimary.co.za'], 'home_company_id' => $this->ekasi])->assertCreated();
    $csv = "\xEF\xBB\xBFName;Email;Cell number;Company\n"
        ."Orlando Clinic;admin@orlando.co.za;;\n"
        ."Soweto Primary;OFFICE@sowetoprimary.co.za;;Ekasi iT Solutions\n"
        ."Kasi Bakery;;073 999 8888;Julocode\n"
        .";no-name@x.co.za;;\n"
        ."Copy Clinic;admin@orlando.co.za;;\n"
        ."Mystery;mystery@x.co.za;;Nowhere Ltd\n";

    $check = $this->withHeader('Origin', $this->origin)->post($this->ws->url('clients/import'), ['file' => clientCsv($csv), 'company_id' => $this->ekasi], ['Accept' => 'application/json'])->assertOk()->json('data');
    expect($check)->toMatchArray(['new' => 1, 'added_to_company' => 1, 'errors' => 4, 'saved' => false])
        ->and(collect($check['rows'])->pluck('message')->all())->toBe([
            'Will be added.',
            'Already a client: the company is added.',
            'You can’t add clients for Julocode.',
            'No name.',
            'Already in this file.',
            'No company called “Nowhere Ltd” in your group.',
        ]);
    expect(api('GET', 'clients')->json('data'))->toHaveCount(1);

    $saved = $this->withHeader('Origin', $this->origin)->post($this->ws->url('clients/import'), ['file' => clientCsv($csv), 'company_id' => $this->ekasi, 'save' => '1'], ['Accept' => 'application/json'])->assertOk()->json('data');
    expect($saved['saved'])->toBeTrue()
        ->and(collect(api('GET', 'clients')->json('data'))->pluck('name')->all())->toBe(['Orlando Clinic', 'Soweto Primary']);

    $this->withHeader('Origin', $this->origin)->post($this->ws->url('clients/import'), ['file' => clientCsv("Who,What\nx,y\n")], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonPath('errors.file.0', 'The first row needs headings: a “Name” column and an “Email” or “Phone” column.');
    $staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    $this->withHeader('Origin', $this->origin)->post($this->ws->url('clients/import'), ['file' => clientCsv($csv)], ['Accept' => 'application/json'])->assertForbidden();
});

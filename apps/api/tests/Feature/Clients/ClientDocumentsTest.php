<?php

declare(strict_types=1);

use App\Modules\Clients\Notifications\DocumentsRequested;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

/*
 * Sprint 27A (ADR-0067): FICA documents asked of a client through their own
 * page (no account), checked by staff, and asked for again when they run out.
 */
beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    Carbon::setTestNow(Carbon::parse('2027-01-13 10:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Mokoena Attorneys', ['Mokoena Inc']);
    $this->origin = 'http://'.$this->ws->host();
    $this->firm = $this->ws->companyId('Mokoena Inc');
    $this->partner = $this->ws->addMember('company_owner', 'Mokoena Inc');
    $this->clerk = $this->ws->addMember('staff', 'Mokoena Inc');
    actAs($this->ws, $this->partner);
    $this->client = api('POST', 'clients', ['name' => 'Thandi Ndlovu', 'emails' => ['thandi@example.invalid'], 'home_company_id' => $this->firm])->json('data.id');
    $matter = api('POST', 'jobs', ['company_id' => $this->firm, 'title' => 'Ndlovu v Metro Motors', 'client_id' => $this->client])->json('data.id');
    api('POST', "jobs/{$matter}/key-dates", ['label' => 'Trial', 'kind' => 'court', 'due_on' => '2027-05-04'])->assertCreated();
});

afterEach(fn () => Carbon::setTestNow());

function clientPage(string $url): array
{
    $token = basename($url);

    return api('GET', "client-docs/{$token}")->assertOk()->json('data');
}

it('asks for FICA documents by email; the client sends them and sees their matter, without an account', function (): void {
    $r = api('POST', "clients/{$this->client}/documents", ['company_id' => $this->firm, 'kinds' => ['id_document', 'proof_of_address'], 'note' => 'Needed before we issue summons'])
        ->assertCreated()->json('data');
    expect($r['sent_to'])->toBe('thandi@example.invalid')->and($r['url'])->toContain('/d/')->and($r['documents'])->toHaveCount(2);
    Notification::assertSentOnDemand(DocumentsRequested::class, fn (DocumentsRequested $n, array $channels, object $to): bool => $to->routes['mail'] === 'thandi@example.invalid'
        && $n->items === ['ID or passport', 'Proof of address (not older than 3 months)']);
    // Asking again doesn't duplicate what's already asked for.
    api('POST', "clients/{$this->client}/documents", ['company_id' => $this->firm, 'kinds' => ['id_document'], 'email' => false])->assertCreated()->assertJsonPath('data.sent_to', null);

    $page = clientPage($r['url']);
    expect($page['client'])->toBe('Thandi Ndlovu')->and($page['documents'])->toHaveCount(2)
        ->and($page['matters'])->toBe([['reference' => $page['matters'][0]['reference'], 'title' => 'Ndlovu v Metro Motors', 'status' => $page['matters'][0]['status'], 'next_date' => ['label' => 'Trial', 'due_on' => '2027-05-04']]]);
    $token = basename($r['url']);
    $doc = collect($page['documents'])->firstWhere('kind', 'proof_of_address');
    api('POST', "client-docs/{$token}/documents/{$doc['id']}", ['file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])->assertUnprocessable();
    $this->post($this->ws->url("client-docs/{$token}/documents/{$doc['id']}"), ['file' => UploadedFile::fake()->image('bill.jpg')], ['Origin' => $this->origin, 'Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.status', 'received');

    // Staff send it back with a reason; the client sees why; then it's accepted and runs out in 12 months.
    api('POST', "client-documents/{$doc['id']}/reject", ['reason' => 'It’s from 2025; we need one from the last 3 months.'])->assertOk();
    expect(collect(clientPage($r['url'])['documents'])->firstWhere('id', $doc['id'])['reason'])->toContain('last 3 months');
    $this->post($this->ws->url("client-docs/{$token}/documents/{$doc['id']}"), ['file' => UploadedFile::fake()->create('statement.pdf', 200, 'application/pdf')], ['Origin' => $this->origin, 'Accept' => 'application/json'])->assertOk();
    api('POST', "client-documents/{$doc['id']}/accept")->assertOk()->assertJsonPath('data.expires_on', '2028-01-13');
    $link = api('GET', "client-documents/{$doc['id']}/link")->assertOk()->json('data.url');
    $this->get($link)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(preg_replace('/signature=[^&]+/', 'signature=nope', $link))->assertForbidden();
});

it('asks again when an accepted document runs out', function (): void {
    $r = api('POST', "clients/{$this->client}/documents", ['company_id' => $this->firm, 'kinds' => ['proof_of_address'], 'email' => false])->json('data');
    $id = $r['documents'][0]['id'];
    $this->post($this->ws->url('client-docs/'.basename($r['url'])."/documents/{$id}"), ['file' => UploadedFile::fake()->image('bill.jpg')], ['Origin' => $this->origin, 'Accept' => 'application/json'])->assertOk();
    api('POST', "client-documents/{$id}/accept")->assertOk();

    Carbon::setTestNow(Carbon::parse('2028-01-14 07:00', 'Africa/Johannesburg'));
    Artisan::call('clients:expire-documents');
    $docs = collect(api('GET', "clients/{$this->client}/documents")->json('data.documents'));
    expect($docs->pluck('status')->sort()->values()->all())->toBe(['expired', 'requested']);
    Notification::assertSentOnDemand(DocumentsRequested::class, fn (DocumentsRequested $n): bool => $n->again);
});

it('keeps client documents to owners, admins and finance, inside their workspace', function (): void {
    $r = api('POST', "clients/{$this->client}/documents", ['company_id' => $this->firm, 'kinds' => ['id_document'], 'email' => false])->json('data');
    actAs($this->ws, $this->clerk);
    api('GET', "clients/{$this->client}/documents")->assertForbidden();
    api('POST', "clients/{$this->client}/documents", ['company_id' => $this->firm, 'kinds' => ['id_document']])->assertForbidden();

    $other = Workspace::create('Other Group', ['Other Co']);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    api('GET', 'client-docs/'.basename($r['url']))->assertNotFound();
    $other->within(fn () => expect(DB::table('client_documents')->count())->toBe(0));
});

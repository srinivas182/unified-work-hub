<?php

declare(strict_types=1);

use App\Modules\Documents\Models\DocEvent;
use App\Modules\Documents\Notifications\DocumentSigned;
use App\Modules\Documents\Notifications\PleaseSign;
use App\Modules\Documents\Notifications\SigningCode;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->supervisor = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
});

function serviceTemplate(): array
{
    return api('POST', 'document-templates', [
        'company_id' => test()->ekasi, 'name' => 'Service agreement',
        'body' => "# Service agreement\n\n{{company.name}} will service **{{job.title}}** ({{job.reference}}) for {{client.name}} on {{date}}.\n\nPrice: {{price}}",
    ])->assertCreated()->json('data');
}

/** Captures the signing link sent to an email address. */
function signingToken(string $email): string
{
    $token = null;
    Notification::assertSentOnDemand(PleaseSign::class, function (PleaseSign $n, array $c, AnonymousNotifiable $to) use ($email, &$token): bool {
        if ($to->routes['mail'] !== $email) {
            return false;
        }
        $token = substr($n->url, strrpos($n->url, '/sign/') + 6);

        return true;
    });

    return (string) $token;
}

function signingCode(string $email): string
{
    $code = null;
    Notification::assertSentOnDemand(SigningCode::class, function (SigningCode $n, array $c, AnonymousNotifiable $to) use ($email, &$code): bool {
        $code = $n->code;

        return $to->routes['mail'] === $email;
    });

    return (string) $code;
}

it('makes a document from a template with merge fields and keeps user input inert', function (): void {
    actAs($this->ws, $this->admin);
    $template = serviceTemplate();
    expect($template['fields'])->toBe(['company.name', 'job.title', 'job.reference', 'client.name', 'date', 'price']);
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Server room'])->json('data');

    $doc = api('POST', 'documents', ['template_id' => $template['id'], 'job_id' => $job['id'], 'fields' => ['client.name' => 'Thandi <script>x</script> [click](javascript:alert(1))', 'price' => 'R 4 500']])
        ->assertCreated()->json('data');
    expect($doc)->toMatchArray(['title' => 'Service agreement – EKA-1', 'status' => 'draft', 'source' => 'template', 'job_id' => $job['id']])
        ->and($doc['sha256'])->toMatch('/^[0-9a-f]{64}$/');
    $body = $this->ws->within(fn () => DB::table('doc_documents')->value('body'));
    expect($body)->toContain('Ekasi iT Solutions')->toContain('EKA\\-1')->toContain('R 4 500')->not->toContain('<script>')->toContain('\[click\]');

    actAs($this->ws, $this->tech);
    api('POST', 'documents', ['template_id' => $template['id'], 'company_id' => $this->ekasi])->assertForbidden();
    api('POST', 'document-templates', ['company_id' => $this->ekasi, 'name' => 'x', 'body' => 'y'])->assertForbidden();
    expect(api('GET', "documents?job_id={$job['id']}")->json('data'))->toHaveCount(1);
});

it('lets the client sign online with an emailed code, and finishes with a signed copy and certificate', function (): void {
    actAs($this->ws, $this->supervisor);
    $template = (function () {
        actAs(test()->ws, test()->admin);
        $t = serviceTemplate();
        actAs(test()->ws, test()->supervisor);

        return $t;
    })();
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Server room'])->json('data');
    $doc = api('POST', 'documents', ['template_id' => $template['id'], 'job_id' => $job['id'], 'fields' => ['client.name' => 'Thandi Mokoena']])->json('data');
    api('POST', "documents/{$doc['id']}/send", ['signers' => [['name' => 'Thandi Mokoena', 'email' => 'thandi@client.co.za']], 'message' => 'As discussed'])
        ->assertOk()->assertJsonPath('data.status', 'out_for_signature');
    api('POST', "documents/{$doc['id']}/send", ['signers' => [['name' => 'X', 'email' => 'x@y.co.za']]])->assertStatus(409);
    expect(collect(api('GET', "jobs/{$job['id']}")->json('data.activity'))->pluck('type'))->toContain('document_sent');

    // The client, signed out, opens their personal link.
    $token = signingToken('thandi@client.co.za');
    $this->flushSession();
    app('auth')->forgetGuards();
    $page = $this->getJson($this->ws->url("sign/{$token}"))->assertOk()->json('data');
    expect($page)->toMatchArray(['title' => 'Service agreement – EKA-1', 'company' => 'Ekasi iT Solutions'])->and($page['notice'])->toContain('Electronic Communications and Transactions Act');
    expect($this->get($this->ws->url("sign/{$token}/document"))->assertOk()->streamedContent())->toStartWith('%PDF-');
    $this->getJson($this->ws->url('sign/'.str_repeat('a', 48)))->assertNotFound();

    // Without the right code, nothing is signed.
    $this->postJson($this->ws->url("sign/{$token}"), ['code' => '000000', 'typed_name' => 'Thandi Mokoena', 'agree' => true])->assertUnprocessable();
    $this->postJson($this->ws->url("sign/{$token}/code"))->assertNoContent();
    $code = signingCode('thandi@client.co.za');
    $this->postJson($this->ws->url("sign/{$token}"), ['code' => $code === '111111' ? '222222' : '111111', 'typed_name' => 'Thandi Mokoena', 'agree' => true])->assertUnprocessable();
    $this->postJson($this->ws->url("sign/{$token}"), ['code' => $code, 'typed_name' => 'Thandi Mokoena'])->assertUnprocessable(); // must agree
    $drawing = 'data:image/png;base64,'.base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
    $this->postJson($this->ws->url("sign/{$token}"), ['code' => $code, 'typed_name' => 'Thandi Mokoena', 'drawing' => $drawing, 'agree' => true])->assertOk();
    $this->postJson($this->ws->url("sign/{$token}"), ['code' => $code, 'typed_name' => 'Thandi Mokoena', 'agree' => true])->assertStatus(409);

    actAs($this->ws, $this->supervisor);
    $done = api('GET', "documents/{$doc['id']}")->json('data');
    expect($done['status'])->toBe('signed')->and($done['signed_sha256'])->toMatch('/^[0-9a-f]{64}$/')
        ->and(collect($done['trail'])->pluck('action')->all())->toBe(['created', 'sent', 'viewed', 'code_sent', 'code_failed', 'signed', 'completed']);
    Notification::assertSentOnDemand(DocumentSigned::class);
    Notification::assertSentTo($this->supervisor, DocumentSigned::class);
    expect(collect(api('GET', "jobs/{$job['id']}")->json('data.activity'))->pluck('type'))->toContain('document_signed');

    $certificate = api('GET', "documents/{$doc['id']}/link?which=certificate")->assertOk()->json('url');
    expect($this->get($certificate)->assertOk()->streamedContent())->toStartWith('%PDF-');

    // The trail can't be rewritten, even with direct database access.
    $tampered = false;
    try {
        DB::transaction(fn () => asPerson($this->ws, $this->supervisor->id, fn () => DB::table('doc_events')->update(['action' => 'x'])));
    } catch (Throwable) {
        $tampered = true;
    }
    expect($tampered)->toBeTrue();
});

it('signs an uploaded PDF without changing it, handles declining, and keeps documents within the company', function (): void {
    actAs($this->ws, $this->supervisor);
    $pdf = "%PDF-1.4\n% test\n";
    $doc = api('POST', 'documents/upload', ['file' => UploadedFile::fake()->createWithContent('quote.pdf', $pdf), 'title' => 'Quote 42', 'company_id' => $this->ekasi])
        ->assertCreated()->json('data');
    expect($doc['sha256'])->toBe(hash('sha256', $pdf));
    api('POST', 'documents/upload', ['file' => UploadedFile::fake()->createWithContent('x.pdf', 'not a pdf'), 'title' => 'x', 'company_id' => $this->ekasi])->assertUnprocessable();

    api('POST', "documents/{$doc['id']}/send", ['signers' => [['name' => 'A', 'email' => 'a@client.co.za'], ['name' => 'B', 'email' => 'b@client.co.za']]])->assertOk();
    $a = signingToken('a@client.co.za');
    $b = signingToken('b@client.co.za');
    $this->flushSession();
    app('auth')->forgetGuards();
    $this->postJson($this->ws->url("sign/{$a}/code"))->assertNoContent();
    $this->postJson($this->ws->url("sign/{$a}"), ['code' => signingCode('a@client.co.za'), 'typed_name' => 'A Person', 'agree' => true])->assertOk();
    $this->postJson($this->ws->url("sign/{$b}/decline"), ['reason' => 'Price too high'])->assertOk();

    actAs($this->ws, $this->supervisor);
    expect(api('GET', "documents/{$doc['id']}")->json('data.status'))->toBe('declined');

    $julo = $this->ws->addMember('supervisor', 'Julocode');
    actAs($this->ws, $julo);
    api('GET', "documents/{$doc['id']}")->assertNotFound();
    $other = Workspace::create('Other Group');
    expect(app(TenantContextManager::class)->run(new TenantContext($other->group->id, array_values($other->companies)), fn () => DocEvent::query()->count()))->toBe(0);
});

it('stops signing when the sender cancels or the link expires', function (): void {
    actAs($this->ws, $this->supervisor);
    $doc = api('POST', 'documents/upload', ['file' => UploadedFile::fake()->createWithContent('q.pdf', "%PDF-1.4\n"), 'title' => 'Q', 'company_id' => $this->ekasi])->json('data');
    api('POST', "documents/{$doc['id']}/send", ['signers' => [['name' => 'A', 'email' => 'a@client.co.za']]]);
    $token = signingToken('a@client.co.za');
    api('POST', "documents/{$doc['id']}/void")->assertOk()->assertJsonPath('data.status', 'voided');
    $this->getJson($this->ws->url("sign/{$token}"))->assertStatus(410);

    $doc2 = api('POST', 'documents/upload', ['file' => UploadedFile::fake()->createWithContent('q.pdf', "%PDF-1.4\n"), 'title' => 'Q2', 'company_id' => $this->ekasi])->json('data');
    Notification::fake();
    api('POST', "documents/{$doc2['id']}/send", ['signers' => [['name' => 'B', 'email' => 'b@client.co.za']]]);
    $token2 = signingToken('b@client.co.za');
    $this->travel(15)->days();
    $this->getJson($this->ws->url("sign/{$token2}"))->assertStatus(410);
});

<?php

declare(strict_types=1);

use App\Modules\Desk\Contracts\Tickets;
use App\Modules\Desk\Notifications\TicketNews;
use App\Modules\Inbox\Contracts\ClientMessages;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Inbox\Events\WhatsAppActionPressed;
use App\Support\Mail\DocumentEmail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Sprint 25B (ADR-0059): clients ask for help, follow and answer their tickets
 * by a private link, get replies the way they wrote in, and rate the fix.
 */
final class FakeDeskWhatsApp implements WhatsAppActions
{
    /** @var list<array{to: string, buttons: array<string, string>, template: string|null}> */
    public array $sent = [];

    /** @var list<string> */
    public array $replies = [];

    public function available(?string $companyId): bool
    {
        return true;
    }

    public function send(?string $companyId, string $toPhone, string $body, array $buttons, array $templateParameters, ?string $template = null): bool
    {
        $this->sent[] = ['to' => $toPhone, 'buttons' => $buttons, 'template' => $template];

        return true;
    }

    public function message(?string $companyId, string $toPhone, string $body, string $template, array $templateParameters): bool
    {
        return true;
    }

    public function reply(?string $companyId, string $toPhone, string $body): bool
    {
        $this->replies[] = $body;

        return true;
    }
}

final class FakeConversationMessages implements ClientMessages
{
    /** @var list<array{job: string, text: string}> */
    public array $told = [];

    public function tellJobClient(string $jobId, string $text): string
    {
        $this->told[] = ['job' => $jobId, 'text' => $text];

        return 'sent';
    }

    public function jobMessage(string $jobId, string $messageId): ?array
    {
        return null;
    }

    public function inboundWhatsApp(string $messageId): ?array
    {
        return null;
    }
}

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->wa = new FakeDeskWhatsApp;
    app()->instance(WhatsAppActions::class, $this->wa);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->owner = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->agent = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    actAs($this->ws, $this->owner);
    api('POST', 'desk/setup', ['company_id' => $this->ekasi])->assertOk();
});

function asRequester(object $t, string $method, string $path, array $body = []): TestResponse
{
    app('auth')->forgetGuards();

    return $t->withHeader('Origin', $t->origin)->json($method, 'http://'.$t->ws->host().'/api/v1/'.$path, $body);
}

/** The private link from the newest email to this address. */
function requesterToken(string $email): string
{
    $url = null;
    Mail::assertSent(DocumentEmail::class, function (DocumentEmail $m) use ($email, &$url): bool {
        if ($m->hasTo($email) && $m->url !== null && str_contains($m->url, '/help/t/')) {
            $url = $m->url;
        }

        return true;
    });
    preg_match('#/help/t/([A-Za-z0-9]{48})#', (string) $url, $m);

    return $m[1];
}

it('takes a request from the help page and sends a private link, without saying who is a client', function (): void {
    asRequester($this, 'GET', "help/{$this->julo}")->assertNotFound(); // desk off there
    expect(asRequester($this, 'GET', "help/{$this->ekasi}")->assertOk()->json('data.company.name'))->toBe('Ekasi iT Solutions');
    asRequester($this, 'POST', "help/{$this->ekasi}", ['name' => 'Bot', 'email' => 'bot@spam.example', 'title' => 'Buy now', 'website' => 'http://spam'])->assertUnprocessable();

    asRequester($this, 'POST', "help/{$this->ekasi}", ['name' => 'Thandi Mokoena', 'email' => 'Thandi@Clinic.example', 'phone' => '082 555 0101',
        'title' => 'Printer keeps jamming', 'details' => 'Reception printer, since Monday'])->assertStatus(202)->assertExactJson(['data' => ['sent' => true]]);
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m) => $m->hasTo('thandi@clinic.example') && $m->buttonLabel === 'See my request');

    $home = asRequester($this, 'GET', 'client-links/'.requesterToken('thandi@clinic.example'))->assertOk()->json('data');
    expect($home['tickets'])->toHaveCount(1)->and($home['tickets'][0])->toMatchArray(['title' => 'Printer keeps jamming', 'status' => 'Received', 'open' => true]);

    actAs($this->ws, $this->agent);
    $card = collect(api('GET', "desk/board?company_id={$this->ekasi}")->json('data.columns.0.tickets'))->first();
    expect($card)->toMatchArray(['channel' => 'portal', 'requester' => 'Thandi Mokoena', 'owner' => null]);
});

it('carries the conversation both ways and starts the clock again when the client answers', function (): void {
    asRequester($this, 'POST', "help/{$this->ekasi}", ['name' => 'Thandi', 'email' => 'thandi@clinic.example', 'title' => 'Printer keeps jamming'])->assertStatus(202);
    $token = requesterToken('thandi@clinic.example');
    $jobId = asRequester($this, 'GET', "client-links/{$token}")->json('data.tickets.0.id');

    actAs($this->ws, $this->agent);
    api('PATCH', "jobs/{$jobId}", ['owner_id' => $this->agent->id])->assertOk();
    $d = api('POST', "desk/tickets/{$jobId}/reply", ['body' => 'Is the paper tray light on?'])->assertCreated()->json('data.ticket');
    expect($d['messages'][1])->toMatchArray(['from' => 'staff', 'body' => 'Is the paper tray light on?', 'via' => 'email'])->and($d['replies_via'])->toBe('email');
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m) => $m->hasTo('thandi@clinic.example') && $m->message === 'Is the paper tray light on?');
    expect(api('GET', "jobs/{$jobId}")->json('data.status'))->toBe('open'); // the first reply stops the reply clock
    api('PATCH', "jobs/{$jobId}", ['status' => 'waiting'])->assertOk();

    $t = asRequester($this, 'POST', "client-links/{$token}/tickets/{$jobId}/reply", ['body' => 'Yes, it blinks orange'])->assertOk()->json('data');
    expect(array_column($t['messages'], 'from'))->toBe(['client', 'staff', 'client'])->and($t['status'])->toBe('We’re working on it');
    Notification::assertSentTo($this->agent, TicketNews::class, fn (TicketNews $n) => ! $n->unhappy);
    asRequester($this, 'POST', "client-links/{$token}/tickets/{$jobId}/rate", ['rating' => 'good'])->assertStatus(409); // not fixed yet
});

it('asks for a one-tap rating when fixed, by email and WhatsApp, and tells the owner when it’s not good', function (): void {
    actAs($this->ws, $this->agent);
    $jobId = api('POST', 'desk/tickets', ['company_id' => $this->ekasi, 'title' => 'No Wi-Fi in the hall', 'requester_name' => 'Mr Dlamini',
        'requester_email' => 'principal@school.example', 'requester_phone' => '082 555 0199', 'owner_id' => $this->agent->id])->json('data.job_id');
    api('PATCH', "jobs/{$jobId}", ['status' => 'fixed'])->assertOk();

    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m) => $m->hasTo('principal@school.example') && count($m->actions) === 3 && str_ends_with($m->actions[2]['url'], '?rate=bad'));
    expect($this->wa->sent[0])->toMatchArray(['to' => '082 555 0199', 'template' => 'uwh_ticket_fixed'])
        ->and(array_values($this->wa->sent[0]['buttons']))->toBe(['Good', 'Okay', 'Not good']);
    $ticketPayload = array_key_last($this->wa->sent[0]['buttons']);

    // A press from another number is ignored; from theirs it counts.
    WhatsAppActionPressed::dispatch($this->ws->group->id, $this->ekasi, '27825550000', $ticketPayload);
    actAs($this->ws, $this->agent);
    expect(api('GET', "desk/tickets/{$jobId}")->json('data.ticket.rating'))->toBeNull();
    WhatsAppActionPressed::dispatch($this->ws->group->id, $this->ekasi, '27825550199', $ticketPayload);
    actAs($this->ws, $this->agent);
    expect(api('GET', "desk/tickets/{$jobId}")->json('data.ticket.rating.value'))->toBe('bad');
    expect($this->wa->replies[0])->toContain('Thanks for telling us');
    Notification::assertSentTo($this->agent, TicketNews::class, fn (TicketNews $n) => $n->unhappy);

    // Changing their mind on the page, with a comment.
    $token = requesterToken('principal@school.example');
    asRequester($this, 'POST', "client-links/{$token}/tickets/{$jobId}/rate", ['rating' => 'good', 'comment' => 'Sorted on the second visit'])->assertOk()->assertJsonPath('data.rating', 'good');
    actAs($this->ws, $this->agent);
    expect(api('GET', "desk/board?company_id={$this->ekasi}")->json('data.ratings'))->toMatchArray(['count' => 1, 'good' => 1, 'happy_percent' => 100]);
});

it('replies through the email or WhatsApp conversation a ticket came from', function (): void {
    $fake = new FakeConversationMessages;
    app()->instance(ClientMessages::class, $fake);
    actAs($this->ws, $this->agent);
    $ref = $this->ws->within(fn () => app(Tickets::class)->fromConversation($this->ekasi, 'Laptop won’t start', 'From: Kgosi', 'whatsapp', 'Kgosi', null, '082 555 0123',
        null, null, 'inbox', '01900000-0000-7000-8000-000000000001', 'WhatsApp'));
    $d = api('POST', "desk/tickets/{$ref->id}/reply", ['body' => 'Hold the power button for 30 seconds'])->assertCreated()->json('data.ticket');
    expect($fake->told)->toBe([['job' => $ref->id, 'text' => 'Hold the power button for 30 seconds']])
        ->and($d['messages'][0]['via'])->toBe('whatsapp')->and($d['replies_via'])->toBe('whatsapp');
    Mail::assertNotSent(DocumentEmail::class);
});

it('keeps a private link to its own requester, company and workspace', function (): void {
    asRequester($this, 'POST', "help/{$this->ekasi}", ['name' => 'Thandi', 'email' => 'thandi@clinic.example', 'title' => 'Printer'])->assertStatus(202);
    asRequester($this, 'POST', "help/{$this->ekasi}", ['name' => 'Kgosi', 'email' => 'kgosi@law.example', 'title' => 'Outlook password'])->assertStatus(202);
    $thandi = requesterToken('thandi@clinic.example');
    $kgosiJob = asRequester($this, 'GET', 'client-links/'.requesterToken('kgosi@law.example'))->json('data.tickets.0.id');

    expect(asRequester($this, 'GET', "client-links/{$thandi}")->json('data.tickets'))->toHaveCount(1);
    asRequester($this, 'GET', "client-links/{$thandi}/tickets/{$kgosiJob}")->assertNotFound();
    asRequester($this, 'POST', "client-links/{$thandi}/tickets/{$kgosiJob}/reply", ['body' => 'hi'])->assertNotFound();
    asRequester($this, 'GET', 'client-links/'.str_repeat('x', 48))->assertNotFound();

    $other = Workspace::create('Other Group', ['Other Co']);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson('http://'.$other->host()."/api/v1/client-links/{$thandi}")->assertNotFound();
});

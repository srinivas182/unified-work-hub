<?php

declare(strict_types=1);

use App\Modules\Billing\Events\QuoteAccepted;
use App\Modules\Billing\Models\Quote;
use App\Modules\Billing\Notifications\QuoteNews;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Inbox\Events\WhatsAppActionPressed;
use App\Support\Mail\DocumentEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

final class QuoteTestWhatsApp implements WhatsAppActions
{
    /** @var list<array<string, mixed>> */
    public array $sent = [];

    /** @var list<string> */
    public array $replies = [];

    public function available(?string $companyId): bool
    {
        return true;
    }

    public function send(?string $companyId, string $toPhone, string $body, array $buttons, array $templateParameters, ?string $template = null): bool
    {
        $this->sent[] = compact('toPhone', 'body', 'buttons', 'template');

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

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->wa = new QuoteTestWhatsApp;
    app()->instance(WhatsAppActions::class, $this->wa);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->boss = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('job_lead', 'Ekasi iT Solutions');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
    actAs($this->ws, $this->boss);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'quote_prefix' => 'EKA-Q'])->assertOk();
    $this->client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'home_company_id' => $this->ekasi])->json('data');
    actAs($this->ws, $this->sipho);
    $this->deal = api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'Wi-Fi for the clinic', 'value_minor' => 4500000, 'client_id' => $this->client['id']])->json('data');
});

/** A quote with a required line and an optional line, ready to send. */
function readyQuote(object $t, int $rand = 1000): array
{
    $q = api('POST', 'billing/quotes', ['company_id' => $t->ekasi, 'deal_id' => $t->deal['id']])->assertCreated()->json('data');

    return api('PUT', "billing/quotes/{$q['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'email' => 'thandi@orlandoclinic.co.za'], 'lines' => [
        ['kind' => 'item', 'description' => 'Access points', 'quantity_milli' => 1000, 'unit_price_minor' => $rand * 100],
        ['kind' => 'item', 'description' => 'Yearly support', 'quantity_milli' => 1000, 'unit_price_minor' => 50000, 'optional' => true],
    ]])->assertOk()->json('data');
}

function quoteToken(string $url): string
{
    return substr($url, strrpos($url, '/q/') + 3);
}

function asClient(object $t, string $method, string $path, array $body = []): TestResponse
{
    return $t->withHeader('Origin', $t->origin)->json($method, 'http://'.$t->ws->host().'/api/v1/'.$path, $body);
}

it('keeps optional lines out of the total until the client chooses them', function (): void {
    $q = readyQuote($this);
    expect($q['totals']['total_minor'])->toBe(115000)
        ->and($q['lines'][1])->toMatchArray(['optional' => true, 'selected' => false, 'total_minor' => 57500]);
});

it('emails a quote with its PDF, locks it, and lets the client open it once the link arrives', function (): void {
    $q = readyQuote($this);
    $sent = api('POST', "billing/quotes/{$q['id']}/send", ['channel' => 'email', 'to' => 'thandi@orlandoclinic.co.za', 'message' => 'As discussed.'])->assertOk()->json('data');
    expect($sent['quote'])->toMatchArray(['status' => 'sent', 'sent_via' => 'email'])
        ->and($sent['url'])->toContain('/q/');
    Mail::assertSent(DocumentEmail::class, function (DocumentEmail $m) use ($sent): bool {
        return $m->hasTo('thandi@orlandoclinic.co.za') && $m->url === $sent['url'] && str_starts_with((string) $m->pdf, '%PDF') && $m->number === 'EKA-Q0001';
    });
    api('PUT', "billing/quotes/{$q['id']}", ['title' => 'Changed'])->assertStatus(409);
    expect(api('GET', "billing/quotes/{$q['id']}/pdf")->assertOk()->headers->get('Content-Type'))->toBe('application/pdf');

    $page = asClient($this, 'GET', 'quote-links/'.quoteToken($sent['url']))->assertOk()->json('data');
    expect($page)->toMatchArray(['number' => 'EKA-Q0001', 'status' => 'sent', 'expired' => false])
        ->and($page['company']['vat_number'])->toBe('4123456789')
        ->and($page['notice'])->toContain('Electronic Communications and Transactions Act');
    asClient($this, 'GET', 'quote-links/'.quoteToken($sent['url']));
    Notification::assertSentTo($this->sipho, QuoteNews::class, fn (QuoteNews $n): bool => $n->kind === 'viewed');
    Notification::assertSentToTimes($this->sipho, QuoteNews::class, 1);
    expect(collect(api('GET', "billing/quotes/{$q['id']}")->json('data.events'))->pluck('kind')->all())->toBe(['viewed', 'sent']);

    asClient($this, 'GET', 'quote-links/'.str_repeat('x', 48))->assertNotFound();
});

it('needs approval from the company’s limit, and sends once approved', function (): void {
    actAs($this->ws, $this->boss);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'quote_approval_from_minor' => 5000000])->assertOk();
    actAs($this->ws, $this->sipho);
    $small = readyQuote($this, 1000);
    expect($small['needs_approval'])->toBeFalse();
    $big = readyQuote($this, 60000);
    expect($big['needs_approval'])->toBeTrue();
    api('POST', "billing/quotes/{$big['id']}/send", ['channel' => 'link'])->assertStatus(409)->assertJsonPath('type', fn (string $t): bool => str_ends_with($t, 'needs-approval'));
    api('POST', "billing/quotes/{$small['id']}/submit")->assertStatus(409);

    $waiting = api('POST', "billing/quotes/{$big['id']}/submit")->assertOk()->json('data');
    expect($waiting['status'])->toBe('awaiting_approval');
    api('PUT', "billing/quotes/{$big['id']}", ['title' => 'Sneaky'])->assertStatus(409);

    // The company owner approves it in Approvals, like any other request.
    actAs($this->ws, $this->boss);
    $request = collect(api('GET', 'approvals?box=mine')->json('data'))->firstWhere('subject_type', 'quote')
        ?? collect(api('GET', 'approvals')->json('data'))->firstWhere('subject_type', 'quote');
    expect($request)->not->toBeNull()->and($request['amount'])->toBe($big['totals']['total_minor']);
    api('POST', "approvals/{$request['id']}/decide", ['decision' => 'approve'])->assertOk();

    actAs($this->ws, $this->sipho);
    expect(api('GET', "billing/quotes/{$big['id']}")->json('data'))->toMatchArray(['status' => 'approved', 'needs_approval' => false]);
    Notification::assertSentTo($this->sipho, QuoteNews::class, fn (QuoteNews $n): bool => $n->kind === 'approved');
    api('POST', "billing/quotes/{$big['id']}/send", ['channel' => 'link'])->assertOk()->assertJsonPath('data.quote.status', 'sent');
});

it('puts a quote back to draft when the approver says no', function (): void {
    actAs($this->ws, $this->boss);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'quote_approval_from_minor' => 100])->assertOk();
    actAs($this->ws, $this->sipho);
    $q = readyQuote($this);
    api('POST', "billing/quotes/{$q['id']}/submit")->assertOk();
    actAs($this->ws, $this->boss);
    $request = collect(api('GET', 'approvals')->json('data'))->firstWhere('subject_type', 'quote');
    api('POST', "approvals/{$request['id']}/decide", ['decision' => 'reject', 'comment' => 'Price is too low'])->assertOk();
    actAs($this->ws, $this->sipho);
    expect(api('GET', "billing/quotes/{$q['id']}")->json('data.status'))->toBe('draft');
    Notification::assertSentTo($this->sipho, QuoteNews::class, fn (QuoteNews $n): bool => $n->kind === 'changes_requested');
});

it('lets the client accept with their name and chosen extras, which wins the deal', function (): void {
    $q = readyQuote($this);
    $token = quoteToken(api('POST', "billing/quotes/{$q['id']}/send", ['channel' => 'link'])->json('data.url'));
    $page = asClient($this, 'GET', "quote-links/{$token}")->json('data');
    $optional = collect($page['lines'])->firstWhere('optional', true);

    asClient($this, 'POST', "quote-links/{$token}/accept", ['name' => 'Thandi Nkosi'])->assertStatus(422);
    $done = asClient($this, 'POST', "quote-links/{$token}/accept", ['name' => 'Thandi Nkosi', 'agree' => true, 'chosen' => [$optional['id']]])->assertOk()->json('data');
    expect($done)->toMatchArray(['status' => 'accepted'])
        ->and($done['totals']['total_minor'])->toBe(115000 + 57500)
        ->and($done['answered'])->toMatchArray(['by' => 'Thandi Nkosi', 'via' => 'online']);
    asClient($this, 'POST', "quote-links/{$token}/accept", ['name' => 'Thandi Nkosi', 'agree' => true])->assertStatus(409);

    expect(api('GET', "billing/quotes/{$q['id']}")->json('data'))->toMatchArray(['status' => 'accepted', 'answered_by' => 'Thandi Nkosi']);
    Notification::assertSentTo($this->sipho, QuoteNews::class, fn (QuoteNews $n): bool => $n->kind === 'accepted');
    $board = api('GET', "sales/board?company_id={$this->ekasi}")->json('data');
    $won = collect($board['stages'])->firstWhere('kind', 'won');
    expect(collect($won['deals'])->firstWhere('id', $this->deal['id']))->toMatchArray(['status' => 'won', 'value_minor' => 172500]);
});

it('records a decline with the reason, and refuses answers after the quote expires', function (): void {
    $q = readyQuote($this);
    $token = quoteToken(api('POST', "billing/quotes/{$q['id']}/send", ['channel' => 'link'])->json('data.url'));
    asClient($this, 'POST', "quote-links/{$token}/decline", ['reason' => 'We went with another supplier'])->assertOk()->assertJsonPath('data.status', 'declined');
    expect(api('GET', "billing/quotes/{$q['id']}")->json('data.decline_reason'))->toBe('We went with another supplier');

    $late = readyQuote($this);
    $lateToken = quoteToken(api('POST', "billing/quotes/{$late['id']}/send", ['channel' => 'link'])->json('data.url'));
    Carbon::setTestNow(Carbon::now()->addDays(40));
    expect(asClient($this, 'GET', "quote-links/{$lateToken}")->json('data.expired'))->toBeTrue();
    asClient($this, 'POST', "quote-links/{$lateToken}/accept", ['name' => 'Thandi', 'agree' => true])->assertStatus(410);
    Carbon::setTestNow();
});

it('sends on WhatsApp with buttons, and “Accept quote” counts only from that number', function (): void {
    $q = readyQuote($this);
    api('POST', "billing/quotes/{$q['id']}/send", ['channel' => 'whatsapp', 'to' => '082 555 0142'])->assertOk();
    $msg = $this->wa->sent[0];
    expect($msg['toPhone'])->toBe('+27825550142')->and($msg['template'])->toBe('uwh_quote')->and($msg['body'])->toContain('/q/');
    $accept = (string) array_search('Accept quote', $msg['buttons'], true);
    $call = (string) array_search('Call me', $msg['buttons'], true);

    event(new WhatsAppActionPressed($this->ws->group->id, $this->ekasi, '+27820000000', $accept));
    expect(api('GET', "billing/quotes/{$q['id']}")->json('data.status'))->toBe('sent')
        ->and($this->wa->replies[0])->toContain('another number');

    event(new WhatsAppActionPressed($this->ws->group->id, $this->ekasi, '+27825550142', $call));
    Notification::assertSentTo($this->sipho, QuoteNews::class, fn (QuoteNews $n): bool => $n->kind === 'call_me');

    event(new WhatsAppActionPressed($this->ws->group->id, $this->ekasi, '+27825550142', $accept));
    expect(api('GET', "billing/quotes/{$q['id']}")->json('data'))->toMatchArray(['status' => 'accepted', 'answered_via' => 'whatsapp', 'answered_by' => 'Orlando Clinic']);
});

it('won’t send a quote with nothing on it, and keeps other companies and groups out', function (): void {
    $empty = api('POST', 'billing/quotes', ['company_id' => $this->ekasi])->json('data');
    api('POST', "billing/quotes/{$empty['id']}/send", ['channel' => 'link'])->assertStatus(422);
    $q = readyQuote($this);
    $token = quoteToken(api('POST', "billing/quotes/{$q['id']}/send", ['channel' => 'link'])->json('data.url'));

    actAs($this->ws, $this->juloAdmin);
    api('POST', "billing/quotes/{$q['id']}/send", ['channel' => 'link'])->assertNotFound();
    api('POST', "billing/quotes/{$q['id']}/submit")->assertNotFound();
    api('GET', "billing/quotes/{$q['id']}/pdf")->assertNotFound();

    $other = Workspace::create();
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url("quote-links/{$token}"))->assertNotFound();
    $this->withHeader('Origin', 'http://'.$other->host())->postJson($other->url("billing/quotes/{$q['id']}/send"), ['channel' => 'link'])->assertNotFound();
});

it('records one answer when the client taps twice or answers on the web and WhatsApp at once', function (): void {
    Event::fake([QuoteAccepted::class]);
    $q = readyQuote($this);
    api('POST', "billing/quotes/{$q['id']}/send", ['channel' => 'whatsapp', 'to' => '082 555 0142'])->assertOk();
    $token = quoteToken(api('POST', "billing/quotes/{$q['id']}/send", ['channel' => 'link'])->json('data.url'));
    // The WhatsApp tap lands just after the web page read the quote as still open.
    $raced = false;
    Quote::retrieved(function (Quote $quote) use (&$raced, $q): void {
        if (! $raced && $quote->id === $q['id']) {
            $raced = true;
            DB::table('billing_quotes')->where('id', $q['id'])->update(['status' => 'accepted', 'answered_via' => 'whatsapp', 'answered_by' => 'Orlando Clinic']);
        }
    });
    asClient($this, 'POST', "quote-links/{$token}/accept", ['name' => 'Thandi Nkosi', 'agree' => true])->assertStatus(409);
    expect(api('GET', "billing/quotes/{$q['id']}")->json('data'))->toMatchArray(['status' => 'accepted', 'answered_via' => 'whatsapp']);
    // And a second WhatsApp tap after that changes nothing.
    $accept = (string) array_search('Accept quote', $this->wa->sent[0]['buttons'], true);
    event(new WhatsAppActionPressed($this->ws->group->id, $this->ekasi, '+27825550142', $accept));
    expect(end($this->wa->replies))->toBe('This quote has already been answered. Thank you.');
    Event::assertNotDispatched(QuoteAccepted::class);
});

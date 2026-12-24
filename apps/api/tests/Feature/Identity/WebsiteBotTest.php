<?php

declare(strict_types=1);

use App\Modules\Identity\Jobs\SendDemoRequestToHq;
use App\Modules\Identity\Jobs\SendWebsiteQuestionToHq;
use App\Modules\Identity\Notifications\DemoBooked;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/*
 * Sprint 30E (ADR-0081): the website bot answers only from our own answers
 * and prices, says when it doesn't know, and offers WhatsApp, a demo or
 * "build my hub". Demos are booked without an account.
 */
beforeEach(function (): void {
    Bus::fake([SendWebsiteQuestionToHq::class, SendDemoRequestToHq::class]);
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2027-03-05 10:00', 'Africa/Johannesburg')); // a Friday
    config(['uwh.ai.anthropic_key' => '']);
});

afterEach(fn () => Carbon::setTestNow());

function ask(string $question, array $history = []): array
{
    return test()->postJson(sharedUrl('website/ask'), ['question' => $question, 'history' => $history])->assertOk()->json('data');
}

it('answers from our own answers without AI, and offers to build a hub', function (): void {
    $reply = ask('Do I need a credit card for the free trial?');
    expect($reply)->toMatchArray(['covered' => true, 'sources' => ['trial']])
        ->and($reply['answer'])->toContain('without a card')
        ->and($reply['suggest'])->toContain('build');
    Bus::assertNotDispatched(SendWebsiteQuestionToHq::class);
});

it('says it doesn’t know instead of guessing, offers people, and sends HQ the question without contact details', function (): void {
    $reply = ask('Do you integrate with Sage Pastel payroll? Email me at thabo@example.co.za or 082 555 0199');
    expect($reply)->toMatchArray(['covered' => false, 'answer' => null])
        ->and($reply['suggest'])->toContain('whatsapp', 'demo');
    Bus::assertDispatched(SendWebsiteQuestionToHq::class, fn (SendWebsiteQuestionToHq $j): bool => str_contains($j->question, 'Sage Pastel')
        && ! str_contains($j->question, 'thabo@') && ! str_contains($j->question, '555') && str_contains($j->question, '[email]') && str_contains($j->question, '[phone]'));
});

it('gives prices only from the packages HQ publishes', function (): void {
    config(['uwh.website.packages' => json_encode([['key' => 'free', 'name' => 'Free', 'price_per_seat' => 0], ['key' => 'starter', 'name' => 'Starter', 'price_per_seat' => 19900]])]);
    $reply = ask('How much does it cost per person?');
    expect($reply['covered'])->toBeTrue()->and($reply['answer'])->toContain('Starter is R199 per person a month before VAT')->toContain('Free is free');
});

it('uses HQ’s published answers instead of the built-in ones', function (): void {
    config(['uwh.website.answers' => json_encode([['id' => 'abc12345', 'question' => 'Do you support Afrikaans?', 'answer' => 'The app is in English for now; Afrikaans and isiZulu are planned.']])]);
    expect(ask('Is it available in Afrikaans?'))->toMatchArray(['covered' => true, 'sources' => ['abc12345']]);
    expect(ask('Do I need a credit card for the free trial?')['covered'])->toBeFalse();
});

it('lets the AI word the answer from our facts only, and drops answers that cite nothing or say not covered', function (): void {
    config(['uwh.ai.anthropic_key' => 'test-key', 'uwh.ai.anthropic_url' => 'https://ai.test/v1']);
    $sent = [];
    $replies = ["Yes, you can try it free and no card is needed.\nSOURCES: [trial]", 'You get a free laptop with every package.', 'NOT_COVERED'];
    Http::fake(['ai.test/*' => function (Request $r) use (&$sent, &$replies) {
        $sent[] = $r->data();

        return Http::response(['content' => [['type' => 'text', 'text' => array_shift($replies)]]]);
    }]);

    expect(ask('Can I try it for free? Call me on +27 82 555 0199', [['role' => 'visitor', 'text' => 'Hi'], ['role' => 'bot', 'text' => 'Hello! Or mail lerato@example.co.za']]))
        ->toMatchArray(['covered' => true, 'answer' => 'Yes, you can try it free and no card is needed.', 'sources' => ['trial']]);
    expect($sent[0]['system'])->toContain('Use ONLY these facts')->toContain('[trial]')
        ->and(collect($sent[0]['messages'])->last()['content'])->not->toContain('555')->toContain('[phone]')
        ->and($sent[0]['messages'])->toHaveCount(3)
        ->and($sent[0]['messages'][1]['content'])->toBe('Hello! Or mail [email]'); // Sprint 31A: the browser's "bot" turns are redacted too

    expect(ask('Is there a free trial and do you give a laptop?')['covered'])->toBeFalse(); // cites none of our facts
    expect(ask('Do you give a free laptop on the trial?')['covered'])->toBeFalse(); // NOT_COVERED
});

it('books a demo on a working day without an account and emails the visitor', function (): void {
    $days = test()->getJson(sharedUrl('website/demo-days'))->assertOk()->json('data');
    expect(array_column($days, 'day'))->toBe(['2027-03-08', '2027-03-09', '2027-03-10', '2027-03-11', '2027-03-12']);

    test()->postJson(sharedUrl('website/demo-request'), ['name' => 'Thabo', 'email' => 'Thabo@Example.co.za', 'company' => 'Ekasi iT', 'day' => '2027-03-09', 'part' => 'morning', 'website' => ''])
        ->assertCreated()->assertJsonPath('message', 'Booked for Tuesday 9 March, in the morning. We’ll confirm the exact time within one working day.');
    Bus::assertDispatched(SendDemoRequestToHq::class, fn (SendDemoRequestToHq $j): bool => $j->request['email'] === 'thabo@example.co.za' && $j->request['part'] === 'morning');
    Notification::assertSentTo(new AnonymousNotifiable, DemoBooked::class, fn (DemoBooked $n, array $c, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'thabo@example.co.za');

    test()->postJson(sharedUrl('website/demo-request'), ['name' => 'Bot', 'email' => 'b@example.co.za', 'day' => '2027-03-09', 'part' => 'morning', 'website' => 'spam'])->assertUnprocessable();
    test()->postJson(sharedUrl('website/demo-request'), ['name' => 'Thabo', 'email' => 'thabo@example.co.za', 'day' => '2027-03-06', 'part' => 'morning', 'website' => ''])->assertUnprocessable();
    test()->postJson(sharedUrl('website/demo-request'), ['name' => 'Thabo', 'day' => '2027-03-09', 'part' => 'morning', 'website' => ''])->assertUnprocessable();
});

it('shows the status page HQ published (Sprint 31B)', function (): void {
    config(['uwh.website.status' => json_encode(['state' => 'ok', 'regions' => [['name' => 'South Africa (Johannesburg)', 'state' => 'ok']], 'incidents' => []])]);
    test()->getJson(sharedUrl('website/status'))->assertOk()->assertJsonPath('data.regions.0.state', 'ok');
});

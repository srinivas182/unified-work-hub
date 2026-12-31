<?php

declare(strict_types=1);

require_once __DIR__.'/../Inbox/helpers.php';

use App\Support\Ai\LanguageModel;
use App\Support\Ai\MeteredLanguageModel;
use App\Support\Http\ProblemException;
use App\Support\Security\AbuseReportLink;
use App\Support\Security\DisposableEmail;
use App\Support\Security\HumanCheck;
use App\Support\Security\Lookalike;
use App\Support\Security\SendingLimit;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Sprint 54B (ADR-0152): our platform can't easily be used to phish, spam or
 * run up costs, and people are warned about phishing that reaches them.
 */

it('spots names and email domains that imitate banks, government and brands, without catching ordinary names', function (string $name, ?string $brand): void {
    expect(Lookalike::name($name))->toBe($brand);
})->with([
    'a bank, plainly' => ['FNB', 'FNB'],
    'a bank with dots' => ['F.N.B', 'FNB'],
    'a bank with extra words' => ['Capitec Bank Rewards', 'Capitec'],
    'digits for letters' => ['Micr0soft Support', 'Microsoft'],
    'rn for m' => ['Absa Secure', 'Absa'],
    'a one-letter slip' => ['Nedbamk', 'Nedbank'],
    'government' => ['SARS eFiling Refunds', 'SARS'],
    'glued to a bait word' => ['netflixbilling', 'Netflix'],
    'an ordinary business' => ['Ekasi iT Solutions', null],
    'starts like a bank' => ['Absalom Plumbing', null],
    'a brand word, innocently' => ['Sage Wellness Spa', null],
    'metal, not meta' => ['Metaltech Engineering', null],
]);

it('tells the real brand domains from lookalikes', function (string $domain, ?string $brand): void {
    expect(Lookalike::domain($domain))->toBe($brand);
})->with([
    ['fnb.co.za', null], ['secure.absa.co.za', null], ['mail.google.com', null], ['ekasi.co.za', null], ['metaltech.co.za', null],
    ['fnb-secure.com', 'FNB'], ['paypa1.com', 'PayPal'], ['rnicrosoft.com', 'Microsoft'], ['capitec-online.net', 'Capitec'], ['fnb.co.za.verify-login.ru', 'FNB'],
]);

it('knows throwaway email services', function (): void {
    expect(DisposableEmail::is('x@mailinator.com'))->toBeTrue()
        ->and(DisposableEmail::is('x@eu.mailinator.com'))->toBeTrue()
        ->and(DisposableEmail::is('thandi@ekasi.co.za'))->toBeFalse()
        ->and(DisposableEmail::is('thandi@gmail.com'))->toBeFalse();
});

describe('sign-up and names', function (): void {
    beforeEach(function (): void {
        Notification::fake();
        config(['uwh.sign_up.mode' => 'open']);
    });

    function abuseSignUp(array $o = []): TestResponse
    {
        return test()->postJson('http://app.uwh.test/api/v1/sign-up', [...[
            'name' => 'Muzi Dlamini', 'email' => 'muzi@kasi-bakery.co.za', 'password' => 'a-long-and-careful-password-42',
            'company_name' => 'Kasi Bakery', 'accept_terms' => true,
        ], ...$o]);
    }

    it('refuses throwaway addresses and names that imitate a bank, and takes ordinary ones', function (): void {
        abuseSignUp(['email' => 'temp@yopmail.com'])->assertUnprocessable()->assertJsonPath('errors.email.0', 'Please use an email address you’ll keep. We send your account details there.');
        abuseSignUp(['company_name' => 'Capitec Secure Payments'])->assertUnprocessable()
            ->assertJsonPath('errors.company_name.0', fn (string $m): bool => str_starts_with($m, 'This name looks like Capitec'));
        abuseSignUp()->assertStatus(202);
    });

    it('asks for the human check on sign-up once HQ has set the keys', function (): void {
        config(['uwh.human_check.site_key' => '0x4AAA-site', 'uwh.human_check.secret' => 'secret']);
        Http::fake([HumanCheck::VERIFY_URL => fn ($r) => Http::response(['success' => $r['response'] === 'good-token'])]);

        abuseSignUp()->assertUnprocessable()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/human-check')->assertJsonPath('site_key', '0x4AAA-site');
        abuseSignUp(['human_check' => 'bad-token'])->assertUnprocessable();
        abuseSignUp(['human_check' => 'good-token'])->assertStatus(202);
    });
});

it('won’t rename a company to look like a brand unless the workspace is that brand', function (): void {
    $ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->ws = $ws;
    $this->origin = 'http://'.$ws->host();
    actAs($ws, $ws->owner);
    $company = $ws->companyId('Ekasi iT Solutions');
    api('PATCH', "companies/{$company}", ['name' => 'FNB Secure Payments'])->assertUnprocessable()
        ->assertJsonPath('errors.name.0', fn (string $m): bool => str_contains($m, 'looks like FNB'));
    api('PATCH', "companies/{$company}", ['name' => 'Ekasi IT'])->assertOk();
});

describe('phishing warnings in the inbox', function (): void {
    beforeEach(function (): void {
        Notification::fake();
        Storage::fake('local');
        $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
        $this->origin = 'http://'.$this->ws->host();
        $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
        actAs($this->ws, $this->ws->owner);
        $this->box = api('POST', 'inbox/mailboxes', ['company_id' => $this->ekasi, 'name' => 'Support', 'public_address' => 'info@ekasi.co.za'])->assertCreated()->json('data');
    });

    function openFirst(string $status = 'any'): array
    {
        $id = api('GET', "inbox/conversations?status={$status}")->assertOk()->json('data.0.id');

        return api('GET', "inbox/conversations/{$id}")->assertOk()->json('data');
    }

    it('warns about failed sender checks, a lookalike bank, a lookalike of our own domain, reply-to and disguised links', function (): void {
        fromEdge($this->box['address'], mimeEmail([
            'from' => 'FNB Fraud Desk <alerts@fnb-secure.com>',
            'headers' => ['Authentication-Results: mx.uwh.test; spf=fail smtp.mailfrom=fnb-secure.com; dkim=none; dmarc=fail header.from=fnb-secure.com', 'Reply-To: Desk <desk@collect-payments.ru>'],
            'html' => '<p>Your account is locked. <a href="https://collect-payments.ru/fnb">https://www.fnb.co.za/unlock</a></p>',
        ]))->assertStatus(202);

        // Failed sender checks also put it in Possible spam (57G).
        $message = openFirst('spam')['messages'][0];
        $kinds = array_column($message['safety'], 'kind');
        expect($kinds)->toBe(['sender_checks', 'lookalike_brand', 'reply_elsewhere', 'link_mismatch'])
            ->and($message['safety'][1]['text'])->toBe('The address fnb-secure.com looks like FNB, but it isn’t theirs.')
            ->and($message['safety'][3]['text'])->toBe('A link shows fnb.co.za but goes to collect-payments.ru.');
    });

    it('spots a lookalike of the company’s own domain and a brand name on an unrelated address', function (): void {
        fromEdge($this->box['address'], mimeEmail(['from' => 'Muzi <muzi@ekasl.co.za>']))->assertStatus(202);
        expect(array_column(openFirst()['messages'][0]['safety'], 'kind'))->toBe(['lookalike_own']);
    });

    it('reads Cloudflare’s ARC results for forwarding addresses', function (): void {
        fromEdge($this->box['address'], mimeEmail(['from' => 'Thabo <thabo@supplier.co.za>',
            'headers' => ['ARC-Authentication-Results: i=1; mx.cloudflare.net; dkim=fail header.d=supplier.co.za; dmarc=fail header.from=supplier.co.za policy.dmarc=none; spf=softfail']]))->assertStatus(202);
        expect(array_column(openFirst('spam')['messages'][0]['safety'], 'kind'))->toBe(['sender_checks']);
    });

    it('stays quiet for an ordinary email that passed its checks', function (): void {
        fromEdge($this->box['address'], mimeEmail(['headers' => ['Authentication-Results: mx.uwh.test; spf=pass; dkim=pass; dmarc=pass'],
            'html' => '<p>See <a href="https://client.co.za/plan">client.co.za/plan</a></p>']))->assertStatus(202);
        expect(openFirst()['messages'][0]['safety'])->toBe([]);
    });

    it('lets someone report phishing: marked, closed and audited', function (): void {
        fromEdge($this->box['address'], mimeEmail(['from' => 'SARS <refunds@sars-refund.co']))->assertStatus(202);
        $c = openFirst();
        api('POST', "inbox/conversations/{$c['id']}/messages/".'01890000-0000-7000-8000-000000000009/report-phishing')->assertNotFound();
        api('POST', "inbox/conversations/{$c['id']}/messages/{$c['messages'][0]['id']}/report-phishing")->assertOk();
        $after = api('GET', "inbox/conversations/{$c['id']}")->json('data');
        expect($after['status'])->toBe('closed')->and($after['messages'][0]['reported'])->toBeTrue();
    });
});

describe('sending', function (): void {
    beforeEach(function (): void {
        $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
        $this->sent = [];
        Event::listen(MessageSent::class, function (MessageSent $e): void {
            $this->sent[] = $e->message;
        });
    });

    function sendInWorkspace(string $groupId, string $to): void
    {
        app(TenantContextManager::class)->run(new TenantContext($groupId), fn () => Mail::raw('Your invoice is attached.', function ($m) use ($to): void {
            $m->to($to)->subject('Invoice')->from((string) config('mail.from.address'), 'Ekasi iT Solutions');
        }));
    }

    it('holds email over a new workspace’s daily cap and says so, then starts again the next day', function (): void {
        config(['uwh.sending.new_daily_limit' => 2]);
        $group = $this->ws->group->id;
        sendInWorkspace($group, 'a@client.co.za');
        sendInWorkspace($group, 'b@client.co.za');
        sendInWorkspace($group, 'c@client.co.za');
        expect($this->sent)->toHaveCount(2)->and(SendingLimit::pausedToday($group))->toBeTrue();

        $this->origin = 'http://'.$this->ws->host();
        actAs($this->ws, $this->ws->owner);
        api('GET', 'me')->assertOk()->assertJsonPath('data.sending_paused', true);

        $this->travel(1)->days();
        sendInWorkspace($group, 'd@client.co.za');
        expect($this->sent)->toHaveCount(3);
    });

    it('adds a signed “Report it” link to email sent from our address, which only verifies untampered', function (): void {
        sendInWorkspace($this->ws->group->id, 'a@client.co.za');
        $email = $this->sent[0];
        $link = (string) $email->getHeaders()->get('X-Report-Abuse')?->getBodyAsString();
        expect($link)->toStartWith('https://app.uwh.test/report-abuse?r=v1.')
            ->and((string) $email->getTextBody())->toContain('Didn’t expect this email? Report it: '.$link);

        $ref = substr($link, strpos($link, 'r=') + 2);
        expect(AbuseReportLink::verify($ref))->toBe($this->ws->group->id)
            ->and(AbuseReportLink::verify(substr($ref, 0, -2).'xx'))->toBeNull()
            ->and(AbuseReportLink::verify(AbuseReportLink::sign($this->ws->group->id, now()->subYears(2)->getTimestamp())))->toBeNull();
    });
});

it('caps AI requests per workspace each day', function (): void {
    config(['uwh.ai.daily_per_workspace' => 2]);
    $inner = new class implements LanguageModel
    {
        public function available(): bool
        {
            return true;
        }

        public function complete(string $system, array $messages, int $maxTokens = 4000): string
        {
            return 'ok';
        }
    };
    $tenancy = app(TenantContextManager::class);
    $model = new MeteredLanguageModel($inner, $tenancy);
    $run = fn () => $tenancy->run(new TenantContext('01890000-0000-7000-8000-000000000001'), fn (): string => $model->complete('s', []));
    expect($run())->toBe('ok')->and($run())->toBe('ok');
    expect($run)->toThrow(ProblemException::class);
    $this->travel(1)->days();
    expect($run())->toBe('ok');
});

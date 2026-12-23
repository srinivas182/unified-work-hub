<?php

declare(strict_types=1);

use App\Modules\Routing\Notifications\RulesToApprove;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 17 (ADR-0032): a company sets itself up from a few sentences.
 * Done when: a new company goes from description to working in under a day, without help.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->muzi = $this->ws->owner;
    $this->lerato = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->description = 'We install Wi-Fi and networks for schools and offices in Soweto, fix laptops and printers, and run support contracts with after-hours call-outs.';
});

function applyPlan(array $plan, string $companyId): array
{
    return api('POST', 'setup/apply', [
        'company_id' => $companyId,
        'pack' => $plan['pack'],
        'wording' => true,
        'job_types' => $plan['job_types'],
        'workflows' => array_column($plan['workflows'], 'key'),
        'routing_words' => $plan['routing_words'],
    ])->assertOk()->json('data');
}

it('goes from a description to a working company, with nothing running until people say so', function (): void {
    actAs($this->ws, $this->lerato);
    $plan = api('POST', 'setup/suggest', ['description' => $this->description])->assertOk()->json('data');
    expect($plan)->toMatchArray(['pack' => 'it-services', 'source' => 'words', 'dashboard' => 'company'])
        ->and($plan['why'])->toContain('“wi-fi”')
        ->and($plan['wording']['job.singular'])->toBe('ticket')
        ->and(collect($plan['job_types'])->pluck('name')->all())->toBe(['Support ticket', 'Project'])
        ->and(collect($plan['workflows'])->pluck('key')->all())->toBe(['urgent-job', 'whatsapp-enquiry', 'big-quote'])
        ->and(collect($plan['roles'])->pluck('role')->all())->toBe(['supervisor', 'staff', 'finance']);

    $results = applyPlan($plan, $this->ekasi);
    expect(collect($results)->every(fn (array $r): bool => $r['done']))->toBeTrue()
        ->and(collect($results)->pluck('part')->all())->toBe(['wording', 'job_type', 'job_type', 'module', 'module', 'workflow', 'workflow', 'workflow', 'routing']);

    // The company now talks its own language, has its job forms, and drafts to switch on.
    $company = collect(api('GET', 'companies')->json('data'))->firstWhere('id', $this->ekasi);
    expect($company['wording']['job.singular'])->toBe('ticket');
    $types = collect(api('GET', "companies/{$this->ekasi}/job-types")->json('data'))->keyBy('name');
    expect(collect($types['Support ticket']['fields'])->pluck('key')->all())->toBe(['site', 'contract', 'after_hours'])
        ->and(collect($types['Project']['statuses'])->pluck('key'))->toContain('quoted');
    $workflows = collect(api('GET', 'workflows')->json('data'))->where('company_id', $this->ekasi);
    expect($workflows)->toHaveCount(3)->and($workflows->pluck('status')->unique()->all())->toBe(['draft']);

    // Setting up again doesn't make copies.
    applyPlan($plan, $this->ekasi);
    expect(collect(api('GET', 'workflows')->json('data'))->where('company_id', $this->ekasi))->toHaveCount(3);

    // Working: a ticket with its details, and a workflow switched on after a test.
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Wi-Fi down in the staff room', 'priority' => 'urgent', 'job_type_id' => $types['Support ticket']['id'], 'custom_fields' => ['site' => 'Soweto Primary', 'contract' => 'Gold']])
        ->assertCreated()->json('data');
    expect($job['reference'])->toStartWith('EKA-');

    // The routing words wait for the group owner, who approves them.
    Notification::assertSentTo($this->muzi, RulesToApprove::class, fn (RulesToApprove $n): bool => $n->company === 'Ekasi iT Solutions');
    actAs($this->ws, $this->muzi);
    $rule = api('GET', 'routing/rules')->json('data.0');
    expect($rule)->toMatchArray(['active' => false, 'name' => 'Requests for Ekasi iT Solutions', 'proposed_by' => $this->lerato->name])
        ->and($rule['words'])->toContain('wi-fi');
    api('POST', "routing/rules/{$rule['id']}/approve")->assertOk()->assertJsonPath('data.active', true)->assertJsonPath('data.proposed_by', null);
});

it('lets the owner pick another pack, and only owners and admins set up', function (): void {
    actAs($this->ws, $this->tech);
    $plan = api('POST', 'setup/suggest', ['description' => 'We build mobile apps and websites for small businesses.'])->assertOk()->json('data');
    expect($plan['pack'])->toBe('software');
    api('POST', 'setup/apply', ['company_id' => $this->ekasi, 'pack' => 'software', 'wording' => false, 'job_types' => [], 'workflows' => [], 'routing_words' => []])->assertForbidden();

    actAs($this->ws, $this->lerato);
    expect(api('POST', 'setup/suggest', ['description' => 'We build mobile apps.', 'pack' => 'property'])->json('data'))
        ->toMatchArray(['pack' => 'property', 'source' => 'chosen', 'why' => 'You chose this pack.']);
    api('POST', 'setup/apply', ['company_id' => $this->julocode, 'pack' => 'software', 'wording' => false, 'job_types' => [], 'workflows' => [], 'routing_words' => []])->assertForbidden();
    api('POST', 'setup/apply', ['company_id' => $this->ekasi, 'pack' => 'nope', 'wording' => false, 'job_types' => [], 'workflows' => [], 'routing_words' => []])->assertUnprocessable();
});

it('asks Claude to pick the pack when AI is switched on, sending only the description', function (): void {
    config(['uwh.ai.anthropic_key' => 'test-key', 'uwh.ai.anthropic_url' => 'https://ai.test/v1']);
    $sent = [];
    Http::fake(['ai.test/*' => function (Request $r) use (&$sent) {
        $sent[] = $r->data();

        return Http::response(['content' => [['type' => 'text', 'text' => '{"pack": "property", "why": "You manage rental units for landlords.", "extra_fields": [{"label": "Access code", "type": "text"}, {"label": "Bad", "type": "select"}], "routing_words": ["Geyser", "leak"]}']]]);
    }]);

    actAs($this->ws, $this->lerato);
    $plan = api('POST', 'setup/suggest', ['description' => 'We look after 40 flats for landlords in Braamfontein.'])->assertOk()->json('data');
    expect($plan)->toMatchArray(['pack' => 'property', 'source' => 'ai', 'why' => 'You manage rental units for landlords.'])
        ->and(collect($plan['job_types'][0]['fields'])->pluck('key')->all())->toBe(['unit', 'tenant_phone', 'access_code'])
        ->and($plan['routing_words'])->toContain('geyser', 'leak');
    expect($sent)->toHaveCount(1)
        ->and($sent[0]['messages'][0]['content'])->toBe('We look after 40 flats for landlords in Braamfontein.');
});

it('remembers light or dark and finished tours, for each person only', function (): void {
    actAs($this->ws, $this->tech);
    expect(api('GET', 'me/preferences')->json('data'))->toMatchArray(['theme' => 'system', 'language' => 'en-ZA', 'tours_done' => []]);
    api('PUT', 'me/preferences', ['theme' => 'dark', 'tours_done' => ['staff', 'staff']])->assertOk()->assertJsonPath('data.theme', 'dark')->assertJsonPath('data.tours_done', ['staff']);
    api('PUT', 'me/preferences', ['theme' => 'purple'])->assertUnprocessable();

    actAs($this->ws, $this->lerato);
    expect(api('GET', 'me/preferences')->json('data.theme'))->toBe('system');
});

it('gives each company its own app icon and home-screen name', function (): void {
    $manifest = $this->withHeader('Origin', $this->origin)->get($this->ws->companyUrl('Ekasi iT Solutions', 'workspace/manifest.webmanifest'))->assertOk();
    expect($manifest->headers->get('Content-Type'))->toBe('application/manifest+json');
    $data = json_decode((string) $manifest->getContent(), true);
    expect($data['name'])->toBe('Ekasi iT Solutions')->and($data['display'])->toBe('standalone')->and(end($data['icons'])['type'])->toBe('image/svg+xml');

    $icon = $this->get($this->ws->companyUrl('Ekasi iT Solutions', 'workspace/icon.svg'))->assertOk();
    expect($icon->headers->get('Content-Type'))->toBe('image/svg+xml')
        ->and((string) $icon->getContent())->toContain('>E</text>');
});

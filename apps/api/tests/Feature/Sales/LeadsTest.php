<?php

declare(strict_types=1);

require_once __DIR__.'/../Inbox/helpers.php';

use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Inbox\Events\WhatsAppActionPressed;
use App\Modules\Sales\Services\FollowUps;
use App\Support\Ai\LanguageModel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

/** Records WhatsApp sends instead of calling Meta. */
final class FakeWhatsAppActions implements WhatsAppActions
{
    public array $sent = [];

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
    Storage::fake('local');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->lead = $this->ws->addMember('job_lead', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    $box = api('POST', 'inbox/mailboxes', ['company_id' => $this->ekasi, 'name' => 'Sales'])->json('data');
    fromEdge($box['address'], mimeEmail([
        'from' => 'Lindiwe Zulu <lindiwe@baralogistics.co.za>', 'subject' => 'Quote please', 'id' => 'q1@bara.co.za',
        'text' => "Hi, we need CCTV for our Germiston warehouse, 12 cameras. Budget is about R38 000.\nLindiwe",
    ]))->assertStatus(202);
    $this->conversation = api('GET', 'inbox/conversations')->json('data.0.id');
});

it('suggests a lead from the message without AI, then adds it to the board and the client list in one tap', function (): void {
    actAs($this->ws, $this->lead);
    $draft = api('GET', "inbox/conversations/{$this->conversation}/lead-draft")->assertOk()->json('data');
    expect($draft)->toMatchArray(['title' => 'Quote please', 'client_name' => 'Lindiwe Zulu', 'value_minor' => 3800000, 'from_ai' => false, 'company_id' => $this->ekasi]);

    $deal = api('POST', "inbox/conversations/{$this->conversation}/lead", ['title' => 'CCTV for the Germiston warehouse', 'client_name' => 'Bara Logistics', 'value_minor' => 3800000])
        ->assertCreated()->json('data');
    api('POST', "inbox/conversations/{$this->conversation}/lead", ['title' => 'Again', 'client_name' => 'Bara', 'value_minor' => 1])->assertStatus(409);

    expect(api('GET', "inbox/conversations/{$this->conversation}")->json('data.deal_id'))->toBe($deal['id']);
    $first = collect(api('GET', "sales/board?company_id={$this->ekasi}")->json('data.stages'))->first();
    expect($first['deals'][0])->toMatchArray(['title' => 'CCTV for the Germiston warehouse', 'value_minor' => 3800000, 'source' => ['module' => 'inbox', 'id' => $this->conversation]])
        ->and($first['deals'][0]['client']['name'])->toBe('Bara Logistics');
    // The client is found by email next time, so the page shows the email and the deal together.
    $client = collect(api('GET', 'clients')->json('data'))->firstWhere('name', 'Bara Logistics');
    expect($client['emails'])->toBe(['lindiwe@baralogistics.co.za']);
    expect(collect(api('GET', "clients/{$client['id']}")->json('data.timeline'))->pluck('kind')->all())->toContain('email', 'deal');
});

it('lets the AI suggest the lead, but never saves until a person confirms', function (): void {
    app()->instance(LanguageModel::class, new class implements LanguageModel
    {
        public function available(): bool
        {
            return true;
        }

        public function complete(string $system, array $messages, int $maxTokens = 4000): string
        {
            return '{"title": "CCTV for Germiston warehouse", "client_name": "Bara Logistics", "value_rand": 38000}';
        }
    });
    actAs($this->ws, $this->lead);
    expect(api('GET', "inbox/conversations/{$this->conversation}/lead-draft")->json('data'))
        ->toMatchArray(['title' => 'CCTV for Germiston warehouse', 'client_name' => 'Bara Logistics', 'value_minor' => 3800000, 'from_ai' => true]);
    expect(collect(api('GET', "sales/board?company_id={$this->ekasi}")->json('data.stages'))->sum('count'))->toBe(0);
});

it('lets only people who manage deals add leads', function (): void {
    actAs($this->ws, $this->tech);
    api('POST', "inbox/conversations/{$this->conversation}/lead", ['title' => 'CCTV', 'client_name' => 'Bara', 'value_minor' => 0])->assertForbidden();
});

it('reminds the owner on WhatsApp with buttons, and "remind me tomorrow" holds until then', function (): void {
    $whatsapp = new FakeWhatsAppActions;
    app()->instance(WhatsAppActions::class, $whatsapp);
    $this->lead->forceFill(['phone' => '+27825550111', 'phone_verified_at' => now()])->save();
    actAs($this->ws, $this->lead);
    Carbon::setTestNow('2026-12-01 09:00');
    $deal = api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'CCTV', 'value_minor' => 3800000])->json('data');
    Carbon::setTestNow('2026-12-03 09:00');

    $run = fn () => asPerson($this->ws, $this->lead->id, fn () => app(FollowUps::class)->run());
    expect($run())->toBe(1);
    expect($whatsapp->sent[0])->toMatchArray(['toPhone' => '+27825550111', 'template' => 'uwh_sales_follow_up'])
        ->and($whatsapp->sent[0]['buttons'])->toBe(["uwh:sal:{$deal['id']}:d" => 'Done, followed up', "uwh:sal:{$deal['id']}:t" => 'Remind me tomorrow']);

    // Someone else's number can't snooze it.
    event(new WhatsAppActionPressed($this->ws->group->id, $this->ekasi, '+27820000000', "uwh:sal:{$deal['id']}:t"));
    expect($whatsapp->replies[0])->toStartWith('This follow-up was for someone else');

    event(new WhatsAppActionPressed($this->ws->group->id, $this->ekasi, '+27825550111', "uwh:sal:{$deal['id']}:t"));
    expect($whatsapp->replies[1])->toBe('OK, I’ll remind you about “CCTV” tomorrow.');
    expect($run())->toBe(0);
    Carbon::setTestNow('2026-12-04 09:05');
    expect($run())->toBe(1);
    Carbon::setTestNow();
});

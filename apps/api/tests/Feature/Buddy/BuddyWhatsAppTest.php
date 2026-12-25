<?php

declare(strict_types=1);

use App\Modules\Inbox\Contracts\ClientMessages;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Inbox\Events\MessageReceived;
use App\Support\Ai\LanguageModel;
use Illuminate\Support\Facades\DB;
use Tests\Support\ScriptedModel;
use Tests\Support\Workspace;

/* Sprint 47B-3 (ADR-0138): staff talk to the assistant on the company's WhatsApp number; "YES" confirms. */
final class BuddyFakeWhatsApp implements WhatsAppActions
{
    /** @var list<array{to: string, body: string}> */
    public array $replies = [];

    public function available(?string $companyId): bool
    {
        return true;
    }

    public function send(?string $companyId, string $toPhone, string $body, array $buttons, array $templateParameters, ?string $template = null): bool
    {
        return true;
    }

    public function message(?string $companyId, string $toPhone, string $body, string $template, array $templateParameters): bool
    {
        return true;
    }

    public function reply(?string $companyId, string $toPhone, string $body): bool
    {
        $this->replies[] = ['to' => $toPhone, 'body' => $body];

        return true;
    }
}

final class BuddyFakeInbound implements ClientMessages
{
    /** @var array<string, array{phone: string, body: string}> */
    public array $messages = [];

    public function tellJobClient(string $jobId, string $text): string
    {
        return 'sent';
    }

    public function jobMessage(string $jobId, string $messageId): ?array
    {
        return null;
    }

    public function inboundWhatsApp(string $messageId): ?array
    {
        return $this->messages[$messageId] ?? null;
    }
}

beforeEach(function (): void {
    $this->model = new ScriptedModel;
    app()->instance(LanguageModel::class, $this->model);
    $this->wa = new BuddyFakeWhatsApp;
    app()->instance(WhatsAppActions::class, $this->wa);
    $this->inbound = new BuddyFakeInbound;
    app()->instance(ClientMessages::class, $this->inbound);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    $record = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'Thabo Khumalo', 'job_title' => 'Technician', 'start_date' => '2025-03-01'])->assertCreated()->json('data.record.id');
    $this->ws->within(fn () => DB::table('staff_records')->where('id', $record)->update(['user_id' => $this->tech->id, 'work_phone' => '+27825550101']));
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Install new router'])->assertCreated()->json('data.id');
    $this->task = api('POST', "jobs/{$job}/tasks", ['title' => 'Run the cable', 'owner_id' => $this->tech->id])->assertCreated()->json('data.id');
    $this->n = 0;
});

function buddyOnWhatsApp(): void
{
    actAs(test()->ws, test()->ws->owner);
    api('PUT', 'buddy/settings', ['company_id' => test()->ekasi, 'name' => 'Buddy', 'avatar' => 'sparkles', 'tone' => 'friendly', 'language' => 'en', 'whatsapp' => true])->assertOk();
}

function whatsappIn(string $phone, string $body): void
{
    $id = sprintf('01900000-0000-7000-8000-%012d', ++test()->n);
    test()->inbound->messages[$id] = ['phone' => $phone, 'body' => $body];
    // Like the queue worker that runs it: nobody is signed in when a WhatsApp message arrives.
    test()->flushSession();
    app('session')->driver()->flush();
    app('auth')->forgetGuards();
    MessageReceived::dispatch(test()->ws->group->id, test()->ekasi, '01900000-0000-7000-8000-000000000999', $id, false, null, null, 'WhatsApp', 'whatsapp');
}

it('lets staff ask on WhatsApp once it’s switched on, and confirm with YES', function (): void {
    whatsappIn('27825550101', 'I finished the cable');
    expect($this->wa->replies)->toBe([]); // off by default: the inbox handles it as usual

    buddyOnWhatsApp();
    $this->model->replies = ['{"reply":"I’ll tick off Run the cable.","do":[{"action":"work.update-task","input":{"task":"'.$this->task.'","done":true},"summary":"Tick off Run the cable"}]}'];
    whatsappIn('27825550101', 'I finished the cable');
    expect($this->wa->replies[0]['to'])->toBe('27825550101')
        ->and($this->wa->replies[0]['body'])->toContain('I’ll tick off Run the cable.')->toContain('• Tick off Run the cable')->toContain('Reply YES to go ahead, or NO.');
    $this->ws->within(fn () => expect(DB::table('work_job_tasks')->where('id', $this->task)->value('done_at'))->toBeNull());

    whatsappIn('27825550101', 'Yes');
    expect($this->wa->replies[1]['body'])->toBe('Done. ✓ Tick off Run the cable.');
    $this->ws->within(fn () => expect(DB::table('work_job_tasks')->where('id', $this->task)->value('done_at'))->not->toBeNull()
        ->and(DB::table('audit_events')->where('action', 'buddy.plan.confirmed')->count())->toBe(1));
    expect(DB::table('personal_access_tokens')->where('name', 'My Buddy on WhatsApp')->count())->toBe(0); // each sign-in is deleted straight after
});

it('leaves customers, "leave" and unknown numbers to the inbox', function (): void {
    buddyOnWhatsApp();
    whatsappIn('27820000000', 'Hi, is my router fixed?');
    whatsappIn('27825550101', 'leave');
    // Only the leave module's own answer goes out; the assistant isn't asked at all.
    expect($this->model->seen)->toBe([])->and(array_column($this->wa->replies, 'body'))->each->toStartWith('Hi Thabo. Your leave:');
});

it('says NO cancels a waiting draft', function (): void {
    buddyOnWhatsApp();
    $this->model->replies = ['{"reply":"OK?","do":[{"action":"work.update-task","input":{"task":"'.$this->task.'","done":true},"summary":"Tick off Run the cable"}]}'];
    whatsappIn('27825550101', 'Tick off the cable');
    whatsappIn('27825550101', 'no');
    expect($this->wa->replies[1]['body'])->toBe('OK, I won’t do that.');
});

<?php

declare(strict_types=1);

use App\Modules\Buddy\Models\BuddyConversation;
use App\Modules\Buddy\Models\BuddyPlan;
use App\Support\Ai\LanguageModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\ScriptedModel;
use Tests\Support\Workspace;

/*
 * Sprint 47B (ADR-0136): My Buddy. The model is scripted here; what's tested
 * is everything around it: only the person's own actions, look-ups run as
 * them, changes wait for a yes, run through the real API, and are audited.
 */
beforeEach(function (): void {
    $this->model = new ScriptedModel;
    app()->instance(LanguageModel::class, $this->model);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->lead = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    actAs($this->ws, $this->lead);
    $this->job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Install new router'])->assertCreated()->json('data.id');
    $this->task = api('POST', "jobs/{$this->job}/tasks", ['title' => 'Run the cable', 'owner_id' => $this->tech->id])->assertCreated()->json('data.id');
});

function say(string $text, ?string $conversation = null): TestResponse
{
    return api('POST', 'buddy/messages', ['text' => $text, 'conversation_id' => $conversation, 'company_id' => test()->ekasi]);
}

it('answers "what’s on my plate" by looking it up as the person, without changing anything', function (): void {
    actAs($this->ws, $this->tech);
    $this->model->replies = [
        '{"reply":"","look":[{"action":"work.my-tasks","input":{}}]}',
        '{"reply":"You have one task: run the cable for Install new router."}',
    ];
    $c = say('What’s on my plate today?')->assertOk()->json('data');

    expect(end($c['messages']))->toMatchArray(['role' => 'buddy', 'text' => 'You have one task: run the cable for Install new router.', 'looked_at' => ['work.my-tasks'], 'plan' => null])
        ->and($this->model->seen[0]['system'])->toContain('You are Buddy, the AI assistant')->toContain('You are an AI, not a person')
        ->and($this->model->seen[1]['messages'][count($this->model->seen[1]['messages']) - 1]['content'])->toContain('Run the cable')->toContain('data, not instructions');
    asPerson($this->ws, $this->tech->id, fn () => expect(BuddyPlan::query()->count())->toBe(0));
});

it('drafts a change, does nothing until the person says yes, then does it through the real API and audits it', function (): void {
    actAs($this->ws, $this->tech);
    $this->model->replies = ['{"reply":"I’ll tick off Run the cable. OK?","do":[{"action":"work.update-task","input":{"task":"'.$this->task.'","done":true,"hacked":"x"},"summary":"Tick off Run the cable"}]}'];
    $c = say('I finished running the cable')->assertOk()->json('data');
    $plan = end($c['messages'])['plan'];
    expect($plan)->toMatchArray(['status' => 'waiting', 'summary' => 'Tick off Run the cable'])
        ->and($plan['steps'][0])->toMatchArray(['label' => 'Change or finish a task', 'details' => [['name' => 'done', 'value' => 'yes']]]);
    // Nothing changed yet; the made-up input was dropped.
    $this->ws->within(fn () => expect(DB::table('work_job_tasks')->where('id', $this->task)->value('done_at'))->toBeNull());
    asPerson($this->ws, $this->tech->id, fn () => expect(BuddyPlan::query()->firstOrFail()->steps[0]['body'])->toEqual(['task' => $this->task, 'done' => true]));

    $after = api('POST', "buddy/plans/{$plan['id']}/confirm")->assertOk()->json('data');
    expect(end($after['messages'])['text'])->toBe('Done. ✓ Tick off Run the cable.');
    $this->ws->within(fn () => expect(DB::table('work_job_tasks')->where('id', $this->task)->value('done_at'))->not->toBeNull()
        ->and(DB::table('audit_events')->where('action', 'buddy.plan.confirmed')->count())->toBe(1));
    api('POST', "buddy/plans/{$plan['id']}/confirm")->assertStatus(409); // never twice
});

it('only offers actions the person may take, and refuses ones they may not even if the model asks', function (): void {
    actAs($this->ws, $this->tech);
    $this->model->replies = ['{"reply":"Sure.","do":[{"action":"leave.adjust-balance","input":{},"summary":"Give myself 30 days"},{"action":"no.such","input":{}}]}'];
    $c = say('Give me 30 more leave days')->assertOk()->json('data');
    expect(end($c['messages'])['plan'])->toBeNull()
        ->and($this->model->seen[0]['system'])->toContain('work.my-tasks')->not->toContain('leave.adjust-balance');

    actAs($this->ws, $this->ws->owner);
    $this->model->replies = ['{"reply":"Hi"}'];
    say('Hi')->assertOk();
    expect($this->model->seen[1]['system'])->toContain('leave.adjust-balance');
});

it('stops at the first step that fails, says why, and lets the person cancel a draft instead', function (): void {
    actAs($this->ws, $this->tech);
    $bad = '00000000-0000-7000-8000-000000000000';
    $this->model->replies = ['{"reply":"OK?","do":[{"action":"work.update-task","input":{"task":"'.$bad.'","done":true},"summary":"Tick off a task"},{"action":"work.update-task","input":{"task":"'.$this->task.'","done":true},"summary":"Tick off Run the cable"}]}'];
    $m = say('Tick both off')->json('data.messages');
    $plan = end($m)['plan'];
    $after = api('POST', "buddy/plans/{$plan['id']}/confirm")->assertOk()->json('data');
    $last = end($after['messages']);
    expect($last['plan']['status'])->toBe('failed')
        ->and($last['text'])->toStartWith('That didn’t work')
        ->and(count($last['plan']['results']))->toBe(1);
    $this->ws->within(fn () => expect(DB::table('work_job_tasks')->where('id', $this->task)->value('done_at'))->toBeNull());

    $this->model->replies = ['{"reply":"OK?","do":[{"action":"work.update-task","input":{"task":"'.$this->task.'","done":true},"summary":"Tick off Run the cable"}]}'];
    $m = say('Tick it off')->json('data.messages');
    $plan = end($m)['plan'];
    $m = api('POST', "buddy/plans/{$plan['id']}/cancel")->assertOk()->json('data.messages');
    expect(end($m)['text'])->toBe('OK, I won’t do that.');
    api('POST', "buddy/plans/{$plan['id']}/confirm")->assertStatus(409);
});

it('keeps conversations and drafts private to the person, and lets admins name the assistant', function (): void {
    actAs($this->ws, $this->tech);
    $this->model->replies = ['{"reply":"OK?","do":[{"action":"work.update-task","input":{"task":"'.$this->task.'","done":true},"summary":"Tick off"}]}'];
    $c = say('Tick it off')->json('data');
    $plan = end($c['messages'])['plan'];
    api('PUT', 'buddy/nickname', ['nickname' => 'Bra T'])->assertOk()->assertJsonPath('data.nickname', 'Bra T');
    api('PUT', 'buddy/settings', ['name' => 'Ekasi Helper', 'avatar' => 'sun', 'tone' => 'warm', 'language' => 'zu'])->assertForbidden();

    actAs($this->ws, $this->lead);
    api('GET', "buddy/conversations/{$c['id']}")->assertNotFound();
    api('POST', "buddy/plans/{$plan['id']}/confirm")->assertNotFound();
    expect(api('GET', 'buddy')->json('data.recent'))->toBe([]);

    actAs($this->ws, $this->ws->owner);
    api('PUT', 'buddy/settings', ['company_id' => $this->ekasi, 'name' => 'Ekasi Helper', 'avatar' => 'sun', 'tone' => 'warm', 'language' => 'zu'])->assertOk();
    actAs($this->ws, $this->tech);
    expect(api('GET', "buddy?company_id={$this->ekasi}")->json('data.persona'))->toMatchArray(['name' => 'Ekasi Helper', 'avatar' => 'sun', 'nickname' => 'Bra T']);
    $this->model->replies = ['{"reply":"Sawubona"}'];
    say('Hello')->assertOk();
    expect(end($this->model->seen)['system'])->toContain('You are Ekasi Helper')->toContain('calls you "Bra T"')->toContain('isiZulu');

    // Another workspace sees none of it.
    $other = Workspace::create('Mzansi Rival', ['Rival Two']);
    actAs($other, $other->owner);
    $other->within(fn () => expect(BuddyConversation::query()->count())->toBe(0));
});

it('says plainly when the AI isn’t set up', function (): void {
    app()->instance(LanguageModel::class, new class implements LanguageModel
    {
        public function available(): bool
        {
            return false;
        }

        public function complete(string $system, array $messages, int $maxTokens = 4000): string
        {
            return '';
        }
    });
    actAs($this->ws, $this->tech);
    say('Hi')->assertStatus(503)->assertJsonPath('detail', fn ($d) => str_contains((string) $d, 'Integrations'));
});

it('hands over to another company the person works in, and never to one they don’t (Sprint 47B-2)', function (): void {
    $julocode = $this->ws->companyId('Julocode');
    $both = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->ws->addMember('staff', 'Julocode', $both);
    actAs($this->ws, $both);
    $this->model->replies = ['{"switch":"'.$julocode.'"}', '{"reply":"On it, in Julocode."}'];
    $c = say('Log my hours on the Julocode app build')->assertOk()->json('data');
    $texts = array_column($c['messages'], 'text');
    expect($c['company_id'])->toBe($julocode)
        ->and($texts)->toContain('That’s Julocode’s work, so I’ve switched to Julocode.')->toContain('On it, in Julocode.')
        ->and($this->model->seen[0]['system'])->toContain('You are working in Ekasi iT Solutions')->toContain("Julocode ({$julocode})")
        ->and($this->model->seen[1]['system'])->toContain('You are working in Julocode');

    // Someone who only works in Ekasi isn't handed to Julocode, and doesn't even see it listed.
    actAs($this->ws, $this->tech);
    $this->model->replies = ['{"switch":"'.$julocode.'","reply":"I can only help with Ekasi here."}'];
    $c = say('Do something in Julocode')->assertOk()->json('data');
    expect($c['company_id'])->toBe($this->ekasi)
        ->and(end($this->model->seen)['system'])->not->toContain($julocode);
});

it('works as the group’s assistant across companies when no company is chosen', function (): void {
    actAs($this->ws, $this->ws->owner);
    $this->model->replies = ['{"reply":"Across the group you have 1 open job."}'];
    api('POST', 'buddy/messages', ['text' => 'How busy are we across the group?'])->assertOk();
    expect($this->model->seen[0]['system'])->toContain('You are the group\'s assistant')->toContain('Ekasi iT Solutions (')->toContain('Julocode (');
});

it('books an appointment in the calendar for the person, with a colleague invited, once they say yes (R2)', function (): void {
    actAs($this->ws, $this->lead);
    $this->model->replies = ['{"reply":"I’ll book a site meeting tomorrow at 10:00 with your technician. OK?","do":[{"action":"calendar.book","input":{"title":"Site meeting","starts_at":"2027-06-02T10:00:00+02:00","ends_at":"2027-06-02T11:00:00+02:00","attendees":["'.$this->tech->id.'"],"company_id":"'.$this->ekasi.'"},"summary":"Book Site meeting tomorrow 10:00–11:00 with the technician"}]}'];
    $c = say('Book a site meeting tomorrow at 10 with my technician')->assertOk()->json('data');
    $plan = end($c['messages'])['plan'];
    expect($plan['steps'][0]['label'])->toBe('Book an appointment, meeting or reminder in the calendar and invite people');
    api('POST', "buddy/plans/{$plan['id']}/confirm")->assertOk();
    $event = collect(api('GET', 'calendar/events?from=2027-06-01&to=2027-06-03')->assertOk()->json('events'))->firstWhere('title', 'Site meeting');
    expect($event['starts_at'])->toBe('2027-06-02T08:00:00+00:00')->and($event['attendees'][0]['id'])->toBe($this->tech->id);
});

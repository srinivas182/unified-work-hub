<?php

declare(strict_types=1);

use App\Modules\Inbox\Models\Attachment;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Models\Message;
use App\Modules\Work\Notifications\JobAssignedToYou;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    config(['uwh.ai.anthropic_key' => 'sk-ant-test', 'uwh.ai.transcribe_url' => 'https://stt.example/v1', 'uwh.ai.transcribe_key' => 'stt-key']);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->owner = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->ai = [];
    $this->answers = [];
    Http::fake(function (Request $r) {
        if (str_ends_with($r->url(), '/audio/transcriptions')) {
            return Http::response(['text' => 'When an urgent job comes in, message the client that we are on it, give the job owner a task to call them within half an hour, and if it is still open after two hours, tell the supervisors.']);
        }
        if (str_ends_with($r->url(), '/messages')) {
            $this->ai[] = $r->data();

            return Http::response(['content' => [['type' => 'text', 'text' => array_shift($this->answers) ?? '{}']]]);
        }

        return Http::response([], 500);
    });
});

function goodDraft(): string
{
    return 'Here you go: '.json_encode(['name' => 'Urgent jobs', 'steps' => [
        ['id' => 'start', 'type' => 'trigger', 'event' => 'job.created', 'conditions' => [['field' => 'job.priority', 'op' => 'is', 'value' => 'urgent']], 'next' => 'tell'],
        ['id' => 'tell', 'type' => 'message', 'to' => 'client', 'text' => 'We’re on it: {{job.reference}}.', 'next' => 'call'],
        ['id' => 'call', 'type' => 'task', 'title' => 'Call the client about {{job.reference}}', 'assign' => ['kind' => 'job_owner'], 'due_in_minutes' => 30, 'next' => 'late'],
        ['id' => 'late', 'type' => 'escalation', 'after_minutes' => 120, 'to' => [['kind' => 'role', 'role' => 'supervisor']], 'text' => 'Still open after two hours.', 'next' => null],
    ]]);
}

it('turns a voice note into a correct draft that the owner checks and switches on', function (): void {
    // The model's first answer loops back on itself; it is told why and fixes it.
    $loop = json_decode(substr(goodDraft(), strlen('Here you go: ')), true);
    $loop['steps'][3]['next'] = 'tell';
    $this->answers = [json_encode($loop), goodDraft()];

    actAs($this->ws, $this->owner);
    $res = $this->withHeader('Origin', $this->origin)->post($this->ws->url('workflows/drafts/voice'), [
        'company_id' => $this->ekasi, 'audio' => UploadedFile::fake()->create('note.webm', 300, 'audio/webm'),
    ], ['Accept' => 'application/json'])->assertCreated()->json();

    expect($res['transcript'])->toStartWith('When an urgent job comes in')
        ->and($res['builder_url'])->toBe("/workflows/{$res['data']['id']}/builder")
        ->and($res['data']['status'])->toBe('draft')
        ->and($res['data']['draft']['notes'])->toStartWith('Drafted from a voice note: “When an urgent job')
        ->and($res['data']['draft']['definition']['steps'][2]['ui'])->toBe(['x' => 40, 'y' => 350])
        ->and($res['data']['draft_summary'])->toBe('When a job is created and priority is urgent: message the client, then give the job owner a task (“Call the client about [job number]”), then if it’s still open after 2 h, escalate to supervisors.');

    // The model saw the request and the company's vocabulary, and the second time, why the first draft was refused.
    expect($this->ai)->toHaveCount(2)
        ->and($this->ai[0]['system'])->toContain('This company\'s statuses: to-do ("To do")')
        ->and($this->ai[0]['messages'][0]['content'])->toContain('When an urgent job comes in')
        ->and($this->ai[1]['messages'][2]['content'])->toContain('leads back to itself');

    // Nothing runs until the owner switches it on.
    $wf = $res['data']['id'];
    api('POST', "workflows/{$wf}/test", ['job' => ['priority' => 'urgent']])->assertOk()->assertJsonPath('data.starts', true);
    api('POST', "workflows/{$wf}/publish")->assertOk()->assertJsonPath('data.status', 'on');

    // A change by text keeps the rest.
    $changed = json_decode(substr(goodDraft(), strlen('Here you go: ')), true);
    $changed['steps'][3]['after_minutes'] = 60;
    $this->answers = [json_encode($changed)];
    api('POST', 'workflows/drafts/text', ['workflow_id' => $wf, 'text' => 'Make the escalation after one hour instead'])->assertOk()
        ->assertJsonPath('data.draft.definition.steps.3.after_minutes', 60)->assertJsonPath('data.status', 'on')->assertJsonPath('data.version', 1);
    expect($this->ai[2]['messages'][0]['content'])->toContain('Here is the current workflow');
});

it('drafts from a WhatsApp voice note in the inbox', function (): void {
    Storage::fake('local');
    config(['uwh.inbox.attachments_disk' => 'local']);
    $this->answers = [goodDraft()];
    $attachment = $this->ws->within(function (): string {
        $box = Mailbox::create(['company_id' => $this->ekasi, 'name' => 'WhatsApp', 'kind' => 'whatsapp', 'address' => '+27825550101', 'status' => 'active', 'external_id' => '1', 'account_id' => '2', 'credentials' => []]);
        $c = Conversation::create(['company_id' => $this->ekasi, 'mailbox_id' => $box->id, 'subject' => 'Voice note', 'status' => 'open', 'channel' => 'whatsapp', 'thread_key' => '27820000002', 'contact_phone' => '+27820000002', 'message_count' => 1, 'last_message_at' => now()]);
        $m = Message::create(['company_id' => $this->ekasi, 'conversation_id' => $c->id, 'mailbox_id' => $box->id, 'direction' => 'in', 'from_email' => '', 'from_phone' => '+27820000002', 'kind' => 'audio', 'subject' => 'Voice note', 'sent_at' => now()]);
        Storage::disk('local')->put('inbox/voice.ogg', 'OggS-fake');

        return Attachment::create(['company_id' => $this->ekasi, 'message_id' => $m->id, 'name' => 'voice.ogg', 'mime' => 'audio/ogg', 'size' => 9, 'path' => 'inbox/voice.ogg'])->id;
    });

    actAs($this->ws, $this->owner);
    api('POST', 'workflows/drafts/inbox-audio', ['attachment_id' => $attachment, 'company_id' => $this->ekasi])->assertCreated()->assertJsonPath('data.name', 'Urgent jobs');

    // Staff can't make drafts.
    actAs($this->ws, $this->tech);
    $this->answers = [goodDraft()];
    api('POST', 'workflows/drafts/text', ['company_id' => $this->ekasi, 'text' => 'When an urgent job comes in, tell the supervisor'])->assertForbidden();
});

it('says so plainly when AI is not switched on', function (): void {
    config(['uwh.ai.anthropic_key' => null]);
    actAs($this->ws, $this->owner);
    api('POST', 'workflows/drafts/text', ['company_id' => $this->ekasi, 'text' => 'When an urgent job comes in, tell the supervisor'])
        ->assertStatus(503)->assertJsonPath('title', 'AI isn’t switched on yet');
    expect($this->ai)->toBe([]);
});

it('keeps custom fields on job types, checks their values, and uses rand in rules', function (): void {
    // The starter job type is group-wide, so the group owner adds the fields.
    actAs($this->ws, $this->ws->owner);
    $type = api('GET', "companies/{$this->ekasi}/job-types")->json('data.0');
    api('PUT', "job-types/{$type['id']}", [
        'name' => $type['name'], 'statuses' => $type['statuses'], 'default_status' => $type['default_status'],
        'fields' => [
            ['key' => 'quote_amount', 'label' => 'Quote amount', 'type' => 'money'],
            ['key' => 'site', 'label' => 'Site', 'type' => 'select', 'options' => ['Soweto', 'Sandton'], 'required' => true],
        ],
    ])->assertOk()->assertJsonPath('data.fields.1.options', ['Soweto', 'Sandton']);
    actAs($this->ws, $this->owner);

    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Wi-Fi'])->assertUnprocessable()->assertJsonPath('errors', ['custom_fields.site' => ['Site is needed.']]);
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Wi-Fi', 'custom_fields' => ['site' => 'Durban']])->assertUnprocessable();
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Wi-Fi', 'custom_fields' => ['site' => 'Soweto', 'quote_amount' => 18500000]])->assertCreated()->json('data');
    api('PATCH', "jobs/{$job['id']}", ['custom_fields' => ['quote_amount' => 9900000]])->assertOk();
    expect(api('GET', "jobs/{$job['id']}")->json('data.custom_fields'))->toBe(['site' => 'Soweto', 'quote_amount' => 9900000]);
    api('PATCH', "jobs/{$job['id']}", ['custom_fields' => ['colour' => 'red']])->assertUnprocessable();

    // Wording: a legal practice says "matter".
    $this->ws->within(fn () => DB::table('companies')->where('id', $this->ekasi)->update(['wording' => json_encode(['job.singular' => 'matter'])]));
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Lease review', 'owner_id' => $this->tech->id, 'custom_fields' => ['site' => 'Sandton']])->assertCreated();
    Notification::assertSentTo($this->tech, JobAssignedToYou::class, fn (JobAssignedToYou $n): bool => $n->word === 'matter');
    expect(api('GET', 'companies')->json('wording_presets.legal.terms.job.singular'))->toBeNull()
        ->and(api('GET', 'companies')->json('wording_presets.legal.terms')['job.singular'])->toBe('matter');
});

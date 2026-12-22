<?php

declare(strict_types=1);

use App\Modules\Workflows\Notifications\WorkflowNotice;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->owner = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->owner->forceFill(['name' => 'Lerato Nkosi'])->save();
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->tech->forceFill(['name' => 'Sipho Dube'])->save();
});

/** What the builder sends: steps with canvas positions. */
function quoteFlow(): array
{
    return ['steps' => [
        ['id' => 'start', 'type' => 'trigger', 'event' => 'job.status_changed', 'conditions' => [['field' => 'event.to', 'op' => 'is', 'value' => 'waiting']], 'next' => 'big', 'ui' => ['x' => 40, 'y' => 40]],
        ['id' => 'big', 'type' => 'condition', 'label' => 'Big quote', 'conditions' => [['field' => 'job.custom.quote_amount', 'op' => 'gte', 'value' => 50000]], 'then' => 'approve', 'else' => 'tell', 'ui' => ['x' => 40, 'y' => 180]],
        ['id' => 'approve', 'type' => 'approval', 'subject_type' => 'quote', 'title' => 'Quote for {{job.reference}}', 'amount_field' => 'job.custom.quote_amount', 'approved' => 'tell', 'rejected' => null, 'ui' => ['x' => 300, 'y' => 320]],
        ['id' => 'tell', 'type' => 'message', 'to' => 'client', 'text' => 'Your quote for {{job.reference}} is ready.', 'next' => null, 'ui' => ['x' => 40, 'y' => 460]],
    ]];
}

it('lets a company owner build a quote workflow, test it and switch it on', function (): void {
    actAs($this->ws, $this->owner);
    $wf = api('POST', 'workflows', ['company_id' => $this->ekasi, 'name' => 'Quotes'])->assertCreated()->json('data');
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => quoteFlow()])->assertOk()
        ->assertJsonPath('data.draft_summary', 'When a job changes status and the new value is waiting: if quote amount is at least R50 000, ask for approval of the quote; once approved, message the client; otherwise message the client.')
        ->assertJsonPath('data.draft.definition.steps.0.ui', ['x' => 40, 'y' => 40]);
    $test = api('POST', "workflows/{$wf['id']}/test", ['job' => ['custom' => ['quote_amount' => 80000]], 'event' => ['to' => 'waiting']])->json('data');
    expect($test['starts'])->toBeTrue()->and(array_column($test['trace'], 'outcome'))->toBe(['done', 'yes', 'approved', 'done']);
    api('POST', "workflows/{$wf['id']}/publish", ['notes' => 'Built on the canvas'])->assertOk()->assertJsonPath('data.status', 'on');
    expect(api('GET', 'workflows')->json('data.0.summary'))->toStartWith('When a job changes status');

    // Restore: version 1 back into the draft after a change.
    $def = quoteFlow();
    $def['steps'][3]['text'] = 'Changed text';
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => $def])->assertOk();
    api('POST', "workflows/{$wf['id']}/publish")->assertOk()->assertJsonPath('data.version', 2);
    api('POST', "workflows/{$wf['id']}/restore", ['version' => 1])->assertOk()->assertJsonPath('data.draft.definition.steps.3.text', 'Your quote for {{job.reference}} is ready.');
});

it('lets staff suggest changes, which admins accept or decline', function (): void {
    actAs($this->ws, $this->owner);
    $wf = api('POST', 'workflows', ['company_id' => $this->ekasi, 'name' => 'Quotes'])->json('data');
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => quoteFlow()])->assertOk();
    api('POST', "workflows/{$wf['id']}/publish")->assertOk();

    actAs($this->ws, $this->tech);
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => quoteFlow()])->assertForbidden();
    api('POST', "workflows/{$wf['id']}/publish")->assertForbidden();
    $def = quoteFlow();
    $def['steps'][1]['conditions'][0]['value'] = 100000;
    $s = api('POST', "workflows/{$wf['id']}/suggestions", ['definition' => $def, 'note' => 'Only quotes from R100 000 need approval'])->assertCreated()->json('data');
    Notification::assertSentTo($this->owner, WorkflowNotice::class, fn (WorkflowNotice $n): bool => str_contains($n->subject, 'Suggested change'));
    api('POST', "workflow-suggestions/{$s['id']}/decide", ['accept' => true])->assertForbidden();
    expect(api('GET', "workflows/{$wf['id']}/suggestions")->json('data'))->toHaveCount(1);

    actAs($this->ws, $this->owner);
    api('POST', "workflow-suggestions/{$s['id']}/decide", ['accept' => true, 'reply' => 'Good idea'])->assertOk()->assertJsonPath('data.status', 'accepted');
    expect(api('GET', "workflows/{$wf['id']}")->json('data.draft.definition.steps.1.conditions.0.value'))->toBe(100000);
    Notification::assertSentTo($this->tech, WorkflowNotice::class, fn (WorkflowNotice $n): bool => str_starts_with($n->subject, 'Suggestion accepted'));
    api('POST', "workflow-suggestions/{$s['id']}/decide", ['accept' => false])->assertStatus(409);
});

it('keeps group rules locked inside company workflows', function (): void {
    actAs($this->ws, $this->owner);
    $wf = api('POST', 'workflows', ['company_id' => $this->ekasi, 'name' => 'Quotes'])->json('data');
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => quoteFlow()])->assertOk();

    // A company owner can't lock a step.
    $locked = quoteFlow();
    $locked['steps'][2]['locked'] = true;
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => $locked])->assertForbidden()->assertJsonPath('detail', 'Only group admins can lock steps as group rules.');

    // The group owner locks the approval as a group rule.
    actAs($this->ws, $this->ws->owner);
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => $locked])->assertOk();
    expect(api('GET', "workflows/{$wf['id']}")->json('data.can.lock'))->toBeTrue();

    actAs($this->ws, $this->owner);
    expect(api('GET', "workflows/{$wf['id']}")->json('data.can.lock'))->toBeFalse();
    $changed = $locked;
    $changed['steps'][2]['subject_type'] = 'other';
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => $changed])->assertForbidden()->assertJsonPath('detail', 'The step “approve” is a group rule. Only group admins can change or remove it.');
    $removed = $locked;
    unset($removed['steps'][2]);
    $removed['steps'] = array_values($removed['steps']);
    $removed['steps'][1]['then'] = 'tell';
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => $removed])->assertForbidden();
    $around = $locked;
    $around['steps'][1]['then'] = 'tell';
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => $around])->assertUnprocessable()->assertJsonPath('detail', 'The group rule “approve” must stay part of the flow. Connect a step to it.');

    // What happens after the rule, and where it sits on the canvas, is the company's choice.
    $after = $locked;
    $after['steps'][2]['rejected'] = 'tell';
    $after['steps'][2]['ui'] = ['x' => 500, 'y' => 320];
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => $after])->assertOk();
});

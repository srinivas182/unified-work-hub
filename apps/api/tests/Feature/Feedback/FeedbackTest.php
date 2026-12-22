<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\Workspace;

/* Sprint 18 (ADR-0033): "Suggest an idea" and "Report an issue" for everyone; HQ triages without names. */
beforeEach(function (): void {
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->lead = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
});

it('lets anyone suggest ideas the group votes on, and report issues only admins see', function (): void {
    actAs($this->ws, $this->tech);
    $idea = api('POST', 'feedback', ['kind' => 'idea', 'title' => 'Let me attach a voice note to a job', 'page' => '/jobs/123'])->assertCreated()->json('data');
    expect($idea)->toMatchArray(['votes' => 1, 'voted' => true, 'status' => 'new', 'by' => $this->tech->name]);
    $issue = api('POST', 'feedback', ['kind' => 'issue', 'title' => 'Board view is slow on my phone', 'details' => 'Takes 5 seconds'])->assertCreated()->json('data');

    Http::assertSent(fn (Request $r): bool => str_contains($r->url(), "/internal/v1/feedback/{$idea['id']}")
        && $r['title'] === 'Let me attach a voice note to a job' && ! array_key_exists('by', $r->data()) && ! str_contains($r->body(), $this->tech->name));

    actAs($this->ws, $this->lead);
    api('POST', "feedback/{$idea['id']}/vote")->assertOk()->assertJsonPath('data.votes', 2);
    api('POST', "feedback/{$issue['id']}/vote")->assertNotFound();
    expect(api('GET', 'feedback?kind=issue')->json('data'))->toBe([]);
    api('PUT', "feedback/{$idea['id']}", ['status' => 'planned'])->assertForbidden();

    actAs($this->ws, $this->ws->owner);
    expect(api('GET', 'feedback?kind=issue')->json('data.0.title'))->toBe('Board view is slow on my phone');
    api('PUT', "feedback/{$issue['id']}", ['status' => 'working', 'reply' => 'Thanks, we are on it.'])->assertOk()->assertJsonPath('data.status', 'working');

    actAs($this->ws, $this->tech);
    expect(api('GET', 'feedback?kind=issue')->json('data.0'))->toMatchArray(['status' => 'working', 'reply' => 'Thanks, we are on it.']);
});

it('takes HQ’s answer back from the control plane, signed', function (): void {
    actAs($this->ws, $this->tech);
    $idea = api('POST', 'feedback', ['kind' => 'idea', 'title' => 'Dark mode on the phone'])->json('data');
    $path = "/internal/v1/groups/{$this->ws->group->id}/feedback/{$idea['id']}";
    fromControlPlane('PUT', $path, ['status' => 'planned', 'reply' => 'Coming in the mobile walkthrough sprint.'])->assertOk();
    fromControlPlane('PUT', $path, ['status' => 'planned'], 'wrong-key')->assertUnauthorized();
    expect(api('GET', 'feedback')->json('data.0'))->toMatchArray(['status' => 'planned', 'reply' => 'Coming in the mobile walkthrough sprint.']);
});

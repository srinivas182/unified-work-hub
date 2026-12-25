<?php

declare(strict_types=1);

use App\Modules\Feedback\Models\FeedbackItem;
use App\Modules\Feedback\Notifications\IdeaAnswered;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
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

it('shows ideas like yours as you type, and asks before adding a second copy', function (): void {
    actAs($this->ws, $this->tech);
    $idea = api('POST', 'feedback', ['kind' => 'idea', 'title' => 'Export invoices to Excel'])->assertCreated()->json('data');

    actAs($this->ws, $this->lead);
    $alike = api('GET', 'feedback/similar?kind=idea&q='.urlencode('exporting an invoice to excel'))->assertOk()->json('data');
    expect($alike)->toHaveCount(1)->and($alike[0])->toMatchArray(['id' => $idea['id'], 'votes' => 1, 'source' => 'here']);
    expect(api('GET', 'feedback/similar?kind=idea&q=dark+mode+on+the+phone')->json('data'))->toBe([]);

    $problem = api('POST', 'feedback', ['kind' => 'idea', 'title' => 'Excel export for invoices'])->assertStatus(409)->json();
    expect($problem['similar'][0]['id'])->toBe($idea['id']);
    api('POST', 'feedback', ['kind' => 'idea', 'title' => 'Excel export for invoices', 'different' => true])->assertCreated();
});

it('keeps other people’s issues out of the as-you-type list', function (): void {
    actAs($this->ws, $this->tech);
    api('POST', 'feedback', ['kind' => 'issue', 'title' => 'Board view slow on my phone'])->assertCreated();
    actAs($this->ws, $this->lead);
    expect(api('GET', 'feedback/similar?kind=issue&q=board+view+slow+phone')->json('data'))->toBe([]);
    actAs($this->ws, $this->ws->owner);
    expect(api('GET', 'feedback/similar?kind=issue&q=board+view+slow+phone')->json('data'))->toHaveCount(1);
});

it('tells everyone who asked or voted when an idea moves, once per change', function (): void {
    Notification::fake();
    actAs($this->ws, $this->tech);
    $idea = api('POST', 'feedback', ['kind' => 'idea', 'title' => 'Voice notes on jobs'])->json('data');
    actAs($this->ws, $this->lead);
    api('POST', "feedback/{$idea['id']}/vote")->assertOk();

    $path = "/internal/v1/groups/{$this->ws->group->id}/feedback/{$idea['id']}";
    fromControlPlane('PUT', $path, ['status' => 'done', 'reply' => 'Live today.'])->assertOk();
    fromControlPlane('PUT', $path, ['status' => 'done', 'reply' => 'Live today.'])->assertOk();

    foreach ([$this->tech, $this->lead] as $person) {
        Notification::assertSentToTimes($person, IdeaAnswered::class, 1);
    }
    Notification::assertSentTo($this->lead, IdeaAnswered::class, fn (IdeaAnswered $n): bool => $n->sentence() === '“Voice notes on jobs” is live'
        && str_ends_with($n->url, '/ideas'));
    Notification::assertNotSentTo($this->ws->owner, IdeaAnswered::class);
});

it('shows what’s new from HQ, and nothing from another workspace’s board in the as-you-type list', function (): void {
    config(['uwh.changelog' => json_encode([['id' => 'a', 'title' => 'Voice notes', 'body' => 'Hold the mic.', 'published_on' => '2026-12-24']])]);
    actAs($this->ws, $this->tech);
    expect(api('GET', 'changelog')->assertOk()->json('data.0.title'))->toBe('Voice notes');
    api('POST', 'feedback', ['kind' => 'idea', 'title' => 'Export invoices to Excel'])->assertCreated();

    $other = Workspace::create('Julocode');
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    expect(api('GET', 'feedback/similar?kind=idea&q=export+invoices+excel')->json('data'))->toBe([]);
});

it('shows the reward HQ gave and thanks the people who asked, once (Sprint 30D)', function (): void {
    Notification::fake();
    actAs($this->ws, $this->tech);
    $idea = api('POST', 'feedback', ['kind' => 'idea', 'title' => 'Voice notes on jobs'])->json('data');
    $path = "/internal/v1/groups/{$this->ws->group->id}/feedback/{$idea['id']}";
    fromControlPlane('PUT', $path, ['status' => 'planned', 'reply' => null, 'reward' => 10000])->assertOk();
    fromControlPlane('PUT', $path, ['status' => 'planned', 'reply' => null, 'reward' => 10000])->assertOk();
    fromControlPlane('PUT', $path, ['status' => 'planned', 'reward' => -5])->assertStatus(422);

    expect(api('GET', 'feedback')->json('data.0.reward'))->toBe(10000);
    Notification::assertSentToTimes($this->tech, IdeaAnswered::class, 1);
    Notification::assertSentTo($this->tech, IdeaAnswered::class, fn (IdeaAnswered $n): bool => $n->rewardLine() === 'Thank you: R100 comes off your workspace’s next invoice.'
        && str_contains((string) $n->toPush($this->tech)['body'], 'R100'));
});

it('thanks people by name only when they choose it, and shows their rewards and badges (Sprint 46B)', function (): void {
    actAs($this->ws, $this->tech);
    $named = api('POST', 'feedback', ['kind' => 'idea', 'title' => 'Voice notes on jobs', 'credit_me' => true])->assertCreated()->json('data');
    $quiet = api('POST', 'feedback', ['kind' => 'issue', 'title' => 'Board is slow on my phone'])->assertCreated()->json('data');
    $first = explode(' ', $this->tech->name)[0];

    Http::assertSent(fn (Request $r): bool => str_contains($r->url(), "/feedback/{$named['id']}") && $r['credit'] === "{$first} at Gatsheni Holdings"
        && ! str_contains($r->body(), (string) $this->tech->email));
    Http::assertSent(fn (Request $r): bool => str_contains($r->url(), "/feedback/{$quiet['id']}") && $r['credit'] === null);

    $groupPath = "/internal/v1/groups/{$this->ws->group->id}/feedback/";
    fromControlPlane('PUT', $groupPath.$named['id'], ['status' => 'done', 'reply' => 'Live.', 'reward' => 10000])->assertOk();
    fromControlPlane('PUT', $groupPath.$quiet['id'], ['status' => 'working'])->assertOk();

    $mine = api('GET', 'feedback/mine')->assertOk()->json('data');
    $earned = collect($mine['badges'])->where('earned', true)->pluck('key')->all();
    expect($mine['counts'])->toBe(['shared' => 2, 'taken_on' => 2, 'shipped' => 1])
        ->and($mine['rewards_minor'])->toBe(10000)
        ->and($mine['credited'])->toBe(1)
        ->and($earned)->toBe(['first_step', 'idea_planned', 'idea_shipped', 'bug_finder'])
        ->and($mine['items'])->toHaveCount(2);

    // Someone else's contributions aren't yours.
    actAs($this->ws, $this->lead);
    expect(api('GET', 'feedback/mine')->json('data.counts.shared'))->toBe(0);
});

it('never shows one workspace’s contributions in another', function (): void {
    actAs($this->ws, $this->tech);
    api('POST', 'feedback', ['kind' => 'idea', 'title' => 'Voice notes on jobs'])->assertCreated();
    $other = Workspace::create('Julocode', ['Julocode']);
    actAs($other, $other->owner);
    expect($this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url('feedback/mine'))->assertOk()->json('data.counts.shared'))->toBe(0);
    $other->within(fn () => expect(FeedbackItem::query()->count())->toBe(0));
});

<?php

declare(strict_types=1);

use App\Modules\Desk\Services\Articles;
use App\Support\Ai\LanguageModel;
use App\Support\Mail\DocumentEmail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 25C (ADR-0060): help articles the AI drafts from fixed tickets, with
 * personal details taken out; a person publishes; clients find them first.
 */
final class ArticleTestModel implements LanguageModel
{
    public string $sent = '';

    public function available(): bool
    {
        return true;
    }

    public function complete(string $system, array $messages, int $maxTokens = 4000): string
    {
        $this->sent = $messages[0]['content'];

        return json_encode(['title' => 'Why won’t older laptops join the new Wi-Fi?', 'summary' => 'Update the Wi-Fi driver.',
            'body' => "## What’s wrong\nOlder laptops can’t connect.\n\n## How to fix it\n1. Update the Wi-Fi driver.\n2. Restart.\n\nCall 082 555 0101 if stuck."], JSON_THROW_ON_ERROR);
    }
}

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->ai = new ArticleTestModel;
    app()->instance(LanguageModel::class, $this->ai);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->owner = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->dev = $this->ws->addMember('staff', 'Julocode');
    actAs($this->ws, $this->owner);
    api('POST', 'desk/setup', ['company_id' => $this->ekasi])->assertOk();
    actAs($this->ws, $this->tech);
    $this->job = api('POST', 'desk/tickets', ['company_id' => $this->ekasi, 'title' => 'Teachers laptops won’t join the new Wi-Fi', 'requester_name' => 'Thandi Nkosi',
        'requester_email' => 'thandi@school.example', 'owner_id' => $this->tech->id])->json('data.job_id');
});

it('takes names, emails and numbers out before anything goes to the AI', function (): void {
    expect(Articles::redact('Thandi Nkosi (thandi@school.example, 082 555 0101, ID 8001015009087) says hi', ['Thandi Nkosi']))
        ->toBe('[name] [name] ([email], [phone], ID [number]) says hi');
});

it('drafts from a fixed ticket, needs a person to publish, and shows it on the help page', function (): void {
    api('POST', "desk/tickets/{$this->job}/article")->assertStatus(409); // not fixed yet
    api('POST', "desk/tickets/{$this->job}/reply", ['body' => 'Hi Thandi, update the Wi-Fi driver on the older laptops, then restart. Call me on 082 555 0101.'])->assertCreated();
    api('PATCH', "jobs/{$this->job}", ['status' => 'fixed'])->assertOk();

    $r = api('POST', "desk/tickets/{$this->job}/article")->assertCreated()->json('data');
    expect($this->ai->sent)->not->toContain('Thandi')->not->toContain('082 555')->not->toContain('thandi@')
        ->and($r['article'])->toMatchArray(['status' => 'draft', 'drafted_by_ai' => true, 'title' => 'Why won’t older laptops join the new Wi-Fi?', 'can_publish' => false])
        ->and($r['article']['body'])->toContain('[phone]')->not->toContain('082 555');
    expect(api('POST', "desk/tickets/{$this->job}/article")->assertOk()->json('data.created'))->toBeFalse(); // once per ticket
    $id = $r['article']['id'];
    api('POST', "desk/articles/{$id}/publish", ['publish' => true])->assertForbidden();
    api('PUT', "desk/articles/{$id}", ['body' => "## How to fix it\n1. Update the Wi-Fi driver.\n2. Restart the laptop."])->assertOk();

    $public = fn (string $path) => $this->withHeader('Origin', $this->origin)->getJson('http://'.$this->ws->host()."/api/v1/help/{$this->ekasi}{$path}");
    expect($public('')->json('data.articles'))->toBe([]);

    actAs($this->ws, $this->owner);
    api('POST', "desk/articles/{$id}/publish", ['publish' => true])->assertOk()->assertJsonPath('data.status', 'published');
    app('auth')->forgetGuards();
    expect($public('')->json('data.articles.0.title'))->toBe('Why won’t older laptops join the new Wi-Fi?');
    expect($public('/articles?q=wifi driver')->json('data.articles.0.id'))->toBe($id);
    expect($public("/articles/{$id}")->assertOk()->json('data.article.body'))->toContain('Restart the laptop');
    $this->withHeader('Origin', $this->origin)->postJson('http://'.$this->ws->host()."/api/v1/help/{$this->ekasi}/articles/{$id}/vote", ['helpful' => true])->assertNoContent();

    actAs($this->ws, $this->tech);
    $other = api('POST', 'desk/tickets', ['company_id' => $this->ekasi, 'title' => 'New laptop won’t join Wi-Fi'])->json('data.job_id');
    expect(api('GET', "desk/tickets/{$other}/articles")->json('data.articles.0.id'))->toBe($id);
    expect(api('GET', "desk/articles/{$id}")->json('data'))->toMatchArray(['views' => 1, 'helpful_yes' => 1]);

    actAs($this->ws, $this->owner);
    api('POST', "desk/articles/{$id}/publish", ['publish' => false])->assertOk()->assertJsonPath('data.status', 'archived');
    app('auth')->forgetGuards();
    $public("/articles/{$id}")->assertNotFound();
    Mail::assertSent(DocumentEmail::class);
});

it('keeps articles to their company and workspace', function (): void {
    actAs($this->ws, $this->owner);
    $id = api('POST', 'desk/articles', ['company_id' => $this->ekasi, 'title' => 'Reset your email password', 'body' => '1. Go to the portal.'])->assertCreated()->json('data.id');
    api('POST', "desk/articles/{$id}/publish", ['publish' => true])->assertOk();

    actAs($this->ws, $this->dev);
    api('GET', "desk/articles/{$id}")->assertNotFound();
    api('GET', "desk/articles?company_id={$this->ekasi}")->assertForbidden();
    api('PUT', "desk/articles/{$id}", ['title' => 'Hacked'])->assertNotFound();

    $other = Workspace::create('Other Group', ['Other Co']);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson('http://'.$other->host()."/api/v1/help/{$this->ekasi}/articles/{$id}")->assertNotFound();
});

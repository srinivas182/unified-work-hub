<?php

declare(strict_types=1);

use App\Modules\Hq\Models\HqSitePage;
use App\Modules\Hq\Models\HqSiteTopic;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Notifications\SiteDraftsReady;
use App\Modules\Hq\Services\SiteEngine;
use App\Support\Ai\LanguageModel;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/* Sprint 55D (ADR-0156): the AI content engine drafts pages and posts every morning; people approve them. */
function engineDraft(string $title, string $slug): string
{
    return 'Here you go: '.json_encode([
        'title' => $title, 'slug' => $slug, 'keyword' => 'job card app',
        'description' => 'Send jobs to technicians on their phones, with photos, signatures and invoices the moment the job is done.',
        'blocks' => [
            ['type' => 'hero', 'tone' => 'amber', 'title' => $title, 'body' => 'Plain words for busy owners.', 'cta_label' => 'Start free', 'cta_url' => '/sign-up'],
            ['type' => 'text', 'heading' => 'Why it matters', 'markdown' => str_repeat('Owners lose jobs when requests sit in chats. ', 40)."\n\n<script>alert(1)</script>"],
            ['type' => 'faq', 'items' => [['q' => 'Does it work offline?', 'a' => 'Yes.']]],
            ['type' => 'cta', 'title' => 'Start free today', 'url' => 'javascript:alert(1)'],
        ],
    ]);
}

beforeEach(function (): void {
    $this->engineModel = new class implements LanguageModel
    {
        /** @var list<string> */
        public array $replies = [];

        /** @var list<array{system: string, messages: array<int, mixed>}> */
        public array $seen = [];

        public bool $on = true;

        public function available(): bool
        {
            return $this->on;
        }

        public function complete(string $system, array $messages, int $maxTokens = 4000): string
        {
            $this->seen[] = ['system' => $system, 'messages' => $messages];

            return array_shift($this->replies) ?? '{"topics": []}';
        }
    };
    app()->instance(LanguageModel::class, $this->engineModel);
});

function engineStaff(string $role): HqStaff
{
    $staff = HqStaff::create(['name' => ucfirst($role), 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();

    return $staff;
}

function engineAs(HqStaff $staff): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, 0)])->assertOk();
}

function engineApi(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', 'http://hq.uwh.test')->json($method, 'http://hq.uwh.test/api/v1/hq/'.$path, $body);
}

it('seeds South African topics and saves settings for site people only', function (): void {
    $owner = engineStaff('owner');
    engineAs(engineStaff('support'));
    engineApi('GET', 'site-engine')->assertForbidden();

    engineAs($owner);
    $state = engineApi('GET', 'site-engine')->assertOk()->json('data');
    expect($state['settings'])->toMatchArray(['enabled' => false, 'pages_per_day' => 2, 'blogs_per_day' => 2])
        ->and(count($state['topics']))->toBe(16);

    engineApi('PUT', 'site-engine', ['enabled' => false, 'pages_per_day' => 1, 'blogs_per_day' => 3, 'guidance' => '<b>Mention Gauteng</b> trades'])
        ->assertOk()->assertJsonPath('data.settings.blogs_per_day', 3)->assertJsonPath('data.settings.guidance', 'Mention Gauteng trades');
    engineApi('PUT', 'site-engine', ['enabled' => true, 'pages_per_day' => 50, 'blogs_per_day' => 1, 'guidance' => ''])->assertStatus(422);

    engineApi('POST', 'site-engine/topics', ['kind' => 'blog', 'topic' => 'Fleet fuel cards explained', 'keyword' => 'fuel cards'])->assertCreated();
    $id = (string) HqSiteTopic::query()->where('topic', 'Fleet fuel cards explained')->value('id');
    engineApi('DELETE', "site-engine/topics/{$id}")->assertOk();
    expect(HqSiteTopic::query()->find($id)?->status)->toBe('skipped');
});

it('drafts one page now as an AI draft for review, cleaned and grounded in the facts', function (): void {
    engineAs(engineStaff('owner'));
    $this->engineModel->replies = [engineDraft('Job card app for South African technicians', 'job-card-app')];

    $page = engineApi('POST', 'site-engine/draft-now', ['kind' => 'page'])->assertCreated()
        ->assertJsonPath('data.status', 'review')->assertJsonPath('data.source', 'ai')->json('data');
    $saved = HqSitePage::query()->findOrFail($page['id']);
    $blocks = json_encode($saved->blocks);
    expect($blocks)->not->toContain('javascript:')
        ->and($saved->published_at)->toBeNull()
        ->and($this->engineModel->seen[0]['system'])->toContain('Never invent statistics')->toContain('POPIA')
        ->and(HqSiteTopic::query()->where('status', 'drafted')->count())->toBe(1);
    // Not public until a person approves it.
    test()->get('http://app.uwh.test/api/v1/site/html/solutions/'.$saved->slug)->assertNotFound();
});

it('runs every morning: today’s counts, once a day, tells the reviewers, and stays off when switched off', function (): void {
    Notification::fake();
    $owner = engineStaff('owner');
    engineStaff('support');
    $m = $this->engineModel;
    // Off until launch: the morning run makes nothing.
    $this->artisan('hq:draft-site-content')->assertSuccessful();
    expect(HqSitePage::query()->count())->toBe(0);
    app(SiteEngine::class)->saveSettings(['enabled' => true, 'pages_per_day' => 2, 'blogs_per_day' => 2, 'guidance' => ''], $owner);
    $m->replies = [engineDraft('Job card app for SA technicians today', 'a'), engineDraft('WhatsApp shared inbox for SA teams', 'b'),
        engineDraft('How to stop losing WhatsApp requests', 'c'), engineDraft('VAT201 for small businesses explained', 'd')];

    $this->artisan('hq:draft-site-content')->assertSuccessful();
    expect(HqSitePage::query()->where('source', 'ai')->where('status', 'review')->count())->toBe(4)
        ->and(HqSitePage::query()->where('kind', 'blog')->count())->toBe(2);
    Notification::assertSentTo($owner, SiteDraftsReady::class);
    Notification::assertSentTimes(SiteDraftsReady::class, 1);

    // A second run on the same day makes nothing more.
    $this->artisan('hq:draft-site-content')->assertSuccessful();
    expect(HqSitePage::query()->count())->toBe(4);

    // Switched off, or no AI key: nothing.
    HqSitePage::query()->delete();
    app(SiteEngine::class)->saveSettings(['enabled' => false, 'pages_per_day' => 2, 'blogs_per_day' => 2, 'guidance' => ''], $owner);
    $this->artisan('hq:draft-site-content')->assertSuccessful();
    expect(HqSitePage::query()->count())->toBe(0);
});

it('keeps a bad draft out, keeps the topic queued, and learns from rejected drafts', function (): void {
    engineAs(engineStaff('owner'));
    engineApi('GET', 'site-engine')->assertOk();
    $this->engineModel->replies = ['Sorry, I cannot help with that.'];
    engineApi('POST', 'site-engine/draft-now', ['kind' => 'blog'])->assertStatus(502);
    expect(HqSitePage::query()->count())->toBe(0)->and(HqSiteTopic::query()->where('status', 'drafted')->count())->toBe(0);

    HqSitePage::query()->create(['kind' => 'blog', 'slug' => 'old', 'title' => 'Old', 'description' => 'Old', 'blocks' => [], 'status' => 'rejected', 'source' => 'ai', 'review_note' => 'Too salesy, no real steps']);
    $this->engineModel->replies = [engineDraft('How to stop losing WhatsApp requests', 'whatsapp-requests')];
    engineApi('POST', 'site-engine/draft-now', ['kind' => 'blog'])->assertCreated();
    expect(json_encode($this->engineModel->seen[1]['messages']))->toContain('Too salesy');

    $this->engineModel->on = false;
    engineApi('POST', 'site-engine/draft-now', ['kind' => 'blog'])->assertStatus(503);
});

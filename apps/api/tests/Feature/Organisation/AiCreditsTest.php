<?php

declare(strict_types=1);

use App\Modules\Organisation\Models\AiCredit;
use App\Modules\Organisation\Models\AiCreditTopUp;
use App\Support\Ai\AiAllowance;
use App\Support\Ai\LanguageModel;
use App\Support\Ai\MeteredLanguageModel;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Support\ScriptedModel;
use Tests\Support\Workspace;

/*
 * R2 (ADR-0168): AI credits. The package includes some a month; bought packs
 * are used after them; with none left the assistant says plainly how to get
 * more. Owners see and buy; everyone sees what's left.
 */
beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2027-01-10 09:00', 'Africa/Johannesburg'));
    $this->model = new ScriptedModel;
    app()->instance(LanguageModel::class, new MeteredLanguageModel($this->model, app(TenantContextManager::class), app(AiAllowance::class)));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->co = $this->ws->companyId('Ekasi iT Solutions');
    $this->staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
});

afterEach(fn () => Carbon::setTestNow());

function packageWithAiCredits(int $credits): void
{
    fromControlPlane('PUT', '/internal/v1/groups/'.test()->ws->group->id.'/entitlements', ['package' => ['key' => 'business', 'name' => 'Business'], 'modules' => [],
        'limits' => ['companies' => null, 'people' => null, 'ai_credits' => $credits], 'status' => 'active', 'trial_ends_on' => null, 'trial_days' => 30, 'offers' => []])->assertOk();
}

function askBuddy(): TestResponse
{
    test()->model->replies[] = '{"reply":"Hello!"}';

    return api('POST', 'buddy/messages', ['text' => 'Hi there', 'company_id' => test()->co]);
}

it('uses the month’s credits, then bought ones, then says plainly how to get more', function (): void {
    packageWithAiCredits(2);
    actAs($this->ws, $this->staff);
    askBuddy()->assertOk();
    askBuddy()->assertOk();
    $out = askBuddy()->assertStatus(402)->json();
    expect($out['title'])->toBe('Out of AI credits')->and($out['detail'])->toContain('Settings → Your package → AI credits')->toContain('1 February');
    expect(api('GET', 'ai-credits')->assertOk()->json('data'))->toMatchArray(['included' => 2, 'used' => 2, 'bought' => 0, 'left' => 0, 'can_buy' => false, 'resets_on' => '2027-02-01']);

    // HQ adds a paid pack; the same invoice sent twice adds once.
    fromControlPlane('PUT', '/internal/v1/groups/'.$this->ws->group->id.'/ai-credits/topups/inv-1', ['credits' => 3])->assertOk();
    fromControlPlane('PUT', '/internal/v1/groups/'.$this->ws->group->id.'/ai-credits/topups/inv-1', ['credits' => 3])->assertOk();
    actAs($this->ws, $this->staff);
    askBuddy()->assertOk();
    expect(api('GET', 'ai-credits')->json('data'))->toMatchArray(['used' => 2, 'bought' => 2, 'left' => 2]);

    // A new month: the package's credits start again; bought ones carry over.
    Carbon::setTestNow(Carbon::parse('2027-02-01 08:00', 'Africa/Johannesburg'));
    expect(api('GET', 'ai-credits')->json('data'))->toMatchArray(['used' => 0, 'bought' => 2, 'left' => 4]);
    askBuddy()->assertOk();
    expect(api('GET', 'ai-credits')->json('data'))->toMatchArray(['used' => 1, 'bought' => 2, 'left' => 3]);
});

it('shows owners the packs with VAT and lets only them buy', function (): void {
    packageWithAiCredits(300);
    actAs($this->ws, $this->ws->owner);
    $data = api('GET', 'ai-credits')->json('data');
    expect($data['can_buy'])->toBeTrue()->and($data['packs'][0])->toBe(['credits' => 500, 'price_minor' => 9900, 'total_minor' => 11385]);
    actAs($this->ws, $this->staff);
    api('POST', 'ai-credits/buy', ['credits' => 500])->assertForbidden();
    actAs($this->ws, $this->ws->owner);
    api('POST', 'ai-credits/buy', ['credits' => 123])->assertUnprocessable();
});

it('has no allowance for a workspace without a package (own hosting)', function (): void {
    actAs($this->ws, $this->staff);
    askBuddy()->assertOk();
    expect(api('GET', 'ai-credits')->json('data'))->toMatchArray(['included' => null, 'left' => null]);
});

it('keeps each workspace’s credits to itself', function (): void {
    packageWithAiCredits(1);
    fromControlPlane('PUT', '/internal/v1/groups/'.$this->ws->group->id.'/ai-credits/topups/inv-9', ['credits' => 7])->assertOk();
    $other = Workspace::create();
    $other->within(fn () => expect(AiCredit::query()->count())->toBe(0)
        ->and(AiCreditTopUp::query()->count())->toBe(0));
});

<?php

declare(strict_types=1);

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Sales\Jobs\SendFollowUps;
use App\Modules\Sales\Notifications\DealNeedsFollowUp;
use App\Modules\Sales\Services\FollowUps;
use App\Support\Modules\ModuleRegistry;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->lead = $this->ws->addMember('job_lead', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
});

function board(string $company): array
{
    return api('GET', "sales/board?company_id={$company}")->assertOk()->json('data');
}

it('starts every company with a board that works on day one', function (): void {
    actAs($this->ws, $this->admin);
    $b = board($this->ekasi);
    expect(array_column($b['stages'], 'name'))->toBe(['New enquiry', 'Visit or call booked', 'Quote sent', 'Deciding', 'Won', 'Lost'])
        ->and($b['summary'])->toMatchArray(['open_count' => 0, 'forecast_minor' => 0])
        ->and($b['can_change_stages'])->toBeTrue();
});

it('adds deals, moves them across, totals each stage and forecasts by chance of winning', function (): void {
    actAs($this->ws, $this->admin);
    $client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'home_company_id' => $this->ekasi])->json('data');
    actAs($this->ws, $this->lead);
    $wifi = api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'Wi-Fi for the clinic', 'value_minor' => 4500000, 'client_id' => $client['id']])
        ->assertCreated()->json('data');
    expect($wifi)->toMatchArray(['status' => 'open', 'stuck' => false, 'days_in_stage' => 0])
        ->and($wifi['owner']['id'])->toBe($this->lead->id)
        ->and($wifi['client']['name'])->toBe('Orlando Clinic');
    api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'Printers', 'value_minor' => 1200000])->assertCreated();

    $stages = collect(board($this->ekasi)['stages'])->keyBy('name');
    api('PATCH', "sales/deals/{$wifi['id']}", ['stage_id' => $stages['Quote sent']['id']])->assertOk()->assertJsonPath('data.stage_id', $stages['Quote sent']['id']);

    $b = board($this->ekasi);
    $by = collect($b['stages'])->keyBy('name');
    expect($by['Quote sent']['total_minor'])->toBe(4500000)
        ->and($by['Quote sent']['weighted_minor'])->toBe(2250000)
        ->and($by['New enquiry']['count'])->toBe(1)
        ->and($b['summary']['open_minor'])->toBe(5700000)
        ->and($b['summary']['forecast_minor'])->toBe(2250000 + 120000);

    // The deal shows on the client's page.
    $timeline = api('GET', "clients/{$client['id']}")->json('data.timeline');
    expect(collect($timeline)->firstWhere('kind', 'deal'))->toMatchArray(['title' => 'Wi-Fi for the clinic', 'status' => 'Quote sent', 'detail' => 'R 45 000']);
});

it('closes a deal as won, or lost with the reason', function (): void {
    actAs($this->ws, $this->lead);
    $a = api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'Server room', 'value_minor' => 9900000])->json('data');
    $b = api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'CCTV', 'value_minor' => 3000000])->json('data');
    api('POST', "sales/deals/{$a['id']}/won")->assertOk()->assertJsonPath('data.status', 'won');
    api('POST', "sales/deals/{$b['id']}/lost", ['reason' => 'Went with a cheaper quote'])->assertOk()
        ->assertJsonPath('data.status', 'lost')->assertJsonPath('data.lost_reason', 'Went with a cheaper quote');
    $board = board($this->ekasi);
    expect($board['summary']['won_minor_30d'])->toBe(9900000)->and($board['summary']['open_count'])->toBe(0);
    expect(asPerson($this->ws, $this->lead->id, fn () => DB::table('audit_events')->whereIn('action', ['sales.deal.won', 'sales.deal.lost'])->count()))->toBe(2);
});

it('makes deals that sit too long glow, and reminds the owner once per stage', function (): void {
    actAs($this->ws, $this->lead);
    Carbon::setTestNow('2026-12-01 09:00');
    $deal = api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'Fibre upgrade', 'value_minor' => 800000])->json('data');
    Carbon::setTestNow('2026-12-05 09:00');
    expect(collect(board($this->ekasi)['stages'])->firstWhere('name', 'New enquiry')['deals'][0]['stuck'])->toBeTrue();

    expect(DB::table('sales_reminders_due')->count())->toBe(1);
    Queue::fake();
    Artisan::call('sales:follow-ups');
    Queue::assertPushed(SendFollowUps::class, fn (SendFollowUps $j): bool => $j->groupId === $this->ws->group->id);
    (new SendFollowUps($this->ws->group->id))->handle(app(TenantContextManager::class), app(FollowUps::class), app(Organisations::class));
    Notification::assertSentTo($this->lead, DealNeedsFollowUp::class, fn (DealNeedsFollowUp $n): bool => $n->title === 'Fibre upgrade' && $n->stage === 'New enquiry');
    (new SendFollowUps($this->ws->group->id))->handle(app(TenantContextManager::class), app(FollowUps::class), app(Organisations::class));
    Notification::assertSentToTimes($this->lead, DealNeedsFollowUp::class, 1);
    Carbon::setTestNow();
});

it('lets owners rename, add and reorder stages as sentences, but not drop a stage that has deals', function (): void {
    actAs($this->ws, $this->admin);
    $stages = collect(board($this->ekasi)['stages']);
    $open = $stages->where('kind', 'open')->values();
    api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'Deal', 'stage_id' => $open[1]['id']])->assertCreated();

    api('PUT', 'sales/stages', ['company_id' => $this->ekasi, 'stages' => [
        ['id' => $open[0]['id'], 'name' => 'Enquiry', 'probability' => 10, 'stuck_after_days' => 2, 'remind_after_days' => 1],
        ['id' => null, 'name' => 'Site survey', 'probability' => 30, 'stuck_after_days' => 5, 'remind_after_days' => 2],
        ['id' => $open[2]['id'], 'name' => 'Quote sent', 'probability' => 50, 'stuck_after_days' => 7, 'remind_after_days' => 3],
    ]])->assertUnprocessable()->assertJsonPath('detail', '“Visit or call booked” still has deals. Move them to another stage first.');

    $names = api('PUT', 'sales/stages', ['company_id' => $this->ekasi, 'stages' => [
        ['id' => $open[0]['id'], 'name' => 'Enquiry', 'probability' => 10, 'stuck_after_days' => 2, 'remind_after_days' => 1],
        ['id' => $open[1]['id'], 'name' => 'Site survey', 'probability' => 30, 'stuck_after_days' => 5, 'remind_after_days' => null],
    ]])->assertOk()->json('data');
    expect(array_column($names, 'name'))->toBe(['Enquiry', 'Site survey', 'Won', 'Lost']);

    actAs($this->ws, $this->lead);
    api('PUT', 'sales/stages', ['company_id' => $this->ekasi, 'stages' => [['id' => null, 'name' => 'Mine', 'probability' => 1]]])->assertForbidden();
});

it('keeps each company’s board to itself and to its own workspace', function (): void {
    actAs($this->ws, $this->lead);
    $deal = api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'Wi-Fi', 'value_minor' => 100])->json('data');

    actAs($this->ws, $this->tech);
    api('GET', "sales/board?company_id={$this->ekasi}")->assertOk();
    api('PATCH', "sales/deals/{$deal['id']}", ['title' => 'Mine now'])->assertForbidden();

    actAs($this->ws, $this->juloAdmin);
    api('GET', "sales/board?company_id={$this->ekasi}")->assertForbidden();
    api('PATCH', "sales/deals/{$deal['id']}", ['title' => 'Taken'])->assertNotFound();
    api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'Sneaky'])->assertForbidden();

    $other = Workspace::create();
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->deleteJson($other->url("sales/deals/{$deal['id']}"))->assertNotFound();
});

it('publishes every module action against a real route, for My Buddy', function (): void {
    $actions = collect(app(ModuleRegistry::class)->all())->flatMap(fn ($m) => $m->actions);
    expect($actions->pluck('key')->all())->toContain('sales.add-deal', 'clients.log-activity');
    foreach ($actions as $action) {
        expect(Route::has($action['route']))->toBeTrue("{$action['key']} points at {$action['route']}, which doesn't exist.");
    }
});

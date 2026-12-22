<?php

declare(strict_types=1);

use App\Support\Ai\LanguageModel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->sipho = $this->ws->addMember('job_lead', 'Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('job_lead', 'Ekasi iT Solutions');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
});

it('shows won and lost by month, win rate, forecast, people and lost reasons, and the deals behind each', function (): void {
    Carbon::setTestNow('2026-11-10 09:00');
    actAs($this->ws, $this->sipho);
    $add = fn (string $title, int $rand, ?string $close = null) => api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => $title, 'value_minor' => $rand * 100, 'expected_close_on' => $close])->json('data');
    $a = $add('Server room', 99000);
    $b = $add('CCTV', 30000);
    api('POST', "sales/deals/{$a['id']}/won");
    api('POST', "sales/deals/{$b['id']}/lost", ['reason' => 'Price']);
    Carbon::setTestNow('2026-12-10 09:00');
    $c = $add('Printers', 12000);
    api('POST', "sales/deals/{$c['id']}/won");
    $add('Wi-Fi', 45000, '2027-01-20');
    actAs($this->ws, $this->thabo);
    $add('Laptops', 54000);

    actAs($this->ws, $this->sipho);
    $d = api('GET', "sales/dashboard?company_id={$this->ekasi}")->assertOk()->json('data');
    $months = collect($d['months'])->keyBy('month');
    expect($months['2026-11'])->toMatchArray(['won_count' => 1, 'won_minor' => 9900000, 'lost_count' => 1, 'lost_minor' => 3000000])
        ->and($months['2026-12'])->toMatchArray(['won_count' => 1, 'won_minor' => 1200000])
        ->and($d['totals'])->toMatchArray(['win_rate' => 67, 'won_minor' => 11100000, 'won_count' => 2, 'average_won_minor' => 5550000])
        ->and(collect($d['forecast'])->firstWhere('month', '2027-01'))->toMatchArray(['count' => 1, 'weighted_minor' => 450000])
        ->and($d['people'][0])->toMatchArray(['id' => $this->sipho->id, 'won_minor' => 11100000, 'open_minor' => 4500000])
        ->and($d['lost_reasons'][0])->toMatchArray(['reason' => 'Price', 'count' => 1]);

    $won = api('GET', "sales/deals?company_id={$this->ekasi}&status=won&month=2026-11")->assertOk()->json('data');
    expect(array_column($won, 'title'))->toBe(['Server room']);
    expect(array_column(api('GET', "sales/deals?company_id={$this->ekasi}&status=open&owner_id={$this->thabo->id}")->json('data'), 'title'))->toBe(['Laptops']);
    expect(array_column(api('GET', "sales/deals?company_id={$this->ekasi}&close_month=2027-01")->json('data'), 'title'))->toBe(['Wi-Fi']);

    actAs($this->ws, $this->juloAdmin);
    api('GET', "sales/dashboard?company_id={$this->ekasi}")->assertForbidden();
    api('GET', "sales/deals?company_id={$this->ekasi}")->assertForbidden();
    Carbon::setTestNow();
});

it('gives the phone my open deals with each company’s stages', function (): void {
    actAs($this->ws, $this->sipho);
    api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'Mine', 'value_minor' => 100]);
    actAs($this->ws, $this->thabo);
    api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'Thabo’s', 'value_minor' => 100]);
    actAs($this->ws, $this->sipho);
    $mine = api('GET', 'sales/mine')->assertOk()->json('data');
    expect(array_column($mine['deals'], 'title'))->toBe(['Mine'])
        ->and($mine['deals'][0]['stage_name'])->toBe('New enquiry')
        ->and(array_column($mine['stages'][$this->ekasi], 'name'))->toContain('Quote sent', 'Won');
});

it('tidies a dictated note into a note, next step and stage, without saving anything', function (): void {
    actAs($this->ws, $this->sipho);
    expect(api('POST', 'sales/notes/tidy', ['text' => 'went to the clinic, they want the quote by friday'])->json('data'))
        ->toMatchArray(['kind' => 'visit', 'body' => 'went to the clinic, they want the quote by friday', 'from_ai' => false]);
});

it('lets the AI tidy the note and suggest the stage', function (): void {
    app()->instance(LanguageModel::class, new class implements LanguageModel
    {
        public function available(): bool
        {
            return true;
        }

        public function complete(string $system, array $messages, int $maxTokens = 4000): string
        {
            return '{"kind":"visit","body":"Visited the clinic. They want the quote by Friday.","next_step":"Send the quote by Thursday","stage":"Quote sent"}';
        }
    });
    actAs($this->ws, $this->sipho);
    $stage = (string) Str::uuid7();
    expect(api('POST', 'sales/notes/tidy', ['text' => 'went to the clinic, they want the quote by friday', 'stages' => [['id' => $stage, 'name' => 'Quote sent']]])->json('data'))
        ->toMatchArray(['kind' => 'visit', 'body' => 'Visited the clinic. They want the quote by Friday.', 'next_step' => 'Send the quote by Thursday', 'stage_id' => $stage, 'from_ai' => true]);
});

it('never counts or shows another group’s deals, and keeps company figures to that company', function (): void {
    actAs($this->ws, $this->sipho);
    $deal = api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'Ekasi only', 'value_minor' => 500000])->json('data');
    api('POST', "sales/deals/{$deal['id']}/won");

    actAs($this->ws, $this->juloAdmin);
    api('POST', 'sales/deals', ['company_id' => $this->julo, 'title' => 'Julocode app', 'value_minor' => 100000]);
    $julo = api('GET', "sales/dashboard?company_id={$this->julo}")->assertOk()->json('data');
    expect($julo['totals']['won_count'])->toBe(0)
        ->and(array_column(api('GET', "sales/deals?company_id={$this->julo}")->json('data'), 'title'))->toBe(['Julocode app'])
        ->and(array_column(api('GET', 'sales/mine')->json('data.deals'), 'title'))->toBe(['Julocode app']);

    $other = Workspace::create();
    actAs($other, $other->owner);
    $company = (string) array_values($other->companies)[0];
    $origin = 'http://'.$other->host();
    $this->withHeader('Origin', $origin)->getJson($other->url("sales/dashboard?company_id={$this->ekasi}"))->assertStatus(403);
    $theirs = $this->withHeader('Origin', $origin)->getJson($other->url("sales/dashboard?company_id={$company}"))->assertOk()->json('data');
    expect($theirs['totals']['won_count'])->toBe(0);
    expect($this->withHeader('Origin', $origin)->getJson($other->url('sales/mine'))->assertOk()->json('data.deals'))->toBe([]);
});

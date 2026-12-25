<?php

declare(strict_types=1);

use App\Modules\Accounting\Services\PayrollJournals\PayrollJournals;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\Support\Workspace;

/*
 * Sprint 39B (ADR-0110): the finance audit trail review, kept true by tests.
 *
 * - Every finance event the code records is declared (so it has a plain label).
 * - Every declared finance event is recorded somewhere (no dead labels).
 * - Every route that changes finance data is on the reviewed list, with what
 *   it records or why it needs nothing; a new route fails until reviewed.
 */
const FINANCE_MODULES = ['Accounting', 'Billing', 'Purchasing', 'Payroll'];
const FINANCE_PREFIX = '/^(accounting|billing|purchasing|payroll)\./';

function financeDeclared(): array
{
    $out = [];
    foreach (FINANCE_MODULES as $m) {
        $out += json_decode((string) file_get_contents(base_path("app/Modules/{$m}/module.json")), true)['audit_events'] ?? [];
    }

    return $out;
}

/** @return array{0: list<string>, 1: list<string>} literal events and dynamic prefixes in record() calls */
function financeRecorded(): array
{
    $literal = $prefixes = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app/Modules')));
    foreach ($files as $f) {
        if (! str_ends_with((string) $f, '.php')) {
            continue;
        }
        foreach (explode("\n", (string) file_get_contents((string) $f)) as $line) {
            if (! str_contains($line, '->record(')) {
                continue;
            }
            preg_match_all("/'((?:accounting|billing|purchasing|payroll)\.[a-z0-9_.]+)'(\s*\.)?/", $line, $m, PREG_SET_ORDER);
            foreach ($m as $hit) {
                if (isset($hit[2]) && $hit[2] !== '') {
                    $prefixes[] = $hit[1];
                } else {
                    $literal[] = $hit[1];
                }
            }
        }
    }

    return [array_values(array_unique($literal)), array_values(array_unique($prefixes))];
}

it('declares every finance event the code records', function (): void {
    [$used] = financeRecorded();
    expect(array_values(array_diff($used, array_keys(financeDeclared()))))->toBe([]);
});

it('records every declared finance event somewhere', function (): void {
    [$used, $prefixes] = financeRecorded();
    $dead = array_filter(array_keys(financeDeclared()), fn (string $e): bool => ! in_array($e, $used, true)
        && ! array_filter($prefixes, fn (string $p): bool => str_starts_with($e, $p)));
    expect(array_values($dead))->toBe([]);
});

it('has reviewed the audit trail of every route that changes finance data', function (): void {
    $reviewed = require __DIR__.'/finance-write-routes.php';
    $routes = [];
    foreach (Route::getRoutes() as $r) {
        $action = (string) $r->getActionName();
        if (! array_intersect($r->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) || ! array_filter(FINANCE_MODULES, fn (string $m): bool => str_contains($action, "\\Modules\\{$m}\\"))) {
            continue;
        }
        $routes[] = $r->getName() ?? $r->uri();
    }
    expect(array_values(array_diff($routes, array_keys($reviewed))))->toBe([])
        ->and(array_values(array_diff(array_keys($reviewed), $routes)))->toBe([])
        ->and(array_filter($reviewed, fn (string $why): bool => trim($why) === ''))->toBe([]);
});

describe('finance changes that were not recorded before', function (): void {
    beforeEach(function (): void {
        Notification::fake();
        Mail::fake();
        $this->travelTo('2026-09-01 10:00:00');
        $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
        $this->origin = 'http://'.$this->ws->host();
        $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
        actAs($this->ws, $this->ws->owner);
        api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
        $this->events = fn (string $action): int => (int) $this->ws->within(fn () => DB::table('audit_events')->where('action', $action)->count());
    });

    it('records the VAT category, budget lines and the finance log download', function (): void {
        api('PUT', 'accounting/vat/category', ['company_id' => $this->ekasi, 'category' => 'B'])->assertOk();
        expect(($this->events)('accounting.vat.category_changed'))->toBe(1);
        $b = api('POST', 'accounting/budgets', ['company_id' => $this->ekasi, 'start' => 'empty'])->assertCreated()->json('data');
        $sales = (string) $this->ws->within(fn () => DB::table('acc_accounts')->where('company_id', $this->ekasi)->where('code', '4000')->value('id'));
        api('PUT', "accounting/budgets/{$b['id']}/rows", ['account_id' => $sales, 'year_total' => 1200000])->assertOk();
        expect(($this->events)('accounting.budget.changed'))->toBe(1);

        $all = api('GET', 'audit-events?area=finance')->assertOk()->json('data');
        expect(collect($all)->pluck('action')->every(fn ($a) => preg_match(FINANCE_PREFIX, $a) === 1))->toBeTrue()->and($all)->not->toBeEmpty();
        $csv = api('GET', 'audit-events/export?area=finance')->assertOk();
        $rows = array_map('str_getcsv', array_filter(explode("\n", (string) $csv->getContent())));
        expect($rows[0])->toBe(['When', 'Who', 'What', 'Action', 'Company', 'Record', 'Record id', 'Changes', 'IP address'])
            ->and(collect(array_slice($rows, 1))->pluck(3)->all())->toContain('accounting.vat.category_changed', 'accounting.budget.changed')
            ->and($csv->headers->get('Cache-Control'))->toContain('no-store');
        expect(($this->events)('audit.exported'))->toBe(1);
        expect(PayrollJournals::class)->toBeString();
    });

    it('keeps the export to people who may see the audit log', function (): void {
        $staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
        actAs($this->ws, $staff);
        api('GET', 'audit-events/export?area=finance')->assertForbidden();
    });
});

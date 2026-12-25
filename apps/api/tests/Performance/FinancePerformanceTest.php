<?php

declare(strict_types=1);

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

/*
 * Sprint 39C (ADR-0111): finance under a realistic load, measured.
 * Not part of the normal suite: run with
 *   ./vendor/bin/pest tests/Performance --display-warnings
 * It writes measured times to storage/app/finance-performance.json.
 *
 * The load: a year of books with 60 000 ledger lines (about 165 a day), 300
 * people paid monthly, 12 final pay runs, and the reports, dashboard, pay run
 * and EMP501 a finance person opens.
 */
it('keeps finance screens fast with a year of data and 300 people', function (): void {
    Notification::fake();
    Mail::fake();
    $this->withoutMiddleware(ThrottleRequests::class); // the load is written faster than any person could
    $this->travelTo('2026-03-01 08:00:00');
    $ws = $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$ws->host();
    $company = $ws->companyId('Ekasi iT Solutions');
    actAs($ws, $ws->owner);
    api('POST', 'accounting/books', ['company_id' => $company, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    api('PUT', 'payroll/settings', ['company_id' => $company, 'pay_day' => 25, 'sdl' => 'auto', 'paye_reference' => '7000000006', 'uif_reference' => 'U000000006',
        'contact_name' => 'Muzi Gatsheni', 'contact_phone' => '0115550100', 'sic7' => '62010', 'street' => '12 Vilakazi Street', 'city' => 'Soweto', 'postal_code' => '1804'])->assertOk();

    // 300 people on the payroll, through the API.
    $staffIds = [];
    for ($i = 1; $i <= 300; $i++) {
        $staffIds[] = api('POST', 'staff', ['company_id' => $company, 'full_name' => "Person {$i} Test", 'job_title' => 'Technician', 'start_date' => '2025-01-01'])->json('data.record.id');
    }
    foreach ($staffIds as $i => $s) {
        api('POST', 'payroll/employees', ['company_id' => $company, 'staff_record_id' => $s, 'frequency' => 'monthly', 'basis' => 'salary', 'salary_minor' => 1500000 + $i * 10000,
            'hours_per_week' => 45, 'medical_members' => 0, 'date_of_birth' => '1990-01-01', 'tax_number' => '0001339050', 'home_street' => '5 Mampuru Street', 'home_postal_code' => '0122',
            'bank' => 'fnb', 'bank_account' => '62'.str_pad((string) $i, 9, '0', STR_PAD_LEFT), 'bank_branch' => '250655', 'bank_account_type' => 'cheque',
        ])->assertCreated();
    }

    // 60 000 ledger lines over the year, written directly (the posting path is covered by the feature tests).
    $ws->within(function () use ($company, $ws): void {
        $acc = DB::table('acc_accounts')->where('company_id', $company)->pluck('id', 'code');
        $pairs = [['1000', '4000'], ['6500', '1000'], ['1100', '4000'], ['1000', '1100'], ['6100', '2000'], ['2000', '1000']];
        $entries = $lines = [];
        $n = 0;
        for ($k = 0; $k < 30000; $k++) {
            $date = date('Y-m-d', strtotime('2026-03-01 +'.($k % 360).' days'));
            [$dr, $cr] = $pairs[$k % count($pairs)];
            $id = (string) Str::uuid7();
            $amount = 10000 + ($k * 37) % 500000;
            $entries[] = ['id' => $id, 'group_id' => $ws->group->id, 'company_id' => $company, 'number' => 'P-'.str_pad((string) (++$n), 7, '0', STR_PAD_LEFT), 'date' => $date,
                'kind' => 'manual', 'memo' => 'Load', 'total_minor' => $amount, 'created_at' => now()];
            foreach ([[$dr, $amount, 0, 0], [$cr, 0, $amount, 1]] as [$code, $d, $c, $pos]) {
                $lines[] = ['id' => (string) Str::uuid7(), 'group_id' => $ws->group->id, 'company_id' => $company, 'entry_id' => $id, 'account_id' => $acc[$code], 'date' => $date,
                    'debit_minor' => $d, 'credit_minor' => $c, 'position' => $pos];
            }
            if (count($entries) === 1000) {
                DB::table('acc_entries')->insert($entries);
                DB::table('acc_lines')->insert($lines);
                $entries = $lines = [];
            }
        }
    });
    DB::statement('ANALYZE acc_lines');

    // A year of monthly pay runs.
    $times = [];
    $time = function (string $name, callable $f) use (&$times): mixed {
        $start = hrtime(true);
        $r = $f();
        $times[$name][] = round((hrtime(true) - $start) / 1e6);

        return $r;
    };
    foreach (range(0, 11) as $m) {
        $pay = date('Y-m-25', strtotime("2026-03-01 +{$m} months"));
        $this->travelTo($pay.' 08:00:00');
        $run = $time('Start a pay run for 300 people', fn () => api('POST', 'payroll/runs', ['company_id' => $company, 'frequency' => 'monthly', 'pay_date' => $pay])->assertCreated()->json('data'));
        if ($m === 11) { // while the last run is still a draft
            foreach (range(1, 3) as $h) {
                $time('Change one payslip (works it out again)', fn () => api('PUT', "payroll/payslips/{$run['lines'][0]['id']}", ['overtime_hours' => $h])->assertOk());
            }
        }
        $time('Finalise it (posts the books, tells people)', fn () => api('POST', "payroll/runs/{$run['id']}/finalise")->assertOk());
    }
    $this->travelTo('2027-03-10 09:00:00');
    // Production's autovacuum keeps planner statistics current; do the same once after the bulk load.
    DB::connection('pgsql_owner')->statement('ANALYZE acc_lines, acc_entries, pay_runs, pay_run_lines, audit_events');
    foreach (range(1, 3) as $_) {
        $time('Open a pay run (300 payslips)', fn () => api('GET', "payroll/runs/{$run['id']}")->assertOk());
        $time('Trial balance', fn () => api('GET', "accounting/trial-balance?company_id={$company}&as_at=2027-02-28")->assertOk());
        $time('Profit and loss, a year', fn () => api('GET', "accounting/reports/profit-and-loss?company_id={$company}&from=2026-03-01&to=2027-02-28")->assertOk());
        $time('Balance sheet', fn () => api('GET', "accounting/reports/balance-sheet?company_id={$company}&as_at=2027-02-28")->assertOk());
        $time('Finance dashboard', fn () => api('GET', "accounting/dashboard?company_id={$company}")->assertOk());
        $time('Journals, first page', fn () => api('GET', "accounting/journals?company_id={$company}")->assertOk());
        $time('EMP201 months', fn () => api('GET', "payroll/emp201?company_id={$company}")->assertOk());
        $time('EMP501 annual, 300 certificates', fn () => api('GET', "payroll/emp501?company_id={$company}&year=2027&kind=annual")->assertOk());
    }
    $time('EMP501 file for e@syFile', fn () => api('GET', "payroll/emp501/file?company_id={$company}&year=2027&kind=annual&test=1")->assertOk());
    $time('Bank payments file, 300 people', fn () => api('GET', "payroll/runs/{$run['id']}/bank-file.csv")->assertOk());
    $time('Finance audit log, first page', fn () => api('GET', 'audit-events?area=finance')->assertOk());

    $summary = [];
    foreach ($times as $name => $ms) {
        sort($ms);
        $summary[$name] = ['runs' => count($ms), 'median_ms' => $ms[intdiv(count($ms), 2)], 'max_ms' => max($ms)];
    }
    $lineCount = (int) $ws->within(fn () => DB::table('acc_lines')->where('company_id', $company)->count());
    file_put_contents(storage_path('app/finance-performance.json'), json_encode(['ledger_lines' => $lineCount, 'people' => 300, 'pay_runs' => 12, 'results' => $summary], JSON_PRETTY_PRINT));
    fwrite(STDERR, json_encode($summary, JSON_PRETTY_PRINT)."\n");
    foreach ($summary as $name => $s) {
        // Budgets for this 2-core sandbox; a person waits at most a second or two (ADR-0111).
        $budget = match (true) {
            str_starts_with($name, 'Start a pay run') => 5000,
            str_starts_with($name, 'EMP501 file') => 2000,
            default => 1000,
        };
        expect($s['median_ms'])->toBeLessThan($budget, $name);
    }
})->group('performance');

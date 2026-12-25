<?php

declare(strict_types=1);

namespace App\Modules\Time\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Contracts\InvoiceDrafts;
use App\Modules\Billing\Events\InvoiceDeleted;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Contracts\JobPurchases;
use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Modules\Stock\Contracts\JobMaterials;
use App\Modules\Time\Models\JobBudget;
use App\Modules\Time\Models\TimeEntry;
use App\Modules\Time\Notifications\BudgetNews;
use App\Modules\Time\Permissions;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Live cost against budget (Sprint 24C, ADR-0056): labour from timesheets at
 * each entry's cost rate, parts used from stock (Sprint 40C), plus purchases (spent and still on order), for a
 * job or a project with its jobs. Billable hours become a draft invoice.
 */
final readonly class Costing
{
    public const BILLING = ['hourly', 'fixed', 'retainer'];

    public function __construct(
        private TimeAccess $access,
        private Jobs $jobs,
        private JobPurchases $purchases,
        private JobMaterials $materials,
        private InvoiceDrafts $invoices,
        private People $people,
        private Organisations $organisations,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
    ) {}

    /** @return array<string, mixed> */
    public function cost(string $jobId): array
    {
        $ref = $this->visible($jobId);
        $this->assertCost($ref->companyId);

        return $this->work($ref, true);
    }

    /**
     * Health per job for lists (projects page): state and percentage only.
     *
     * @param  list<string>  $jobIds
     * @return array<string, array{state: string, used_percent: int|null}>
     */
    public function states(array $jobIds): array
    {
        $out = [];
        foreach ($this->jobs->findMany(array_slice(array_values(array_unique($jobIds)), 0, 100)) as $id => $ref) {
            if ($this->access->can(Permissions::LOG, $ref->companyId) || $this->access->can(Permissions::COST, $ref->companyId)) {
                // A job without its own budget shows its project's (that's what its hours count against).
                $budgeted = $ref;
                if ($ref->parentId !== null && ! JobBudget::query()->where('job_id', $ref->id)->exists()) {
                    $budgeted = $this->jobs->find($ref->parentId) ?? $ref;
                }
                $w = $this->work($budgeted, false);
                $out[$id] = ['state' => (string) $w['state'], 'used_percent' => $w['used_percent']];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function setBudget(string $jobId, ?int $minor, ?int $minutes, int $alertPercent): array
    {
        $ref = $this->visible($jobId);
        $this->assertCost($ref->companyId);
        if ($alertPercent < 50 || $alertPercent > 99) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Warn between 50% and 99%.', ['errors' => ['alert_percent' => ['Warn between 50% and 99%.']]]);
        }
        $budget = JobBudget::query()->where('job_id', $jobId)->first() ?? new JobBudget(['company_id' => $ref->companyId, 'job_id' => $jobId]);
        $budget->fill(['budget_minor' => $minor, 'budget_minutes' => $minutes, 'alert_percent' => $alertPercent, 'alerted_percent' => 0, 'updated_by' => $this->access->userId()])->save();
        $this->audit->record('time.budget.set', 'job', $jobId, $ref->companyId, ['after' => ['budget_minor' => $minor, 'budget_minutes' => $minutes, 'alert_percent' => $alertPercent]]);
        $this->check($jobId);

        return $this->work($ref, true);
    }

    /**
     * Turns the job's (and its project jobs') billable, unbilled hours into a draft invoice.
     *
     * @return array{invoice_id: string, minutes: int, total_minor: int}
     */
    public function invoice(string $jobId, ?string $upTo): array
    {
        $ref = $this->visible($jobId);
        $this->assertCost($ref->companyId);
        if (! $this->invoices->canWrite($ref->companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t write invoices for this company.');
        }
        $ids = array_merge([$ref->id], $this->jobs->childIds($ref->id));
        $refs = $this->jobs->findMany($ids);
        $until = $upTo !== null ? Carbon::parse($upTo, Timesheets::TZ)->toDateString() : Timesheets::today()->toDateString();

        return DB::transaction(function () use ($ref, $ids, $refs, $until): array {
            $entries = TimeEntry::query()->whereIn('job_id', $ids)->where('billable', true)->whereNull('invoice_id')
                ->where(fn ($q) => $q->whereNull('started_at')->orWhereNotNull('ended_at'))->where('worked_on', '<=', $until)->lockForUpdate()->get();
            if ($entries->isEmpty()) {
                throw new ProblemException(422, 'nothing', 'Nothing to bill', 'There are no billable hours on this job that haven’t been invoiced.');
            }
            $names = $this->people->names(array_values($entries->pluck('user_id')->unique()->map(fn ($u): string => (string) $u)->all()));
            $missing = $entries->whereNull('bill_rate_minor')->pluck('user_id')->unique()->map(fn ($u): string => $names[(string) $u] ?? 'Someone')->values()->all();
            if ($missing !== []) {
                throw new ProblemException(422, 'no_rate', 'Bill rates missing', 'Set a bill rate for '.implode(', ', $missing).' first (Settings → Rates), then try again.');
            }
            $lines = [];
            foreach ($entries->groupBy(fn (TimeEntry $e): string => $e->job_id.'|'.$e->user_id.'|'.$e->bill_rate_minor) as $group) {
                /** @var TimeEntry $first */
                $first = $group->first();
                $minutes = (int) $group->sum('minutes');
                $job = $refs[(string) $first->job_id] ?? null;
                $lines[] = ['description' => ($job !== null ? "{$job->reference} {$job->title}" : 'Work').' · '.($names[$first->user_id] ?? 'Someone').' · '.Timesheets::hours($minutes),
                    'quantity_milli' => intdiv($minutes * 1000, 60), 'unit' => 'hours', 'unit_price_minor' => (int) $first->bill_rate_minor];
            }
            $from = Carbon::parse((string) $entries->min('worked_on'))->format('j M');
            $to = Carbon::parse((string) $entries->max('worked_on'))->format('j M Y');
            $draft = $this->invoices->draft($ref->companyId, $ref->clientId, "Work on {$ref->reference} {$ref->title}, {$from} – {$to}", $lines);
            TimeEntry::query()->whereIn('id', $entries->pluck('id'))->update(['invoice_id' => $draft['id']]);
            $minutes = (int) $entries->sum('minutes');
            $total = (int) $entries->sum(fn (TimeEntry $e): int => intdiv($e->minutes * (int) $e->bill_rate_minor, 60));
            $this->audit->record('time.hours.invoiced', 'job', $ref->id, $ref->companyId, ['after' => ['invoice_id' => $draft['id'], 'minutes' => $minutes]]);

            return ['invoice_id' => $draft['id'], 'minutes' => $minutes, 'total_minor' => $total];
        });
    }

    /**
     * How the job is billed (Sprint 27A): by the hour, a fixed fee or a monthly retainer.
     *
     * @return array<string, mixed>
     */
    public function setBilling(string $jobId, string $mode, ?int $feeMinor): array
    {
        $ref = $this->visible($jobId);
        $this->assertCost($ref->companyId);
        if (! in_array($mode, self::BILLING, true)) {
            throw $this->invalid('billing', 'Choose by the hour, a fixed fee or a monthly retainer.');
        }
        if ($mode !== 'hourly' && ($feeMinor === null || $feeMinor <= 0)) {
            throw $this->invalid('fee_minor', $mode === 'fixed' ? 'Enter the fixed fee.' : 'Enter the monthly retainer.');
        }
        $b = JobBudget::query()->where('job_id', $jobId)->first() ?? new JobBudget(['company_id' => $ref->companyId, 'job_id' => $jobId]);
        $b->fill(['billing' => $mode, 'fee_minor' => $mode === 'hourly' ? null : $feeMinor, 'updated_by' => $this->access->userId()])->save();
        $this->audit->record('time.billing.set', 'job', $jobId, $ref->companyId, ['after' => ['billing' => $mode, 'fee_minor' => $b->fee_minor]]);

        return $this->work($ref, true);
    }

    /**
     * "Bill this job" in one step (Sprint 27A): billable hours by the hour, the
     * fixed fee once, or this month's retainer. A fixed fee or retainer covers
     * the hours worked, so they won't be billed again.
     *
     * @return array{invoice_id: string, mode: string, total_minor: int, minutes: int}
     */
    public function bill(string $jobId): array
    {
        $ref = $this->visible($jobId);
        $b = JobBudget::query()->where('job_id', $jobId)->first();
        $mode = $b->billing ?? 'hourly';
        if ($mode === 'hourly') {
            return ['mode' => 'hourly'] + $this->invoice($jobId, null);
        }
        $this->assertCost($ref->companyId);
        if (! $this->invoices->canWrite($ref->companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t write invoices for this company.');
        }
        /** @var JobBudget $b */
        $month = Timesheets::today()->format('Y-m');
        $label = Timesheets::today()->format('F Y');
        if ($mode === 'fixed' && $b->fixed_invoice_id !== null) {
            throw new ProblemException(409, 'billed', 'Already billed', 'The fixed fee for this job is already on an invoice.');
        }
        if ($mode === 'retainer' && $b->retainer_through !== null && $b->retainer_through >= $month) {
            throw new ProblemException(409, 'billed', 'Already billed', "The retainer for {$label} is already on an invoice.");
        }
        $ids = array_merge([$ref->id], $this->jobs->childIds($ref->id));

        return DB::transaction(function () use ($ref, $b, $mode, $month, $label, $ids): array {
            $title = $mode === 'fixed' ? "Fixed fee: {$ref->reference} {$ref->title}" : "Retainer for {$label}: {$ref->reference} {$ref->title}";
            $draft = $this->invoices->draft($ref->companyId, $ref->clientId, $title, [['description' => $title, 'quantity_milli' => 1000, 'unit' => null, 'unit_price_minor' => (int) $b->fee_minor]]);
            $covered = TimeEntry::query()->whereIn('job_id', $ids)->whereNull('invoice_id')->where(fn ($q) => $q->whereNull('started_at')->orWhereNotNull('ended_at'))
                ->when($mode === 'retainer', fn ($q) => $q->where('worked_on', '<=', Timesheets::today()->endOfMonth()->toDateString()));
            $minutes = (int) (clone $covered)->sum('minutes');
            $covered->update(['invoice_id' => $draft['id']]);
            $b->forceFill($mode === 'fixed' ? ['fixed_invoice_id' => $draft['id']] : ['retainer_through' => $month, 'retainer_invoice_id' => $draft['id']])->save();
            $this->audit->record('time.job.billed', 'job', $ref->id, $ref->companyId, ['after' => ['invoice_id' => $draft['id'], 'mode' => $mode]]);

            return ['invoice_id' => $draft['id'], 'mode' => $mode, 'total_minor' => (int) $b->fee_minor, 'minutes' => $minutes];
        });
    }

    /** Warns the job's owner and whoever set the budget when cost crosses the warning level or the budget. */
    public function check(string $jobId): void
    {
        $ref = $this->jobs->find($jobId);
        if ($ref === null) {
            return;
        }
        $budget = JobBudget::query()->where('job_id', $ref->id)->first();
        if (! $budget instanceof JobBudget && $ref->parentId !== null) {
            $this->check($ref->parentId);

            return;
        }
        if (! $budget instanceof JobBudget) {
            return;
        }
        $w = $this->work($ref, false);
        $used = max((int) ($w['used_percent'] ?? 0), (int) ($w['hours_percent'] ?? 0));
        $level = $used >= 100 ? 100 : ($used >= $budget->alert_percent ? $budget->alert_percent : 0);
        if ($level > $budget->alerted_percent) {
            $budget->forceFill(['alerted_percent' => $level])->save();
            $to = array_values(array_unique(array_filter([$ref->ownerId, $budget->updated_by])));
            $this->people->notify($to, (new BudgetNews($level >= 100, $ref->reference, $ref->title, $used, $this->webUrl($ref->companyId, '/jobs/'.$ref->id)))
                ->withBrand($this->organisations->mailBrand($ref->companyId)));
        } elseif ($level < $budget->alerted_percent) {
            $budget->forceFill(['alerted_percent' => $level])->save();
        }
        if ($ref->parentId !== null) {
            $this->check($ref->parentId);
        }
    }

    public function supplierInvoiceConfirmed(SupplierInvoiceConfirmed $event): void
    {
        if ($event->orderId === null) {
            return;
        }
        $this->inWorkspace($event->groupId, function () use ($event): void {
            $job = $this->purchases->jobOfOrder((string) $event->orderId);
            if ($job !== null) {
                $this->check($job);
            }
        });
    }

    public function invoiceDeleted(InvoiceDeleted $event): void
    {
        $this->inWorkspace($event->groupId, function () use ($event): void {
            TimeEntry::query()->where('invoice_id', $event->invoiceId)->update(['invoice_id' => null]);
            // A deleted fixed-fee or retainer invoice can be billed again (Sprint 27A).
            JobBudget::query()->where('fixed_invoice_id', $event->invoiceId)->update(['fixed_invoice_id' => null]);
            foreach (JobBudget::query()->where('retainer_invoice_id', $event->invoiceId)->get() as $b) {
                $prev = $b->retainer_through !== null ? Carbon::createFromFormat('Y-m-d', $b->retainer_through.'-01')?->subMonthNoOverflow()->format('Y-m') : null;
                $b->forceFill(['retainer_through' => $prev, 'retainer_invoice_id' => null])->save();
            }
        });
    }

    // --- helpers ---

    /** @return array<string, mixed> */
    private function work(JobRef $ref, bool $detail): array
    {
        $ids = array_merge([$ref->id], $this->jobs->childIds($ref->id));
        $entries = TimeEntry::query()->whereIn('job_id', $ids)->get();
        $minutes = 0;
        $labour = 0;
        $missingCost = false;
        $billMinutes = 0;
        $billMinor = 0;
        $missingBill = false;
        $byPerson = [];
        foreach ($entries as $e) {
            /** @var TimeEntry $e */
            $m = $e->running() ? (int) floor(($e->started_at?->diffInSeconds(Carbon::now(), true) ?? 0) / 60) : $e->minutes;
            $minutes += $m;
            $byPerson[$e->user_id] = ($byPerson[$e->user_id] ?? 0) + $m;
            if ($e->cost_rate_minor === null) {
                $missingCost = $missingCost || $m > 0;
            } else {
                $labour += intdiv($m * $e->cost_rate_minor, 60);
            }
            if ($e->billable && $e->invoice_id === null && ! $e->running()) {
                $billMinutes += $m;
                $e->bill_rate_minor === null ? $missingBill = true : $billMinor += intdiv($m * $e->bill_rate_minor, 60);
            }
        }
        $buy = ['spent_minor' => 0, 'committed_minor' => 0];
        foreach ($this->purchases->forJobs($ids) as $p) {
            $buy['spent_minor'] += $p['spent_minor'];
            $buy['committed_minor'] += $p['committed_minor'];
        }
        $parts = array_sum($this->materials->forJobs($ids));
        $budget = JobBudget::query()->where('job_id', $ref->id)->first();
        $total = $labour + $buy['spent_minor'] + $parts;
        $used = $budget?->budget_minor ? (int) floor(($total + $buy['committed_minor']) * 100 / $budget->budget_minor) : null;
        $hoursUsed = $budget?->budget_minutes ? (int) floor($minutes * 100 / $budget->budget_minutes) : null;
        $worst = max($used ?? -1, $hoursUsed ?? -1);
        $state = $budget === null || $worst < 0 ? 'none' : ($worst > 100 ? 'red' : ($worst >= $budget->alert_percent ? 'amber' : 'ok'));

        $out = [
            'job_id' => $ref->id,
            'jobs' => count($ids),
            'budget' => $budget === null || ($budget->budget_minor === null && $budget->budget_minutes === null) ? null : ['minor' => $budget->budget_minor, 'minutes' => $budget->budget_minutes, 'alert_percent' => $budget->alert_percent],
            'billing' => ['mode' => $budget->billing ?? 'hourly', 'fee_minor' => $budget?->fee_minor, 'fixed_billed' => $budget?->fixed_invoice_id !== null,
                'retainer_through' => $budget?->retainer_through],
            'state' => $state,
            'used_percent' => $used,
            'hours_percent' => $hoursUsed,
        ];
        if (! $detail) {
            return $out;
        }
        $names = $this->people->names(array_values(array_map('strval', array_keys($byPerson))));
        arsort($byPerson);

        return $out + [
            'labour' => ['minutes' => $minutes, 'minor' => $labour, 'missing_rates' => $missingCost],
            'purchases' => $buy,
            'parts' => ['minor' => $parts],
            'total_minor' => $total,
            'forecast_minor' => $total + $buy['committed_minor'],
            'billable' => ['minutes' => $billMinutes, 'minor' => $billMinor, 'missing_rates' => $missingBill],
            'invoiced_minutes' => (int) $entries->whereNotNull('invoice_id')->sum('minutes'),
            'people' => array_map(fn (string $u, int $m): array => ['user' => ['id' => $u, 'name' => $names[$u] ?? 'Someone'], 'minutes' => $m], array_map('strval', array_keys($byPerson)), array_values($byPerson)),
            'client' => $ref->clientId !== null,
            'can' => ['rates' => $this->access->can(Permissions::RATES, $ref->companyId), 'invoice' => $this->invoices->canWrite($ref->companyId)],
        ];
    }

    private function visible(string $jobId): JobRef
    {
        return $this->jobs->find($jobId) ?? throw new ProblemException(404, 'not_found', 'Not found', 'That job isn’t available.');
    }

    private function assertCost(string $companyId): void
    {
        if (! $this->access->can(Permissions::COST, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see costs in this company.');
        }
    }

    /** @param \Closure(): mixed $fn */
    private function inWorkspace(string $groupId, \Closure $fn): void
    {
        $companies = $this->tenancy->run(new TenantContext($groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($groupId, $companies), $fn);
    }

    private function webUrl(string $companyId, string $path): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').$path;
    }

    private function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}

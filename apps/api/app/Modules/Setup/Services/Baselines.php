<?php

declare(strict_types=1);

namespace App\Modules\Setup\Services;

use App\Modules\Approvals\Contracts\ApprovalsOverview;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Inbox\Contracts\InboxOverview;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Setup\Models\Baseline;
use App\Modules\Targets\Contracts\TimeTargets;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Carbon;

/**
 * The pilot's starting point (Sprint 48B, ADR-0140): the owner's answers about how the
 * company works today, and measurements from the app taken as the pilot runs. Sprint 50
 * compares them. Counts and estimates only, never names or messages.
 */
final readonly class Baselines
{
    /** @var array<string, array{label: string, help: string, unit: string, max: int, measured: string|null}> */
    public const QUESTIONS = [
        'enquiries_per_week' => ['label' => 'New enquiries or jobs a week', 'help' => 'Calls, WhatsApps and emails that turn into work.', 'unit' => 'a week', 'max' => 100000, 'measured' => 'jobs_created_7d'],
        'jobs_done_per_week' => ['label' => 'Jobs finished a week', 'help' => 'Roughly, on a normal week.', 'unit' => 'a week', 'max' => 100000, 'measured' => 'jobs_done_7d'],
        'late_percent' => ['label' => 'Jobs that finish later than promised', 'help' => 'Out of every 100 jobs.', 'unit' => '%', 'max' => 100, 'measured' => 'late_percent'],
        'first_reply_hours' => ['label' => 'Hours before a new enquiry gets a first answer', 'help' => 'On a normal working day.', 'unit' => 'hours', 'max' => 720, 'measured' => null],
        'approval_days' => ['label' => 'Days to get a quote or purchase approved', 'help' => 'From asking to a yes or no.', 'unit' => 'days', 'max' => 90, 'measured' => 'approval_wait_days'],
        'admin_hours_per_week' => ['label' => 'Hours a week spent chasing, re-typing and searching', 'help' => 'For the whole team. We’ll ask again at the end of the pilot.', 'unit' => 'hours a week', 'max' => 10000, 'measured' => null],
    ];

    public const TOOLS = ['WhatsApp groups', 'Email', 'Excel or Google Sheets', 'Paper or a whiteboard', 'Accounting software', 'Another system'];

    public function __construct(private Access $access, private AuthFactory $auth, private Organisations $organisations, private Jobs $jobs,
        private TimeTargets $targets, private InboxOverview $inbox, private ApprovalsOverview $approvals, private AuditTrail $audit) {}

    /** @return list<array{company_id: string, company: string, before: array{values: array<string, mixed>, taken_at: string}|null, measured: list<array{values: array<string, mixed>, taken_at: string}>}> */
    public function overview(): array
    {
        $names = $this->organisations->companyNames();
        $mine = $this->companies();
        $rows = Baseline::query()->whereIn('company_id', $mine)->orderBy('taken_at')->get()->groupBy('company_id');
        $out = [];
        foreach ($mine as $id) {
            $list = $rows->get($id) ?? collect();
            $before = $list->where('kind', 'before')->last();
            $out[] = ['company_id' => $id, 'company' => $names[$id] ?? '', 'before' => $before === null ? null : ['values' => $before->values, 'taken_at' => $before->taken_at->toIso8601String()],
                'measured' => array_values($list->where('kind', 'measured')->take(-12)->map(fn (Baseline $b): array => ['values' => $b->values, 'taken_at' => $b->taken_at->toIso8601String()])->all())];
        }

        return $out;
    }

    /** @param array<string, mixed> $values */
    public function saveBefore(string $companyId, array $values): void
    {
        $this->assertCan($companyId);
        $clean = [];
        foreach (self::QUESTIONS as $key => $q) {
            $v = $values[$key] ?? null;
            if ($v !== null && $v !== '') {
                if (! is_numeric($v) || (float) $v < 0 || (float) $v > $q['max']) {
                    throw new ProblemException(422, 'validation', 'Some details need fixing', "“{$q['label']}” should be a number from 0 to {$q['max']}.", ['errors' => [$key => ["Use a number from 0 to {$q['max']}."]]]);
                }
                $clean[$key] = round((float) $v, 1);
            }
        }
        $clean['tools'] = array_values(array_intersect(self::TOOLS, (array) ($values['tools'] ?? [])));
        $pain = is_string($values['pain'] ?? null) ? trim(strip_tags($values['pain'])) : '';
        $clean['pain'] = $pain !== '' ? mb_substr($pain, 0, 500) : null;
        Baseline::create(['company_id' => $companyId, 'kind' => 'before', 'values' => $clean, 'taken_by' => $this->me(), 'taken_at' => now()]);
        $this->audit->record('setup.baseline.saved', 'company', $companyId, $companyId);
    }

    /** @return array<string, mixed> what the app measures for a company now */
    public function measure(string $companyId): array
    {
        $this->assertCan($companyId);
        $stats = $this->jobs->stats(['company_id' => $companyId]);
        $t = $this->targets->overview([$companyId]);
        $finished = $t['met_30d'] + $t['missed_30d'];
        $inbox = $this->inbox->counts([$companyId]);
        $approvals = $this->approvals->pending([$companyId]);
        $values = [
            'jobs_open' => $stats->open, 'jobs_overdue' => $stats->overdue, 'jobs_created_7d' => $stats->created7d, 'jobs_done_7d' => $stats->done7d,
            'late_percent' => $finished > 0 ? (int) round($t['missed_30d'] / $finished * 100) : null, 'targets_finished_30d' => $finished,
            'inbox_open' => $inbox['open'], 'inbox_waiting_over_day' => $inbox['waiting_over_day'],
            'approvals_pending' => $approvals['pending'],
            'approval_wait_days' => $approvals['oldest_since'] !== null ? round(Carbon::parse($approvals['oldest_since'])->diffInHours(now()) / 24, 1) : null,
        ];
        Baseline::create(['company_id' => $companyId, 'kind' => 'measured', 'values' => $values, 'taken_by' => $this->me(), 'taken_at' => now()]);

        return $values;
    }

    /** @return list<string> */
    private function companies(): array
    {
        return array_values(array_filter($this->access->companiesWhere('setup.company.run'), fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }

    private function assertCan(string $companyId): void
    {
        if (! in_array($companyId, $this->companies(), true)) {
            throw new AuthorizationException('You can’t record the starting point for this company.');
        }
    }

    private function me(): ?string
    {
        $id = $this->auth->guard()->id();

        return is_string($id) ? $id : null;
    }
}

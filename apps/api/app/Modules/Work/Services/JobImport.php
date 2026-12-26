<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Contracts\WorkspaceStage;
use App\Modules\Work\Data\JobInput;
use App\Modules\Work\Permissions;
use App\Support\Csv\CsvSheet;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Open jobs from a spreadsheet (Sprint 48B, ADR-0140), so work in progress moves over
 * on go-live day. Columns are found by heading: title, details, client, client email or
 * cell, who (a person's name), status, priority, due date, job type and old reference.
 * First a check shows each row; then the good rows become jobs, each on its own.
 */
final readonly class JobImport
{
    public const MAX_ROWS = 1000;

    private const PRIORITY_WORDS = ['low' => 'low', 'normal' => 'normal', 'medium' => 'normal', 'high' => 'high', 'urgent' => 'urgent', 'asap' => 'urgent'];

    public function __construct(private JobService $jobs, private JobTypes $jobTypes, private JobAccess $access, private People $people, private ClientDirectory $clients,
        private Organisations $organisations, private WorkspaceStage $stage, private AuditTrail $audit) {}

    /**
     * @return array{rows: list<array{row: int, title: string, company: string|null, client: string|null, who: string|null, status: string, message: string}>, unused_columns: list<string>, ready: int, added: int, errors: int, saved: bool}
     */
    public function run(string $csv, string $companyId, bool $save): array
    {
        if (! $this->stage->allowsRealData()) {
            throw new ProblemException(409, 'real-data-not-yet', 'Not yet', 'Real jobs can be imported once Unified Work Hub confirms the hosting safeguards for your workspace.');
        }
        $this->access->assert(Permissions::JOB_CREATE, $companyId, 'You can’t create jobs in this company.');
        // Moving work over hands jobs to other people, so it needs the right to assign.
        $this->access->assert(Permissions::JOB_ASSIGN, $companyId, 'Ask someone who can give jobs to people to import them.');
        $company = $this->organisations->companyNames()[$companyId] ?? throw new ProblemException(404, 'not-found', 'Not found', 'No such company.');

        $sheet = CsvSheet::parse($csv, self::MAX_ROWS, 'jobs');
        $col = [
            'title' => $sheet->column(['title', 'job', 'subject', 'what', 'task', 'job title']),
            'details' => $sheet->column(['details', 'description', 'notes', 'note']),
            'client' => $sheet->column(['client', 'customer', 'client name', 'customer name']),
            'email' => $sheet->column(['client email', 'customer email', 'email', 'e-mail']),
            'phone' => $sheet->column(['client cell', 'customer cell', 'cell', 'phone', 'mobile', 'whatsapp']),
            'who' => $sheet->column(['who', 'owner', 'assigned to', 'technician', 'person', 'staff']),
            'status' => $sheet->column(['status', 'stage', 'state']),
            'priority' => $sheet->column(['priority', 'urgency']),
            'due' => $sheet->column(['due', 'due date', 'deadline', 'due on']),
            'type' => $sheet->column(['type', 'job type', 'kind']),
            'ref' => $sheet->column(['reference', 'ref', 'old reference', 'job number', 'number']),
        ];
        if ($col['title'] === null) {
            throw CsvSheet::fail('The first row needs headings, with a “Title” column.');
        }
        $types = $this->jobTypes->forCompany($companyId);
        $defaultType = $this->jobTypes->defaultFor($companyId);
        $typeByName = [];
        foreach ($types as $t) {
            $typeByName[mb_strtolower($t->name)] = $t;
            $typeByName[$t->key] = $t;
        }
        $staff = [];
        foreach ($this->people->assignable($companyId) as $p) {
            $staff[mb_strtolower($p['name'])][] = $p;
            $staff[mb_strtolower(strtok($p['name'], ' ') ?: $p['name'])][] = $p;
        }

        $rows = [];
        $plan = [];
        foreach ($sheet->rows as $i => $cells) {
            $n = $i + 2;
            $title = CsvSheet::cell($cells, $col['title'], 200);
            $typeText = CsvSheet::cell($cells, $col['type'], 80);
            $type = $typeText !== '' ? ($typeByName[mb_strtolower($typeText)] ?? null) : null;
            $statusText = mb_strtolower(CsvSheet::cell($cells, $col['status'], 60));
            $status = null;
            if ($statusText !== '') {
                $statuses = ($type ?? $defaultType)->statuses;
                foreach ($statuses as $s) {
                    if (mb_strtolower($s['name']) === $statusText || $s['key'] === $statusText) {
                        $status = $s;
                    }
                }
            }
            $priorityText = mb_strtolower(CsvSheet::cell($cells, $col['priority'], 20));
            $whoText = mb_strtolower(CsvSheet::cell($cells, $col['who'], 120));
            $who = $whoText !== '' ? ($staff[$whoText] ?? []) : [];
            $dueText = CsvSheet::cell($cells, $col['due'], 30);
            $due = $dueText !== '' ? self::date($dueText) : null;
            $clientName = CsvSheet::cell($cells, $col['client'], 120);
            $email = filter_var(CsvSheet::cell($cells, $col['email'], 190), FILTER_VALIDATE_EMAIL) ?: null;
            $phoneText = CsvSheet::cell($cells, $col['phone'], 40);
            $phone = preg_match('/^[+\d\s()-]{9,30}$/', $phoneText) === 1 ? $phoneText : null;
            $notes = [];
            $error = match (true) {
                $title === '' => 'No title.',
                $typeText !== '' && $type === null => "No job type called “{$typeText}”.",
                $statusText !== '' && $status === null => "No status called “{$statusText}” for this job type.",
                $statusText !== '' && in_array($status['category'] ?? null, ['done', 'cancelled'], true) => 'Finished jobs stay in your old system; only open work moves over.',
                $priorityText !== '' && ! isset(self::PRIORITY_WORDS[$priorityText]) => 'Priority should be low, normal, high or urgent.',
                $whoText !== '' && count($who) === 0 => "Nobody called “{$whoText}” works in {$company} yet. Invite them first, or leave it blank.",
                $whoText !== '' && count(array_unique(array_column($who, 'id'))) > 1 => "More than one person is called “{$whoText}”: use their full name.",
                $dueText !== '' && $due === null => 'Write the due date like 2027-01-31 or 31/01/2027.',
                default => null,
            };
            if ($error === null && $clientName !== '' && $email === null && $phone === null) {
                $notes[] = 'No client email or cell, so the client name goes in the details.';
            }
            $rows[] = ['row' => $n, 'title' => $title, 'company' => $company, 'client' => $clientName !== '' ? $clientName : null, 'who' => $who[0]['name'] ?? null,
                'status' => $error === null ? 'ready' : 'error', 'message' => $error ?? ($notes[0] ?? 'Will become a job.')];
            if ($error === null) {
                $details = CsvSheet::cell($cells, $col['details'], 5000);
                $ref = CsvSheet::cell($cells, $col['ref'], 60);
                $extra = array_filter([$ref !== '' ? "Old reference: {$ref}" : null, $clientName !== '' && $email === null && $phone === null ? "Client: {$clientName}" : null]);
                $plan[count($rows) - 1] = ['title' => $title, 'details' => trim($details.($extra !== [] ? "\n\n".implode("\n", $extra) : '')) ?: null, 'type' => $type?->id,
                    'status' => $status['key'] ?? null, 'priority' => self::PRIORITY_WORDS[$priorityText] ?? 'normal', 'owner' => $who[0]['id'] ?? null, 'due' => $due,
                    'client' => $clientName !== '' && ($email !== null || $phone !== null) ? [$clientName, $email, $phone] : null];
            }
        }

        $added = 0;
        if ($save && $plan !== []) {
            $batch = (string) Str::uuid7();
            foreach ($plan as $index => $p) {
                try {
                    $clientId = null;
                    if ($p['client'] !== null) {
                        [$name, $email, $phone] = $p['client'];
                        $clientId = ($this->clients->findByContact($email, $phone) ?? $this->clients->remember($name, $email, $phone, $companyId))->id;
                    }
                    $job = $this->jobs->create($companyId, new JobInput(title: $p['title'], description: $p['details'], priority: $p['priority'], jobTypeId: $p['type'],
                        ownerSet: true, ownerId: $p['owner'], dueSet: $p['due'] !== null, dueAt: $p['due'], clientSet: $clientId !== null, clientId: $clientId),
                        source: ['source_module' => 'import', 'source_id' => $batch, 'source_label' => 'Spreadsheet import']);
                    if ($p['status'] !== null && $p['status'] !== $job->status) {
                        $this->jobs->update($job, new JobInput(status: $p['status']));
                    }
                    $rows[$index] = [...$rows[$index], 'status' => 'added', 'message' => 'Added as '.$job->reference.'.'];
                    $added++;
                } catch (ProblemException $e) {
                    $rows[$index] = [...$rows[$index], 'status' => 'error', 'message' => $e->detail];
                }
            }
            $this->audit->record('work.jobs.imported', 'company', $companyId, $companyId, ['after' => ['added' => $added, 'rows' => count($rows)]]);
        }

        return ['rows' => $rows, 'unused_columns' => $sheet->unused(array_values($col)), 'ready' => count($plan), 'added' => $added, 'errors' => count(array_filter($rows, fn (array $r): bool => $r['status'] === 'error')), 'saved' => $save];
    }

    private static function date(string $text): ?Carbon
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d', 'd.m.Y'] as $format) {
            $d = \DateTimeImmutable::createFromFormat('!'.$format, $text, new \DateTimeZone('Africa/Johannesburg'));
            if ($d !== false && $d->format($format) === $text) {
                return Carbon::instance($d)->setTime(17, 0)->utc();
            }
        }

        return null;
    }
}

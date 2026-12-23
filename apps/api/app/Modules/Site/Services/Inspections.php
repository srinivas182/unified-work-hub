<?php

declare(strict_types=1);

namespace App\Modules\Site\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Site\Models\Checklist;
use App\Modules\Site\Models\Inspection;
use App\Modules\Site\Permissions;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Safety inspections (Sprint 27B, ADR-0068) from checklists based on the
 * Construction Regulations, 2014 (OHS Act). Every failed item becomes a job
 * so it gets fixed, not just recorded.
 */
final readonly class Inspections
{
    /** Checklists every company starts with; they can add their own. */
    public const PRESETS = [
        'Weekly site safety (Construction Regulations, 2014)' => [
            'Health and safety file on site and up to date',
            'Scaffolding inspected and tagged by a competent person',
            'Excavations shored or sloped, and barricaded',
            'Fall protection in place for work at height',
            'Everyone wearing PPE: hard hat, boots, reflective vest',
            'First-aid kit stocked and a first aider on site',
            'Fire extinguishers serviced and easy to reach',
            'Electrical: boards closed, leads undamaged, earth leakage tested',
            'Walkways clear and rubble removed',
            'Hazardous substances stored and labelled',
        ],
        'Daily toolbox talk' => [
            'Today’s tasks and their dangers explained',
            'Everyone signed the attendance register',
            'Tools and machinery checked before use',
            'Emergency exits and assembly point known',
        ],
    ];

    public function __construct(private SiteAccess $site, private Jobs $jobs, private AuditTrail $audit) {}

    /** @return list<array{id: string, name: string, items: list<string>}> */
    public function checklists(string $companyId): array
    {
        $this->ensure($companyId);

        return array_values(Checklist::query()->where('company_id', $companyId)->where('active', true)->orderBy('name')->get()
            ->map(fn (Checklist $c): array => ['id' => $c->id, 'name' => $c->name, 'items' => $c->items])->all());
    }

    /**
     * @param  list<string>  $items
     * @return array{id: string, name: string, items: list<string>}
     */
    public function saveChecklist(string $companyId, ?string $id, string $name, array $items): array
    {
        $this->site->assert(Permissions::CHECKLISTS, $companyId, 'Only owners, admins and supervisors change safety checklists.');
        $items = array_values(array_filter(array_map(fn (string $i): string => mb_substr(trim($i), 0, 200), $items), fn (string $i): bool => $i !== ''));
        if (mb_strlen(trim($name)) < 3 || $items === [] || count($items) > 60) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Give the checklist a name and 1 to 60 items.', ['errors' => ['items' => ['Give the checklist a name and 1 to 60 items.']]]);
        }
        $c = $id !== null ? Checklist::query()->where('company_id', $companyId)->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'No such checklist.')
            : new Checklist(['company_id' => $companyId]);
        $c->fill(['name' => mb_substr(trim($name), 0, 120), 'items' => $items, 'active' => true])->save();

        return ['id' => $c->id, 'name' => $c->name, 'items' => $c->items];
    }

    /** @return array<string, mixed> */
    public function list(string $jobId): array
    {
        $job = $this->site->job($jobId);

        return ['can_write' => $this->site->can(Permissions::LOG, $job->companyId), 'checklists' => $this->checklists($job->companyId),
            'inspections' => array_values(Inspection::query()->where('job_id', $job->id)->latest()->limit(30)->get()->map(fn (Inspection $i): array => $this->present($i))->all())];
    }

    /**
     * Records an inspection; each failed item becomes a job linked to this one.
     *
     * @param  list<array{item: string, result: string, note?: string|null}>  $results
     * @return array<string, mixed>
     */
    public function record(string $jobId, string $checklistId, array $results): array
    {
        $job = $this->site->job($jobId);
        $this->site->assert(Permissions::LOG, $job->companyId, 'You can’t record inspections for this company.');
        $checklist = Checklist::query()->where('company_id', $job->companyId)->find($checklistId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'No such checklist.');
        $byItem = [];
        foreach ($results as $r) {
            $byItem[$r['item']] = $r;
        }
        $out = [];
        foreach ($checklist->items as $item) {
            $r = $byItem[$item] ?? null;
            if ($r === null || ! in_array($r['result'], ['pass', 'fail', 'na'], true)) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', "Answer every item, including “{$item}”.", ['errors' => ['results' => ["Answer every item, including “{$item}”."]]]);
            }
            $note = isset($r['note']) && trim((string) $r['note']) !== '' ? mb_substr(trim((string) $r['note']), 0, 300) : null;
            if ($r['result'] === 'fail' && $note === null) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', "Say what’s wrong with “{$item}”.", ['errors' => ['results' => ["Say what’s wrong with “{$item}”."]]]);
            }
            $out[] = ['item' => $item, 'result' => $r['result'], 'note' => $note, 'job_id' => null];
        }

        return DB::transaction(function () use ($job, $checklist, $out): array {
            $failed = array_values(array_filter($out, fn (array $r): bool => $r['result'] === 'fail'));
            $i = Inspection::query()->create(['company_id' => $job->companyId, 'job_id' => $job->id, 'checklist' => $checklist->name, 'results' => $out,
                'failed' => count($failed), 'done_by' => $this->site->me()]);
            foreach ($out as $k => $r) {
                if ($r['result'] === 'fail') {
                    $new = $this->jobs->createFromSource($job->companyId, 'Safety: '.$r['item'], "{$r['note']}\n\nFound in the {$checklist->name} inspection on {$job->reference} {$job->title}.",
                        'site', $i->id, 'Safety inspection', $job->ownerId, $job->clientId);
                    $out[$k]['job_id'] = $new->id;
                }
            }
            $i->forceFill(['results' => $out])->save();
            $this->audit->record('site.inspection.recorded', 'job', $job->id, $job->companyId, ['after' => ['checklist' => $checklist->name, 'failed' => count($failed)]]);

            return $this->present($i);
        });
    }

    private function ensure(string $companyId): void
    {
        if (Checklist::query()->where('company_id', $companyId)->exists()) {
            return;
        }
        foreach (self::PRESETS as $name => $items) {
            Checklist::query()->create(['company_id' => $companyId, 'name' => $name, 'items' => $items, 'active' => true]);
        }
    }

    /** @return array<string, mixed> */
    private function present(Inspection $i): array
    {
        return ['id' => $i->id, 'checklist' => $i->checklist, 'failed' => $i->failed, 'results' => $i->results, 'done_at' => $i->created_at->toIso8601String()];
    }
}

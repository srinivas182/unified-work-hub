<?php

declare(strict_types=1);

namespace App\Modules\Work\Summaries;

use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobTask;
use App\Modules\Work\Services\JobReader;
use App\Support\Http\ProblemException;
use App\Support\Insights\Insight;
use App\Support\Summaries\RecordSummary;
use Illuminate\Support\Carbon;

/** A job: checklist done, when it is due, how long it has been open, linked jobs (Sprint 53E, ADR-0146). */
final readonly class JobSummary implements RecordSummary
{
    public function __construct(private JobReader $reader) {}

    public function subject(): string
    {
        return 'job';
    }

    public function owns(): bool
    {
        return true;
    }

    public function figures(string $id): ?array
    {
        try {
            $job = $this->reader->find($id);
        } catch (ProblemException) {
            return null;
        }
        $tasks = JobTask::query()->where('job_id', $job->id)->get(['done_at']);
        $done = $tasks->whereNotNull('done_at')->count();
        $open = $job->isOpen();
        $now = Carbon::now();
        $due = $job->due_at;
        $dueFigure = $due === null ? Insight::kpi('due', 'Deadline', null, hint: 'No deadline set')
            : ($open && $due->lt($now) ? Insight::kpi('due', 'Late by', round($due->diffInHours($now) / 24, 1), 'days', 'bad')
            : Insight::kpi('due', $open ? 'Due in' : 'Was due', round(abs($now->diffInHours($due)) / 24, 1), 'days', $open && $due->diffInHours($now, true) < 24 ? 'warn' : 'neutral'));
        $kids = Job::query()->where('parent_id', $job->id)->whereNull('archived_at')->get(['status_category']);

        return array_values(array_filter([
            Insight::kpi('checklist', 'Checklist done', $tasks->count() > 0 ? (int) round($done / $tasks->count() * 100) : null, 'percent', $tasks->count() > 0 && $done === $tasks->count() ? 'good' : 'neutral', hint: $tasks->count() > 0 ? "{$done} of {$tasks->count()}" : 'No checklist'),
            $dueFigure,
            Insight::kpi('age', $open ? 'Open for' : 'Took', round(($job->created_at ?? $now)->diffInHours($open ? $now : ($job->closed_at ?? $now)) / 24, 1), 'days'),
            $kids->isNotEmpty() ? Insight::kpi('children', 'Jobs inside done', (int) round($kids->whereIn('status_category', ['done', 'cancelled'])->count() / $kids->count() * 100), 'percent', hint: $kids->count().' jobs') : null,
        ]));
    }
}

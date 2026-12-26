<?php

declare(strict_types=1);

namespace App\Modules\Work\Summaries;

use App\Modules\Work\Permissions;
use App\Modules\Work\Services\JobAccess;
use App\Modules\Work\Services\JobQuery;
use App\Support\Insights\Insight;
use App\Support\Summaries\RecordSummary;

/** A client’s jobs: open now and finished in 90 days, as far as the person can see (Sprint 53E, ADR-0146). */
final readonly class ClientJobsSummary implements RecordSummary
{
    public function __construct(private JobQuery $jobs, private JobAccess $access) {}

    public function subject(): string
    {
        return 'client';
    }

    public function owns(): bool
    {
        return false;
    }

    public function figures(string $id): ?array
    {
        if ($this->access->companiesWhere(Permissions::JOB_VIEW) === [] && $this->access->companiesWhere(Permissions::JOB_VIEW_OWN) === []) {
            return null;
        }
        $jobs = $this->jobs->build(['client' => $id]);

        return [
            Insight::kpi('open_jobs', 'Open jobs', (clone $jobs)->whereIn('status_category', ['open', 'active'])->count()),
            Insight::kpi('done_90', 'Jobs finished (90 days)', (clone $jobs)->where('status_category', 'done')->where('closed_at', '>=', now()->subDays(90))->count(), tone: 'good'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Clients\Summaries;

use App\Modules\Clients\Services\Clients;
use App\Support\Http\ProblemException;
use App\Support\Insights\Insight;
use App\Support\Summaries\RecordSummary;

/** A client: companies serving them, last contact, client since (Sprint 53E, ADR-0146). */
final readonly class ClientSummary implements RecordSummary
{
    public function __construct(private Clients $clients) {}

    public function subject(): string
    {
        return 'client';
    }

    public function owns(): bool
    {
        return true;
    }

    public function figures(string $id): ?array
    {
        try {
            $c = $this->clients->find($id);
        } catch (ProblemException) {
            return null;
        }
        $since = $c->last_contact_at;

        return [
            Insight::kpi('last_contact', 'Last in touch', $since !== null ? round($since->diffInHours(now()) / 24, 0) : null, 'days',
                $since === null || $since->lt(now()->subDays(90)) ? 'bad' : ($since->lt(now()->subDays(30)) ? 'warn' : 'good'),
                hint: $since === null ? 'Not yet: time to call' : ($since->lt(now()->subDays(90)) ? 'Cold: time to call' : ($since->lt(now()->subDays(30)) ? 'Cooling: get in touch soon' : 'Warm'))),
            Insight::kpi('companies', 'Your companies serving them', count(array_unique(array_filter([$c->home_company_id, ...$c->company_ids])))),
        ];
    }
}

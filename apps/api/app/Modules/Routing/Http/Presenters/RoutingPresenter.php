<?php

declare(strict_types=1);

namespace App\Modules\Routing\Http\Presenters;

use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Contracts\InboxRouting;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Routing\Models\RoutedRequest;
use App\Modules\Routing\Models\RoutingRule;
use App\Modules\Routing\Models\RoutingSettings;
use App\Modules\Work\Contracts\Jobs;
use Illuminate\Support\Collection;

final readonly class RoutingPresenter
{
    public function __construct(private InboxRouting $inbox, private Jobs $jobs, private Organisations $organisations, private People $people) {}

    /** @return array<string, mixed> */
    public function rule(RoutingRule $rule): array
    {
        return [
            'id' => $rule->id,
            'name' => $rule->name,
            'position' => $rule->position,
            'active' => $rule->active,
            'channels' => $rule->channels,
            'mailbox_ids' => $rule->mailbox_ids,
            'words' => $rule->words,
            'targets' => $rule->targets,
            'pick' => $rule->pick,
            'proposed_by' => $rule->proposed_by !== null ? ($this->people->names([$rule->proposed_by])[$rule->proposed_by] ?? 'Someone') : null,
        ];
    }

    /** @return array{auto_route: bool, known_clients_first: bool, triage_minutes: int} */
    public function settings(RoutingSettings $s): array
    {
        return ['auto_route' => $s->auto_route, 'known_clients_first' => $s->known_clients_first, 'triage_minutes' => $s->triage_minutes];
    }

    /**
     * @param  Collection<int, RoutedRequest>  $requests
     * @return list<array<string, mixed>>
     */
    public function requests(Collection $requests): array
    {
        $names = $this->organisations->companyNames();
        $deciders = $this->people->names(array_values(array_filter($requests->pluck('decided_by')->all())));
        // One query each for every request on the page, not per request.
        $briefs = $this->inbox->briefs(array_values(array_unique($requests->pluck('conversation_id')->all())));
        $found = $this->jobs->findMany(array_values(array_unique($requests->flatMap(fn (RoutedRequest $r): array => $r->job_ids)->all())));

        return array_values($requests->map(function (RoutedRequest $r) use ($names, $deciders, $briefs, $found): array {
            $brief = $briefs[$r->conversation_id] ?? null;
            $jobs = [];
            foreach ($r->job_ids as $id) {
                $job = $found[$id] ?? null;
                if ($job !== null) {
                    $jobs[] = ['id' => $job->id, 'reference' => $job->reference, 'company' => $names[$job->companyId] ?? null, 'status' => $job->statusName];
                }
            }

            return [
                'id' => $r->id,
                'status' => $r->status,
                'reason' => $r->reason,
                'conversation' => $brief === null ? null : [
                    'id' => $brief['id'],
                    'channel' => $brief['channel'],
                    'subject' => $brief['subject'],
                    'snippet' => mb_substr($brief['text'], 0, 280),
                    'contact' => $brief['contact_name'] ?? $brief['contact_email'] ?? $brief['contact_phone'],
                ],
                'suggested' => array_map(fn (string $c): array => ['id' => $c, 'name' => $names[$c] ?? null], $r->suggested),
                'companies' => array_map(fn (string $c): array => ['id' => $c, 'name' => $names[$c] ?? null], $r->company_ids),
                'jobs' => $jobs,
                'due_at' => $r->due_at?->toIso8601String(),
                'late' => $r->status === RoutedRequest::TRIAGE && $r->due_at !== null && $r->due_at->isPast(),
                'escalated' => $r->escalated_at !== null,
                'decided_by' => $r->decided_by !== null ? ($deciders[$r->decided_by] ?? null) : null,
                'created_at' => $r->created_at?->toIso8601String(),
            ];
        })->all());
    }
}

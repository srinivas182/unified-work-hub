<?php

declare(strict_types=1);

namespace App\Modules\Targets\Http\Presenters;

use App\Modules\Identity\Contracts\People;
use App\Modules\Targets\Models\Clock;
use App\Modules\Targets\Models\TargetRule;

final readonly class TargetPresenter
{
    public function __construct(private People $people) {}

    /** @return array<string, mixed> */
    public function rule(TargetRule $rule): array
    {
        $userIds = [];
        foreach ($rule->escalation as $step) {
            foreach ($step['to'] as $who) {
                if (($who['kind'] ?? '') === 'user') {
                    $userIds[] = (string) $who['id'];
                }
            }
        }
        $names = $this->people->names($userIds);

        return [
            'id' => $rule->id,
            'company_id' => $rule->company_id,
            'name' => $rule->name,
            'job_type' => $rule->job_type,
            'priority' => $rule->priority,
            'respond_minutes' => $rule->respond_minutes,
            'resolve_minutes' => $rule->resolve_minutes,
            'pause_statuses' => $rule->pause_statuses,
            'remind_at' => $rule->remind_at,
            'warn_at' => $rule->warn_at,
            'escalation' => array_map(fn (array $step): array => [
                'after_minutes' => $step['after_minutes'],
                'to' => array_map(fn (array $w): array => ($w['kind'] ?? '') === 'user' ? $w + ['name' => $names[$w['id']] ?? null] : $w, $step['to']),
            ], $rule->escalation),
            'active' => $rule->active,
        ];
    }

    /** @return array<string, mixed> */
    public function clock(Clock $clock, int $used): array
    {
        $pct = intdiv($used * 100, max(1, $clock->target_minutes));

        return [
            'id' => $clock->id,
            'kind' => $clock->kind,
            'target_minutes' => $clock->target_minutes,
            'used_minutes' => $used,
            'percent' => $pct,
            'due_at' => $clock->due_at?->toIso8601String(),
            'paused' => $clock->stopped_at === null && $clock->running_since === null,
            'stage' => match (true) {
                $clock->stopped_at !== null => $clock->outcome ?? 'met',
                $used >= $clock->target_minutes => 'over',
                $pct >= $clock->warn_at => 'warning',
                default => 'on_track',
            },
            'escalation_level' => $clock->escalation_level,
            'stopped_at' => $clock->stopped_at?->toIso8601String(),
        ];
    }
}

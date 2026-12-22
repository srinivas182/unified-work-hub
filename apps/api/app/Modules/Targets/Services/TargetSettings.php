<?php

declare(strict_types=1);

namespace App\Modules\Targets\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Targets\Models\TargetRule;
use App\Modules\Targets\Models\WorkingHours;
use App\Support\Http\ProblemException;
use Illuminate\Support\Collection;

/** Working hours and time target rules, per company or for the whole group. */
final readonly class TargetSettings
{
    public function __construct(private TargetAccess $access, private AuditTrail $audit, private WorkingClock $clock) {}

    /** @return array<string, mixed> */
    public function hours(?string $companyId): array
    {
        $own = WorkingHours::query()->where('company_id', $companyId)->first();
        $row = $own ?? ($companyId !== null ? WorkingHours::query()->whereNull('company_id')->first() : null);
        $values = $row !== null
            ? ['timezone' => $row->timezone, 'week' => $row->week, 'public_holidays' => $row->public_holidays, 'closed_days' => $row->closed_days]
            : WorkingHours::defaults();

        return ['company_id' => $companyId, 'inherited' => $own === null, ...$values];
    }

    /**
     * @param  array{week: array<int, list<array{0: string, 1: string}>>, public_holidays: bool, closed_days: list<string>}  $data
     * @return array<string, mixed>
     */
    public function saveHours(?string $companyId, array $data): array
    {
        $this->access->assertManage($companyId);
        foreach ($data['week'] as $intervals) {
            $last = '00:00';
            foreach ($intervals as [$open, $close]) {
                if ($open >= $close || $open < $last) {
                    throw new ProblemException(422, 'bad-hours', 'Check the hours', 'Each opening time must be before its closing time, and times in a day must not overlap.');
                }
                $last = $close;
            }
        }
        WorkingHours::query()->updateOrCreate(['company_id' => $companyId], [
            'timezone' => (string) config('uwh.targets.timezone'),
            'week' => $data['week'],
            'public_holidays' => $data['public_holidays'],
            'closed_days' => array_values(array_unique($data['closed_days'])),
        ]);
        $this->clock->forget();
        $this->audit->record('targets.hours.saved', 'working_hours', $companyId ?? 'group', $companyId, []);

        return $this->hours($companyId);
    }

    /**
     * Back to the group's hours.
     *
     * @return array<string, mixed>
     */
    public function inheritHours(string $companyId): array
    {
        $this->access->assertManage($companyId);
        WorkingHours::query()->where('company_id', $companyId)->delete();
        $this->clock->forget();

        return $this->hours($companyId);
    }

    /** @return Collection<int, TargetRule> */
    public function rules(): Collection
    {
        $companies = $this->access->manageable();

        return TargetRule::query()
            ->where(fn ($q) => $q->whereIn('company_id', $companies)->orWhereNull('company_id'))
            ->orderByRaw('company_id IS NOT NULL')->orderBy('name')->get();
    }

    /** @param array<string, mixed> $data */
    public function saveRule(?TargetRule $rule, array $data): TargetRule
    {
        $companyId = $rule !== null ? $rule->company_id : ($data['company_id'] ?? null);
        $this->access->assertManage($companyId);
        if ((int) $data['warn_at'] <= (int) $data['remind_at']) {
            throw new ProblemException(422, 'bad-marks', 'Check the reminders', 'The warning must come after the reminder.');
        }
        $rule ??= new TargetRule(['company_id' => $companyId]);
        $rule->fill([
            'name' => $data['name'],
            'job_type' => $data['job_type'] ?? null,
            'priority' => $data['priority'] ?? null,
            'respond_minutes' => $data['respond_minutes'] ?? null,
            'resolve_minutes' => $data['resolve_minutes'],
            'pause_statuses' => array_values($data['pause_statuses'] ?? []),
            'remind_at' => $data['remind_at'],
            'warn_at' => $data['warn_at'],
            'escalation' => $this->chain($data['escalation'] ?? TargetRule::defaultEscalation()),
            'active' => $data['active'] ?? true,
        ])->save();
        $this->audit->record('targets.rule.saved', 'target_rule', $rule->id, $rule->company_id, ['after' => ['name' => $rule->name, 'resolve_minutes' => $rule->resolve_minutes]]);

        return $rule;
    }

    public function deleteRule(TargetRule $rule): void
    {
        $this->access->assertManage($rule->company_id);
        $rule->delete();
        $this->audit->record('targets.rule.deleted', 'target_rule', $rule->id, $rule->company_id, ['before' => ['name' => $rule->name]]);
    }

    public function rule(string $id): TargetRule
    {
        $rule = TargetRule::query()->find($id);
        if ($rule === null || ! $this->access->canManage($rule->company_id)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That time target doesn’t exist.');
        }

        return $rule;
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     * @return list<array{after_minutes: int, to: list<array<string, string>>}>
     */
    private function chain(array $steps): array
    {
        $out = [];
        $last = -1;
        foreach ($steps as $step) {
            $after = (int) $step['after_minutes'];
            if ($after <= $last) {
                throw new ProblemException(422, 'bad-chain', 'Check the escalation', 'Each step must come later than the one before.');
            }
            $last = $after;
            $out[] = ['after_minutes' => $after, 'to' => array_values(array_map(fn (array $w): array => array_filter([
                'kind' => (string) $w['kind'], 'role' => isset($w['role']) ? (string) $w['role'] : null, 'id' => isset($w['id']) ? (string) $w['id'] : null,
            ], fn (?string $v): bool => $v !== null), $step['to']))];
        }

        return $out;
    }
}

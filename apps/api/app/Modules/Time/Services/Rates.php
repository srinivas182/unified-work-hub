<?php

declare(strict_types=1);

namespace App\Modules\Time\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Time\Models\Rate;
use App\Modules\Time\Permissions;
use App\Support\Http\ProblemException;

/** Hourly cost and bill rates per person, with a company default (Sprint 24C). Only `time.rates.manage` sees them. */
final readonly class Rates
{
    public function __construct(private TimeAccess $access, private People $people, private AuditTrail $audit) {}

    /** @return array<string, mixed> */
    public function list(string $companyId): array
    {
        $this->assert($companyId);
        $rates = Rate::query()->where('company_id', $companyId)->get()->keyBy(fn (Rate $r): string => $r->user_id ?? 'default');
        $default = $rates->get('default');

        return [
            'company_id' => $companyId,
            'default' => ['cost_rate_minor' => $default?->cost_rate_minor, 'bill_rate_minor' => $default?->bill_rate_minor],
            'people' => array_map(function (array $p) use ($rates): array {
                $r = $rates->get($p['id']);

                return ['user' => $p, 'cost_rate_minor' => $r?->cost_rate_minor, 'bill_rate_minor' => $r?->bill_rate_minor];
            }, $this->people->assignable($companyId)),
        ];
    }

    /** @return array<string, mixed> */
    public function save(string $companyId, ?string $userId, ?int $cost, ?int $bill): array
    {
        $this->assert($companyId);
        if ($userId !== null && ! in_array($userId, array_map(fn (array $p): string => $p['id'], $this->people->assignable($companyId)), true)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Pick someone who works in this company.', ['errors' => ['user_id' => ['Pick someone who works in this company.']]]);
        }
        $rate = Rate::query()->where('company_id', $companyId)->where(fn ($q) => $userId === null ? $q->whereNull('user_id') : $q->where('user_id', $userId))->first()
            ?? new Rate(['company_id' => $companyId, 'user_id' => $userId]);
        $rate->fill(['cost_rate_minor' => $cost, 'bill_rate_minor' => $bill, 'updated_by' => $this->access->userId()])->save();
        // Rates are close to pay: the audit says that they changed, not to what.
        $this->audit->record('time.rates.updated', 'time_rate', $rate->id, $companyId, ['after' => ['for' => $userId === null ? 'default' : 'person']]);

        return $this->list($companyId);
    }

    /**
     * The rates that apply to a person now (their own, else the company's default).
     *
     * @return array{cost: int|null, bill: int|null}
     */
    public function for(string $companyId, string $userId): array
    {
        $rows = Rate::query()->where('company_id', $companyId)->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $userId))->get();
        $own = $rows->first(fn (Rate $r): bool => $r->user_id === $userId);
        $default = $rows->first(fn (Rate $r): bool => $r->user_id === null);

        return ['cost' => $own->cost_rate_minor ?? $default?->cost_rate_minor, 'bill' => $own->bill_rate_minor ?? $default?->bill_rate_minor];
    }

    private function assert(string $companyId): void
    {
        if (! $this->access->can(Permissions::RATES, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see or change rates in this company.');
        }
    }
}

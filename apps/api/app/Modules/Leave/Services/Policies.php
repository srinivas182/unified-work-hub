<?php

declare(strict_types=1);

namespace App\Modules\Leave\Services;

use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveType;
use Illuminate\Support\Facades\DB;

/**
 * Each company starts with leave set up as the Basic Conditions of Employment
 * Act requires (Sprint 26A, ADR-0063); owners change or add types after.
 */
final class Policies
{
    public const DEFAULT_WORK_DAYS = [1, 2, 3, 4, 5];

    /** The BCEA minimums as leave types. */
    public const PRESETS = [
        // 21 consecutive days a 12-month cycle = 3 weeks of the person's working days (15 on a 5-day week, 18 on a 6-day week), earned monthly.
        ['kind' => 'annual', 'name' => 'Annual leave', 'color' => '#0f766e', 'paid' => true, 'weeks_per_cycle' => 3, 'cycle_months' => 12, 'accrual' => 'monthly',
            'carry_over' => true, 'carry_months' => 6],
        // 6 weeks of working days in a 36-month cycle (30 on a 5-day week); 1 day per 26 worked in the first 6 months; a note after 2 days off.
        ['kind' => 'sick', 'name' => 'Sick leave', 'color' => '#b45309', 'paid' => true, 'weeks_per_cycle' => 6, 'cycle_months' => 36, 'accrual' => 'upfront',
            'note_after_days' => 2],
        // 3 days a 12-month cycle, after 4 months, for people working at least 4 days a week.
        ['kind' => 'family', 'name' => 'Family responsibility leave', 'color' => '#7c3aed', 'paid' => true, 'days_per_cycle' => 3, 'cycle_months' => 12,
            'accrual' => 'upfront', 'min_service_months' => 4],
        // 4 months and 10 days around a birth or adoption, shared between the parents (Constitutional Court, October 2025). Paid by UIF unless the company pays.
        ['kind' => 'parental', 'name' => 'Parental leave', 'color' => '#db2777', 'paid' => false, 'counts' => 'calendar'],
        ['kind' => 'unpaid', 'name' => 'Unpaid leave', 'color' => '#64748b', 'paid' => false],
    ];

    /** Makes sure a company has its settings and the BCEA leave types. */
    public function ensure(string $companyId): LeaveSetting
    {
        $setting = LeaveSetting::query()->where('company_id', $companyId)->first();
        if ($setting instanceof LeaveSetting) {
            return $setting;
        }

        return DB::transaction(function () use ($companyId): LeaveSetting {
            $setting = LeaveSetting::query()->create(['company_id' => $companyId, 'work_days' => self::DEFAULT_WORK_DAYS]);
            foreach (self::PRESETS as $i => $p) {
                LeaveType::query()->create($p + ['company_id' => $companyId, 'position' => $i, 'active' => true]);
            }

            return $setting;
        });
    }
}

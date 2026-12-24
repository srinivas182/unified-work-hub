<?php

declare(strict_types=1);

namespace App\Modules\Time\Services;

use App\Modules\Time\Contracts\ApprovedTime;
use App\Modules\Time\Models\TimeEntry;
use App\Modules\Time\Models\TimeSheet;
use Carbon\CarbonImmutable;

/**
 * Weeks belong to the pay period they start in, so a week is never paid twice
 * and is paid whole once its timesheet is approved (Sprint 38C).
 */
final readonly class ApprovedTimeLookup implements ApprovedTime
{
    public function forPay(string $userId, string $companyId, string $from, string $to): array
    {
        $first = CarbonImmutable::parse($from)->startOfWeek();
        if ($first->toDateString() < $from) {
            $first = $first->addWeek();
        }
        $weeks = [];
        $waiting = [];
        for ($w = $first; $w->toDateString() <= $to; $w = $w->addWeek()) {
            $key = $w->toDateString();
            $sheet = TimeSheet::query()->where('company_id', $companyId)->where('user_id', $userId)->whereDate('week_start', $key)->first();
            $minutes = (int) TimeEntry::query()->where('company_id', $companyId)->where('user_id', $userId)
                ->whereBetween('worked_on', [$key, $w->addDays(6)->toDateString()])->sum('minutes');
            if ($sheet !== null && $sheet->status === TimeSheet::APPROVED) {
                $weeks[$key] = $minutes;
            } elseif ($minutes > 0) {
                $waiting[] = $key;
            }
        }

        return ['weeks' => $weeks, 'waiting' => $waiting];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Leave\Services;

use App\Modules\Leave\Contracts\AwayDays;
use App\Modules\Leave\Models\LeaveRequest;

/** Approved leave covering a day (Sprint 42A). The reason and the type stay private. */
final class AwayDaysLookup implements AwayDays
{
    public function awayOn(array $userIds, string $date): array
    {
        if ($userIds === []) {
            return [];
        }

        return array_values(array_unique(array_map('strval', LeaveRequest::query()->whereIn('user_id', $userIds)->where('status', 'approved')
            ->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->pluck('user_id')->all())));
    }
}

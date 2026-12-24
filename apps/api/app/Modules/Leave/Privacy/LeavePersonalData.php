<?php

declare(strict_types=1);

namespace App\Modules\Leave\Privacy;

use App\Modules\Leave\Models\LeaveRequest;
use App\Support\Privacy\PersonalDataSource;

/** A person's leave requests (Sprint 31D). */
final class LeavePersonalData implements PersonalDataSource
{
    public function label(): string
    {
        return 'Your leave';
    }

    public function export(string $userId): array
    {
        return LeaveRequest::query()->where('user_id', $userId)->oldest('starts_on')->get()
            ->map(static fn (LeaveRequest $r): array => [
                'from' => $r->starts_on->toDateString(), 'to' => $r->ends_on->toDateString(), 'days' => $r->days, 'status' => $r->status, 'reason' => $r->reason,
            ])->values()->all();
    }

    public function erase(string $userId): array
    {
        if (! LeaveRequest::query()->where('user_id', $userId)->exists()) {
            return [];
        }
        // The reason is the person's own words, not the employment record.
        LeaveRequest::query()->where('user_id', $userId)->update(['reason' => null]);

        return ['Your leave dates stay with your staff record for three years (Basic Conditions of Employment Act, section 31). The reasons you wrote were removed.'];
    }
}

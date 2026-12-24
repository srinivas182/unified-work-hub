<?php

declare(strict_types=1);

namespace App\Modules\Staff\Privacy;

use App\Modules\Staff\Models\StaffRecord;
use App\Support\Privacy\PersonalDataSource;

/** A person's staff record (Sprint 31D). */
final class StaffPersonalData implements PersonalDataSource
{
    public function label(): string
    {
        return 'Your staff record';
    }

    public function export(string $userId): array
    {
        return StaffRecord::query()->where('user_id', $userId)->get()
            ->map(static fn (StaffRecord $r): array => [
                'full_name' => $r->full_name, 'job_title' => $r->job_title, 'department' => $r->department, 'employment_type' => $r->employment_type,
                'start_date' => $r->start_date->toDateString(), 'end_date' => $r->end_date?->toDateString(), 'work_email' => $r->work_email, 'work_phone' => $r->work_phone,
            ])->values()->all();
    }

    public function erase(string $userId): array
    {
        if (! StaffRecord::query()->where('user_id', $userId)->exists()) {
            return [];
        }
        // BCEA s31: employers keep employment records for three years after the last entry.
        StaffRecord::query()->where('user_id', $userId)->update(['first_day_note' => null]);

        return ['Your staff record stays for three years after you leave, because the Basic Conditions of Employment Act (section 31) says employers must keep it.'];
    }
}

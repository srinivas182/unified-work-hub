<?php

declare(strict_types=1);

namespace App\Modules\Assets\Privacy;

use App\Modules\Assets\Models\Trip;
use App\Support\Privacy\PersonalDataSource;

/** The trips a person drove, for the logbook (Sprint 41B). */
final class TripsPersonalData implements PersonalDataSource
{
    public function label(): string
    {
        return 'Your trips in company vehicles';
    }

    public function export(string $userId): array
    {
        return Trip::query()->where('driver_id', $userId)->oldest('trip_on')->get()
            ->map(static fn (Trip $t): array => ['date' => $t->trip_on->toDateString(), 'from' => $t->from_place, 'to' => $t->to_place, 'purpose' => $t->purpose,
                'reason' => $t->reason, 'km' => $t->odometer_end - $t->odometer_start])->values()->all();
    }

    public function erase(string $userId): array
    {
        if (! Trip::query()->where('driver_id', $userId)->exists()) {
            return [];
        }
        // Private trips aren't the company's business once the person asks: the places go, the kilometres stay for the odometer.
        Trip::query()->where('driver_id', $userId)->where('purpose', 'private')->update(['from_place' => 'Private', 'to_place' => 'Private', 'reason' => null]);

        return ['Business trips stay in the vehicle logbook for five years: SARS can ask for the logbook behind a travel allowance or a company car (Tax Administration Act, section 29). Places on your private trips were removed.'];
    }
}

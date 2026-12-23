<?php

declare(strict_types=1);

namespace App\Modules\Time\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Time\Contracts\JobHours;
use App\Modules\Time\Models\TimeEntry;

final readonly class JobHoursLookup implements JobHours
{
    public function __construct(private People $people) {}

    public function onDay(string $jobId, string $date): array
    {
        $byUser = [];
        foreach (TimeEntry::query()->where('job_id', $jobId)->where('worked_on', $date)->get(['user_id', 'minutes']) as $e) {
            $byUser[(string) $e->user_id] = ($byUser[(string) $e->user_id] ?? 0) + (int) $e->minutes;
        }
        $names = $this->people->names(array_keys($byUser));
        $out = [];
        foreach ($byUser as $user => $minutes) {
            $out[] = ['user_id' => $user, 'name' => $names[$user] ?? 'Someone', 'minutes' => $minutes];
        }

        return $out;
    }

    public function minutesBetween(array $jobIds, string $from, string $to): int
    {
        return $jobIds === [] ? 0 : (int) TimeEntry::query()->whereIn('job_id', $jobIds)->whereBetween('worked_on', [$from, $to])->sum('minutes');
    }
}

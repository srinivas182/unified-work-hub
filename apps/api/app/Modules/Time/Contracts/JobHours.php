<?php

declare(strict_types=1);

namespace App\Modules\Time\Contracts;

/** Who worked on a job, for other modules (Sprint 27B: the crew on a site log). */
interface JobHours
{
    /**
     * People with time on the job on a day, with their minutes.
     *
     * @return list<array{user_id: string, name: string, minutes: int}>
     */
    public function onDay(string $jobId, string $date): array;

    /**
     * Minutes logged on these jobs between two dates, inclusive (Sprint 28C: a support contract's hours this month).
     *
     * @param  list<string>  $jobIds
     */
    public function minutesBetween(array $jobIds, string $from, string $to): int;
}

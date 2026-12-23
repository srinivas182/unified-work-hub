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
}

<?php

declare(strict_types=1);

namespace App\Modules\Targets\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Contracts\JobBrief;
use Carbon\CarbonImmutable;

/**
 * The automatic summary that travels with every escalation, so the person
 * receiving it can act without opening five screens. Built from facts only
 * (no AI), in plain language.
 */
final readonly class Summary
{
    public function __construct(private People $people) {}

    public static function duration(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return match (true) {
            $h === 0 => "{$m} min",
            $m === 0 => "{$h} h",
            default => "{$h} h {$m} min",
        };
    }

    /** @return list<string> lines */
    public function lines(JobBrief $job, string $kind, int $target, int $used, int $alreadyTold): array
    {
        $what = $kind === 'respond' ? 'time to pick it up' : 'time target';
        $over = $used - $target;
        $owner = $job->ownerId !== null ? ($this->people->names([$job->ownerId])[$job->ownerId] ?? 'someone') : 'nobody yet';
        $lines = [
            $over > 0
                ? "{$job->reference} “{$job->title}” is ".self::duration($over).' over its '.self::duration($target)." {$what} (working time)."
                : "{$job->reference} “{$job->title}” has used its ".self::duration($target)." {$what} (working time).",
            'Priority: '.ucfirst($job->priority).'. Status: '.$job->statusName.'. Owner: '.$owner.'.',
        ];
        if ($job->client !== null) {
            $lines[] = 'Came in as: '.$job->client.'.';
        }
        if ($job->lastActivityAt !== null) {
            $ago = CarbonImmutable::parse($job->lastActivityAt)->diffForHumans(['parts' => 1]);
            $lines[] = 'Last update '.$ago.($job->lastComment !== null ? ': “'.$job->lastComment.'”' : '.');
        }
        if ($alreadyTold > 0) {
            $lines[] = $alreadyTold === 1 ? '1 person was already told.' : "{$alreadyTold} people were already told.";
        }

        return $lines;
    }
}

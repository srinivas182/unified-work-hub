<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Services;

use App\Modules\Approvals\Models\Cover;
use App\Modules\Identity\Contracts\People;
use App\Support\Dates\SaDate;

/**
 * Who decides for someone who's away (Batch C, ADR-0171). A cover counts on
 * the days between its dates (South African dates), for a company where the
 * cover person works. Covers can chain (Thabo covers Lerato, who is also
 * away), up to three people; a loop, or landing on the person who asked,
 * leaves it with the original approver, so nobody approves their own request.
 */
final readonly class Covers
{
    private const MAX_CHAIN = 3;

    public function __construct(private People $people) {}

    /** The cover for someone away today, or null when they're in (or nobody suitable covers them). */
    public function coverOf(string $userId, string $companyId, ?string $requester): ?string
    {
        $seen = [$userId];
        $current = $userId;
        $found = null;
        for ($i = 0; $i < self::MAX_CHAIN; $i++) {
            $cover = $this->activeToday($current);
            if ($cover === null || in_array($cover->cover_user_id, $seen, true)) {
                break;
            }
            $next = $cover->cover_user_id;
            $seen[] = $next;
            if ($next !== $requester && $this->people->isAssignable($next, $companyId)) {
                $found = $next;
            }
            $current = $next;
        }

        return $found;
    }

    public function activeToday(string $userId): ?Cover
    {
        $today = SaDate::todayString();

        return Cover::query()->where('user_id', $userId)->whereNull('cancelled_at')
            ->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today)->orderByDesc('created_at')->first();
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Contracts;

use App\Modules\ControlPlane\Data\CustomerSummary;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Customers as the control plane sees them, and the commands HQ can send to
 * the cell that hosts them (ADR-0021). Published for the HQ module.
 */
interface Customers
{
    /** @return LengthAwarePaginator<int, CustomerSummary> */
    public function search(?string $query, ?string $status, int $perPage = 50): LengthAwarePaginator;

    public function find(string $groupId): ?CustomerSummary;

    /**
     * Pause ("suspended") or restore ("active") a workspace in its cell.
     *
     * @throws ProblemException when the cell can't be reached
     */
    public function setStatus(string $groupId, string $status, ?string $reason): void;

    /**
     * Sets feature switches in the customer's cell: true, false, or null for the default.
     *
     * @param  array<string, bool|null>  $features
     * @return array<string, bool> the cell's resulting values
     */
    public function pushFeatures(string $groupId, array $features): array;

    /** Sends HQ's answer to an idea or issue back to the customer's cell. */
    public function pushFeedback(string $groupId, string $itemId, string $status, ?string $reply): void;
}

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

    /** Sprint 52: how many workspaces signed up since a moment, for launch monitoring. */
    public function newSince(\DateTimeInterface $since): int;

    /**
     * Counts for the HQ overview: customers by status, new customers per week,
     * people across all customers, and each cell's health. Never business data.
     *
     * @return array{by_status: array<string, int>, new_per_week: list<array{week: string, count: int}>, paid_seats: int, guests: int, cells: list<array{key: string, region: string, status: string, customers: int, not_reporting: int}>}
     */
    public function overview(int $weeks = 12): array;

    /**
     * Paid seats in use for these customers.
     *
     * @param  list<string>  $groupIds
     * @return array<string, int>
     */
    public function paidSeats(array $groupIds): array;

    /**
     * Pause ("suspended") or restore ("active") a workspace in its cell.
     *
     * @throws ProblemException when the cell can't be reached
     */
    public function setStatus(string $groupId, string $status, ?string $reason, ?string $message = null): void;

    /**
     * Sets feature switches in the customer's cell: true, false, or null for the default.
     *
     * @param  array<string, bool|null>  $features
     * @return array<string, bool> the cell's resulting values
     */
    public function pushFeatures(string $groupId, array $features): array;

    /**
     * Sends the customer's package to their cell (Sprint 29A): its modules and limits, its
     * status, and the packages on sale (so the cell can say "this is in Growth").
     *
     * @param  array{package: array{key: string, name: string}, modules: list<string>, limits: array{companies: int|null, people: int|null, ai_credits?: int}, status: string, trial_ends_on: string|null, trial_days: int, offers: list<array{key: string, name: string, modules: list<string>}>}  $entitlements
     */
    public function pushEntitlements(string $groupId, array $entitlements): void;

    /**
     * Adds paid WhatsApp credit in the customer's cell (Sprint 29D).
     *
     * @param  array<string, int>  $split  wallet (company id or "group") => cents
     */
    public function pushCredit(string $groupId, string $reference, array $split): void;

    /** Adds bought AI credits in the customer's cell (R2, ADR-0168); the same reference twice adds once. */
    public function pushAiCredits(string $groupId, string $reference, int $credits): void;

    /** Sends HQ's answer to an idea or issue back to the customer's cell. */
    /** @param  int|null  $rewardMinor  a reward the workspace earned for it, in cents before VAT (Sprint 30D) */
    /**
     * Tell a workspace's owners about a security compromise (Sprint 31D, POPIA s21(2)).
     *
     * @param  array{what_happened: string, data_kinds: string, found_on: string, what_to_do: string|null}  $notice
     */
    public function pushSecurityNotice(string $groupId, string $noticeId, array $notice): void;

    public function pushFeedback(string $groupId, string $itemId, string $status, ?string $reply, ?int $rewardMinor = null): void;

    /**
     * Deletes a cancelled workspace everywhere (Sprint 53I, ADR-0149): its cell
     * erases every row and file, then its addresses, finder entries and routes
     * go here. The directory row stays, marked deleted, because invoices (kept
     * for tax) point at it.
     *
     * @return array{files: int}
     */
    public function erase(string $groupId): array;
}

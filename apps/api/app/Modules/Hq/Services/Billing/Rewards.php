<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Billing;

use App\Modules\Hq\Models\HqFeedback;
use App\Modules\Hq\Models\HqInvoice;
use App\Modules\Hq\Models\HqReward;
use App\Modules\Hq\Services\HqAudit;
use App\Modules\Hq\Services\PlatformSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Rewards v1 (Sprint 30D, ADR-0080): credit for an accepted idea or a
 * confirmed bug, kept in a ledger and taken off the next renewal invoice on
 * its own. Amounts are in cents before VAT.
 */
final readonly class Rewards
{
    public function __construct(private PlatformSettings $platform, private HqAudit $audit) {}

    /**
     * Gives the reward this item has earned, once: ideas when planned or
     * later, issues when someone is working on them or they're fixed. Items
     * merged into another earn nothing; the kept one does.
     *
     * @return int|null the amount given now, or null
     */
    public function earn(HqFeedback $item): ?int
    {
        $kind = $item->kind === 'idea' ? 'idea' : 'bug';
        $earns = $kind === 'idea' ? in_array($item->status, ['planned', 'working', 'done'], true) : in_array($item->status, ['working', 'done'], true);
        if (! $earns || $item->merged_into !== null) {
            return null;
        }
        $amount = $this->amount($kind);
        if ($amount < 1 || HqReward::query()->where('feedback_id', $item->id)->whereIn('kind', ['idea', 'bug'])->exists()) {
            return null;
        }
        $monthStart = Carbon::now('Africa/Johannesburg')->startOfMonth()->utc();
        $cap = (int) $this->setting('rewards.monthly_cap', '5');
        if (HqReward::query()->where('group_id', $item->group_id)->whereIn('kind', ['idea', 'bug'])->where('created_at', '>=', $monthStart)->count() >= $cap) {
            return null;
        }
        try {
            DB::transaction(fn () => HqReward::create(['group_id' => $item->group_id, 'kind' => $kind, 'amount_minor' => $amount, 'feedback_id' => $item->id,
                'note' => mb_substr(($kind === 'idea' ? 'Idea: ' : 'Bug: ').$item->title, 0, 200)])); // savepoint: a clash leaves the caller's transaction usable
        } catch (UniqueConstraintViolationException) {
            return null; // given by a request at the same moment
        }
        $this->audit->record('hq.rewards.earned', 'customer', $item->group_id, ['after' => ['kind' => $kind, 'amount' => $amount, 'feedback' => $item->id]]);

        return $amount;
    }

    /** A thank-you credit from HQ staff (a long bug report, a referral). */
    public function goodwill(string $groupId, int $amount, string $note, string $staffId): HqReward
    {
        $reward = HqReward::create(['group_id' => $groupId, 'kind' => 'goodwill', 'amount_minor' => $amount, 'note' => mb_substr($note, 0, 200), 'created_by' => $staffId]);
        $this->audit->record('hq.rewards.goodwill', 'customer', $groupId, ['after' => ['amount' => $amount, 'note' => $reward->note]]);

        return $reward;
    }

    public function balance(string $groupId): int
    {
        return max(0, (int) HqReward::query()->where('group_id', $groupId)->sum('amount_minor'));
    }

    /**
     * How much comes off an invoice of this subtotal, and the line for it.
     *
     * @return array{discount: int, line: array{description: string, quantity: int, unit_minor: int, amount_minor: int}|null}
     */
    public function offFor(string $groupId, int $subtotal): array
    {
        $discount = min($this->balance($groupId), max(0, $subtotal));

        return ['discount' => $discount, 'line' => $discount > 0
            ? ['description' => 'Rewards: thank you for your ideas and bug reports', 'quantity' => 1, 'unit_minor' => -$discount, 'amount_minor' => -$discount]
            : null];
    }

    /** Records what came off this invoice. */
    public function applied(HqInvoice $invoice, int $discount): void
    {
        if ($discount > 0) {
            HqReward::create(['group_id' => $invoice->group_id, 'kind' => 'applied', 'amount_minor' => -$discount, 'invoice_id' => $invoice->id, 'note' => 'Taken off '.$invoice->number]);
        }
    }

    /** An invoice was cancelled unpaid: what came off it goes back. */
    public function returnFrom(HqInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $used = -(int) HqReward::query()->where('invoice_id', $invoice->id)->sum('amount_minor');
            if ($used > 0) {
                HqReward::create(['group_id' => $invoice->group_id, 'kind' => 'returned', 'amount_minor' => $used, 'invoice_id' => $invoice->id, 'note' => 'Back from '.$invoice->number]);
            }
        });
    }

    /**
     * The balance and recent lines, for the customer's package page.
     *
     * @return array{balance: int, idea: int, bug: int, lines: list<array{kind: string, amount: int, note: string|null, date: string}>}
     */
    public function statement(string $groupId): array
    {
        return [
            'balance' => $this->balance($groupId),
            'idea' => $this->amount('idea'),
            'bug' => $this->amount('bug'),
            'lines' => array_values(HqReward::query()->where('group_id', $groupId)->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get()
                ->map(fn (HqReward $r): array => ['kind' => $r->kind, 'amount' => $r->amount_minor, 'note' => $r->note,
                    'date' => $r->created_at->setTimezone('Africa/Johannesburg')->toDateString()])->all()),
        ];
    }

    private function amount(string $kind): int
    {
        $rand = $this->setting($kind === 'idea' ? 'rewards.idea' : 'rewards.bug', $kind === 'idea' ? '100' : '50');

        return (int) round(((float) $rand) * 100);
    }

    private function setting(string $key, string $default): string
    {
        $value = $this->platform->value($key);

        return $value !== '' ? $value : $default;
    }
}

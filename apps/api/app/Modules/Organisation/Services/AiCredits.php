<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Organisation\Models\AiCredit;
use App\Modules\Organisation\Models\AiCreditTopUp;
use App\Modules\Organisation\Models\Entitlement;
use App\Support\Ai\AiAllowance;
use App\Support\Http\ProblemException;
use App\Support\Money\Vat;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A workspace's AI credits (R2, ADR-0168). One credit is one request to the
 * AI. The package includes some each month (credits a person × people, sent
 * by HQ); when they're used up, bought credits are used; with none left the
 * assistant says so plainly and says how to get more. Everything else keeps
 * working. Own hosting (no package sent) has no allowance here; the daily cap
 * still applies.
 */
final readonly class AiCredits implements AiAllowance
{
    public const TZ = 'Africa/Johannesburg';

    public function __construct(private TenantContextManager $tenancy) {}

    public function spend(string $groupId): void
    {
        $this->inWorkspace($groupId, function (): void {
            $included = $this->included();
            if ($included === null) {
                return;
            }
            DB::transaction(function () use ($included): void {
                $row = $this->row(lock: true);
                if ($row->used < $included) {
                    $row->forceFill(['used' => $row->used + 1])->save();

                    return;
                }
                if ($row->bought > 0) {
                    $row->forceFill(['bought' => $row->bought - 1])->save();

                    return;
                }
                $next = Carbon::now(self::TZ)->startOfMonth()->addMonth()->format('j F');
                throw new ProblemException(402, 'ai-credits-used', 'Out of AI credits',
                    "This month’s AI credits are used up, so the assistant is resting. An owner can buy more in Settings → Your package → AI credits, or they start again on {$next}. Everything else works as normal.");
            });
        });
    }

    /**
     * What the workspace has this month, for Settings → Your package and My Buddy.
     *
     * @return array{included: int|null, used: int, bought: int, left: int|null, resets_on: string, packs: list<array{credits: int, price_minor: int, total_minor: int}>}
     */
    public function status(): array
    {
        $included = $this->included();
        $row = $this->row(lock: false);
        $left = $included === null ? null : max(0, $included - $row->used) + $row->bought;
        $packs = [];
        foreach ((array) config('uwh.ai.packs', []) as $credits => $price) {
            $packs[] = ['credits' => (int) $credits, 'price_minor' => (int) $price, 'total_minor' => (int) $price + intdiv((int) $price * Vat::standardRate() + 5000, 10000)];
        }

        return ['included' => $included, 'used' => $row->used, 'bought' => $row->bought, 'left' => $left,
            'resets_on' => Carbon::now(self::TZ)->startOfMonth()->addMonth()->toDateString(), 'packs' => $packs];
    }

    /** Adds a pack bought from HQ; the same invoice twice adds once. */
    public function receive(string $reference, int $credits): void
    {
        DB::transaction(function () use ($reference, $credits): void {
            if (AiCreditTopUp::query()->whereKey($reference)->exists()) {
                return;
            }
            AiCreditTopUp::query()->create(['reference' => $reference, 'credits' => $credits]);
            $row = $this->row(lock: true);
            $row->forceFill(['bought' => $row->bought + $credits])->save();
        });
    }

    /** This month's credits from the package, or null when no package was sent (own hosting). */
    private function included(): ?int
    {
        $entitlement = Entitlement::query()->first();
        if ($entitlement === null) {
            return null;
        }
        $limit = $entitlement->limits['ai_credits'] ?? null;

        return is_numeric($limit) ? max(0, (int) $limit) : (int) config('uwh.ai.credits_without_package', 100);
    }

    /** The workspace's row, started again at the start of each month (bought credits carry over). */
    private function row(bool $lock): AiCredit
    {
        $month = Carbon::now(self::TZ)->format('Y-m');
        $query = AiCredit::query();
        $row = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($row === null) {
            if (! $lock) {
                return new AiCredit(['month' => $month, 'used' => 0, 'bought' => 0]);
            }
            AiCredit::query()->insertOrIgnore(['group_id' => (string) $this->tenancy->current()?->groupId, 'month' => $month, 'used' => 0, 'bought' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row = AiCredit::query()->lockForUpdate()->firstOrFail();
        }
        if ($row->month !== $month) {
            if (! $lock) {
                return new AiCredit(['month' => $month, 'used' => 0, 'bought' => $row->bought]);
            }
            $row->forceFill(['month' => $month, 'used' => 0])->save();
        }

        return $row;
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    private function inWorkspace(string $groupId, \Closure $work): mixed
    {
        $current = $this->tenancy->current();

        return $current !== null && $current->groupId === $groupId ? $work() : $this->tenancy->run(new TenantContext($groupId), $work);
    }
}

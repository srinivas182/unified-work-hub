<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Organisation\Models\AiCredit;
use App\Modules\Organisation\Models\AiCreditTopUp;
use App\Modules\Organisation\Models\AiUsage;
use App\Modules\Organisation\Models\Entitlement;
use App\Modules\Staff\Contracts\StaffDirectory;
use App\Support\Ai\AiAllowance;
use App\Support\Http\ProblemException;
use App\Support\Money\Vat;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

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

    /** What each use was for, in plain words, by the route that used the AI (R2: transparent use). */
    public const PURPOSES = [
        'my_buddy' => 'Questions to My Buddy',
        'my_buddy_voice' => 'Talking to My Buddy (voice)',
        'workflows' => 'Building workflows',
        'reading_invoices' => 'Reading supplier invoices and photos',
        'quotes' => 'Writing quote lines',
        'help_articles' => 'Writing help articles',
        'inbox' => 'Sorting customer messages',
        'summaries' => 'Summaries',
        'set_up' => 'Setting up the hub',
        'other' => 'Other',
    ];

    public function __construct(private TenantContextManager $tenancy, private StaffDirectory $staff) {}

    /** What the AI is being used for right now, from the route. */
    public static function purpose(?string $route): string
    {
        $r = (string) preg_replace('/^api\.v1\./', '', (string) $route);

        return match (true) {
            $r === 'buddy.voice' => 'my_buddy_voice',
            str_starts_with($r, 'buddy.') => 'my_buddy',
            str_starts_with($r, 'workflows.') => 'workflows',
            str_starts_with($r, 'purchasing.') => 'reading_invoices',
            $r === 'billing.quotes.write-lines' => 'quotes',
            str_starts_with($r, 'desk.') => 'help_articles',
            str_starts_with($r, 'inbox.') => 'inbox',
            $r === 'home.summary' => 'summaries',
            str_starts_with($r, 'setup.') => 'set_up',
            default => 'other',
        };
    }

    public function spend(string $groupId): void
    {
        $this->inWorkspace($groupId, function (): void {
            $included = $this->included();
            if ($included === null) {
                $this->record();

                return;
            }
            DB::transaction(function () use ($included): void {
                $row = $this->row(lock: true);
                if ($row->used < $included) {
                    $row->forceFill(['used' => $row->used + 1])->save();
                    $this->record();

                    return;
                }
                if ($row->bought > 0) {
                    $row->forceFill(['bought' => $row->bought - 1])->save();
                    $this->record();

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

    /** Notes who used a credit, in which company and department, and what for (no words from the request). */
    private function record(): void
    {
        $context = $this->tenancy->current();
        $userId = Auth::id();
        $company = $context?->activeCompanyId() ?? (is_string(request()->input('company_id')) && Str::isUuid(request()->input('company_id')) ? request()->input('company_id') : null);
        if ($company !== null && $context !== null && ! in_array($company, $context->companyIds, true)) {
            $company = null;
        }
        $department = is_string($userId) ? $this->staff->forUser($userId, $company)?->department : null;
        AiUsage::query()->create(['company_id' => $company, 'user_id' => is_string($userId) ? $userId : null, 'department' => $department,
            'purpose' => self::purpose(Route::currentRouteName())]);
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

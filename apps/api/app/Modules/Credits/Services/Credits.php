<?php

declare(strict_types=1);

namespace App\Modules\Credits\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Credits\Contracts\WhatsAppCredits;
use App\Modules\Credits\Jobs\AutoTopUp;
use App\Modules\Credits\Models\Entry;
use App\Modules\Credits\Models\Wallet;
use App\Modules\Credits\Notifications\CreditLow;
use App\Modules\Credits\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\CreditTopUps;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Features\FeatureFlags;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * WhatsApp credit (Sprint 29D, ADR-0077): a wallet in rand for each company
 * (and the group's own inbox), the cost shown before sending, charges as Meta
 * bills them, alerts, automatic top-up, moving credit and a monthly statement.
 */
final readonly class Credits implements WhatsAppCredits
{
    public const TZ = 'Africa/Johannesburg';

    public function __construct(
        private Organisations $organisations,
        private Access $access,
        private People $people,
        private AuditTrail $audit,
        private CreditTopUps $topUps,
    ) {}

    public function enabled(): bool
    {
        $group = $this->organisations->currentGroup()?->id;

        return $group !== null && FeatureFlags::activeForGroup(FeatureFlags::WHATSAPP_CREDITS, $group);
    }

    public function assertCanSendTemplate(?string $companyId, string $toPhone): void
    {
        if (! $this->enabled()) {
            return;
        }
        $wallet = $this->wallet($companyId);
        $price = Rates::cents('marketing', Rates::market($toPhone));
        if ($wallet->balance_minor < $price) {
            $name = $companyId !== null ? ($this->organisations->companyNames()[$companyId] ?? 'this company') : 'the group';
            throw new ProblemException(402, 'credit-low', 'Top up WhatsApp credit',
                "There isn’t enough WhatsApp credit for {$name} to send this. Top up under Settings, then WhatsApp credit; it takes a minute.");
        }
    }

    public function charge(?string $companyId, string $phoneNumberId, string $messageId, string $category, bool $billable, string $toPhone): void
    {
        if (! $this->enabled() || $messageId === '') {
            return;
        }
        $category = in_array($category, Rates::CATEGORIES, true) ? $category : 'marketing';
        $market = Rates::market($toPhone);
        $crossed = DB::transaction(function () use ($companyId, $phoneNumberId, $messageId, $category, $billable, $market): ?Wallet {
            $wallet = $this->wallet($companyId, lock: true);
            if (Entry::query()->where('wallet_id', $wallet->id)->where('reference', $messageId)->exists()) {
                return null; // Meta sends "sent" and "delivered": charge once
            }
            $free = ! $billable || ($category === 'service' && $this->freeServiceUsed($phoneNumberId) < (int) config('uwh.credits.free_service_per_number', 1000));
            $amount = $free ? 0 : Rates::cents($category, $market);
            $before = $wallet->balance_minor;
            $wallet->forceFill(['balance_minor' => $before - $amount])->save();
            Entry::create(['company_id' => $wallet->company_id, 'wallet_id' => $wallet->id, 'kind' => $free ? 'free' : 'charge', 'category' => $category, 'market' => $market,
                'phone_number_id' => $phoneNumberId, 'amount_minor' => -$amount, 'balance_after_minor' => $wallet->balance_minor, 'reference' => $messageId]);

            return $before >= $wallet->low_alert_minor && $wallet->balance_minor < $wallet->low_alert_minor ? $wallet : null;
        });
        if ($crossed !== null) {
            $this->lowBalance($crossed);
        }
    }

    /**
     * Everything Settings → WhatsApp credit shows.
     *
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $visible = $this->visibleCompanies();
        $names = $this->organisations->companyNames();
        $monthStart = Carbon::now(self::TZ)->startOfMonth()->utc();
        $manage = $this->access->allowsGroupWide(Permissions::MANAGE);
        $keys = $manage ? [null, ...array_keys($names)] : $visible;
        $wallets = [];
        foreach ($keys as $companyId) {
            if ($companyId !== null && ! isset($names[$companyId])) {
                continue;
            }
            $w = $this->wallet($companyId);
            $usage = Entry::query()->where('wallet_id', $w->id)->whereIn('kind', ['charge', 'free'])->where('created_at', '>=', $monthStart)
                ->selectRaw('category, count(*) as messages, coalesce(sum(-amount_minor), 0) as spent')->groupBy('category')->get()
                ->mapWithKeys(fn ($r): array => [(string) $r->getAttribute('category') => ['messages' => (int) $r->getAttribute('messages'), 'spent' => (int) $r->getAttribute('spent')]])->all();
            $wallets[] = [
                'id' => $w->id, 'company_id' => $companyId, 'name' => $companyId !== null ? $names[$companyId] : 'Group inbox',
                'balance' => $w->balance_minor, 'low_alert' => $w->low_alert_minor, 'auto_topup' => $w->auto_topup_minor, 'usage' => (object) $usage,
            ];
        }
        $free = Entry::query()->where('category', 'service')->whereIn('kind', ['charge', 'free'])->where('created_at', '>=', $monthStart)
            ->whereNotNull('phone_number_id')->selectRaw('phone_number_id, count(*) as used')->groupBy('phone_number_id')->get()
            ->map(fn ($r): array => ['phone_number_id' => (string) $r->getAttribute('phone_number_id'), 'used' => (int) $r->getAttribute('used'),
                'of' => (int) config('uwh.credits.free_service_per_number', 1000)])->values()->all();

        return ['enabled' => $this->enabled(), 'can_manage' => $manage, 'wallets' => $wallets, 'free_service' => $free, 'rates' => Rates::card(),
            'min_topup' => (int) config('uwh.credits.min_topup_minor', 10000)];
    }

    /**
     * What a send would cost, before it's sent.
     *
     * @param  list<string>  $phones  the numbers, when known; otherwise $count South African numbers
     * @return array{messages: int, free: int, cost: int, balance: int, enough: bool, sentence: string}
     */
    public function estimate(?string $companyId, string $category, int $count, array $phones): array
    {
        $this->assertSees($companyId);
        $category = in_array($category, Rates::CATEGORIES, true) ? $category : 'marketing';
        $markets = $phones !== [] ? array_map(Rates::market(...), $phones) : array_fill(0, $count, 'ZA');
        $n = count($markets);
        $free = 0;
        if ($category === 'service') {
            $left = max(0, (int) config('uwh.credits.free_service_per_number', 1000) - $this->freeServiceUsedByCompany($companyId));
            $free = min($n, $left);
        }
        $cost = 0;
        foreach (array_slice($markets, $free) as $m) {
            $cost += Rates::cents($category, $m);
        }
        $wallet = $this->wallet($companyId);
        $who = $n === 1 ? '1 person' : number_format($n, 0, '.', ' ').' people';
        $sentence = $cost === 0 ? "Sending to {$who} is free" : 'This costs about '.self::rand($cost)." for {$who}";
        if ($free > 0 && $cost > 0) {
            $sentence .= " ({$free} free service replies used)";
        }

        return ['messages' => $n, 'free' => $free, 'cost' => $cost, 'balance' => $wallet->balance_minor, 'enough' => ! $this->enabled() || $wallet->balance_minor >= $cost,
            'sentence' => $sentence.($this->enabled() ? '. You have '.self::rand($wallet->balance_minor).'.' : '. Meta bills your own card for it.')];
    }

    /**
     * Buys credit, split between companies; VAT goes on the invoice.
     *
     * @param  array<string, int>  $split  company id, or "group" => cents
     * @return array{url?: string, done?: bool, message?: string}
     */
    public function buy(array $split): array
    {
        $this->assertManage();
        $split = $this->cleanSplit($split);
        $total = array_sum($split);
        if ($total < (int) config('uwh.credits.min_topup_minor', 10000)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Top up at least '.self::rand((int) config('uwh.credits.min_topup_minor', 10000)).'.',
                ['errors' => ['split' => ['Top up at least '.self::rand((int) config('uwh.credits.min_topup_minor', 10000)).'.']]]);
        }

        return $this->topUps->topUp($split, false);
    }

    /**
     * HQ confirms a paid top-up (signed call). Each company's share is added once.
     *
     * @param  array<string, int>  $split
     */
    public function receive(string $reference, array $split): void
    {
        foreach ($this->cleanSplit($split) as $key => $amount) {
            DB::transaction(function () use ($reference, $key, $amount): void {
                $wallet = $this->wallet($key === 'group' ? null : $key, lock: true);
                if (Entry::query()->where('wallet_id', $wallet->id)->where('reference', 'topup:'.$reference)->exists()) {
                    return;
                }
                $balance = $wallet->balance_minor + $amount;
                $wallet->forceFill(['balance_minor' => $balance, 'alerted_at' => $balance >= $wallet->low_alert_minor ? null : $wallet->alerted_at])->save();
                Entry::create(['company_id' => $wallet->company_id, 'wallet_id' => $wallet->id, 'kind' => 'topup', 'amount_minor' => $amount,
                    'balance_after_minor' => $balance, 'reference' => 'topup:'.$reference, 'note' => 'Top-up']);
            });
        }
        $this->audit->record('credits.wallet.topped_up', 'credits', null, null, ['after' => ['reference' => $reference, 'split' => $split]]);
    }

    public function move(string $fromWalletId, string $toWalletId, int $amount): void
    {
        $this->assertManage();
        if ($fromWalletId === $toWalletId || $amount < 1) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose two different wallets and an amount.', ['errors' => ['amount' => ['Choose an amount.']]]);
        }
        DB::transaction(function () use ($fromWalletId, $toWalletId, $amount): void {
            $wallets = Wallet::query()->whereIn('id', [$fromWalletId, $toWalletId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $from = $wallets[$fromWalletId] ?? throw new ProblemException(404, 'not-found', 'Not found', 'Wallet not found.');
            $to = $wallets[$toWalletId] ?? throw new ProblemException(404, 'not-found', 'Not found', 'Wallet not found.');
            if ($from->balance_minor < $amount) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'There isn’t that much credit to move.', ['errors' => ['amount' => ['There isn’t that much credit to move.']]]);
            }
            $ref = 'move:'.now()->format('YmdHisv').':'.substr($from->id, -6);
            $from->forceFill(['balance_minor' => $from->balance_minor - $amount])->save();
            $to->forceFill(['balance_minor' => $to->balance_minor + $amount])->save();
            Entry::create(['company_id' => $from->company_id, 'wallet_id' => $from->id, 'kind' => 'move', 'amount_minor' => -$amount, 'balance_after_minor' => $from->balance_minor, 'reference' => $ref, 'note' => 'Moved out']);
            Entry::create(['company_id' => $to->company_id, 'wallet_id' => $to->id, 'kind' => 'move', 'amount_minor' => $amount, 'balance_after_minor' => $to->balance_minor, 'reference' => $ref, 'note' => 'Moved in']);
        });
        $this->audit->record('credits.wallet.moved', 'credits', $fromWalletId, null, ['after' => ['to' => $toWalletId, 'amount' => $amount]]);
    }

    public function settings(string $walletId, int $lowAlert, ?int $autoTopUp): void
    {
        $this->assertManage();
        if ($autoTopUp !== null && $autoTopUp < (int) config('uwh.credits.min_topup_minor', 10000)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Top up at least '.self::rand((int) config('uwh.credits.min_topup_minor', 10000)).' at a time.',
                ['errors' => ['auto_topup' => ['Top up at least '.self::rand((int) config('uwh.credits.min_topup_minor', 10000)).' at a time.']]]);
        }
        Wallet::query()->findOrFail($walletId)->forceFill(['low_alert_minor' => $lowAlert, 'auto_topup_minor' => $autoTopUp])->save();
        $this->audit->record('credits.wallet.settings', 'credits', $walletId, null, ['after' => ['low_alert' => $lowAlert, 'auto_topup' => $autoTopUp]]);
    }

    /** Called from the job: tops up a wallet with the saved card or debit order. */
    public function autoTopUp(string $walletId): void
    {
        $wallet = Wallet::query()->find($walletId);
        if ($wallet === null || $wallet->auto_topup_minor === null || $wallet->balance_minor >= $wallet->low_alert_minor) {
            return;
        }
        $amount = $wallet->auto_topup_minor;
        $wallet->forceFill(['auto_topup_at' => now()])->save();
        try {
            $this->topUps->topUp([$wallet->company_id ?? 'group' => $amount], true);
        } catch (ProblemException) {
            $this->people->notify($this->recipients($wallet->company_id), new CreditLow($this->label($wallet), $wallet->balance_minor, $this->host(), autoFailed: true));
        }
    }

    /**
     * A wallet's month: what was sent by category, top-ups, moves and balances.
     *
     * @return array<string, mixed>
     */
    public function statement(string $walletId, string $month): array
    {
        $wallet = Wallet::query()->findOrFail($walletId);
        $this->assertSees($wallet->company_id);

        return $this->statementForSystem($walletId, $month);
    }

    /**
     * The same, with no permission check (the monthly email).
     *
     * @return array<string, mixed>
     */
    public function statementForSystem(string $walletId, string $month): array
    {
        $wallet = Wallet::query()->findOrFail($walletId);
        $start = Carbon::parse($month.'-01', self::TZ)->startOfMonth();
        $end = $start->copy()->addMonth();
        $entries = Entry::query()->where('wallet_id', $wallet->id)->where('created_at', '>=', $start->copy()->utc())->where('created_at', '<', $end->copy()->utc())->orderBy('created_at')->get();
        $opening = Entry::query()->where('wallet_id', $wallet->id)->where('created_at', '<', $start->copy()->utc())->orderByDesc('created_at')->value('balance_after_minor') ?? 0;
        $by = [];
        foreach (Rates::CATEGORIES as $c) {
            $rows = $entries->where('category', $c);
            $by[$c] = ['messages' => $rows->count(), 'free' => $rows->where('kind', 'free')->count(), 'spent' => (int) -$rows->sum('amount_minor')];
        }

        return [
            'wallet' => $this->label($wallet), 'month' => $start->format('F Y'), 'opening' => (int) $opening, 'closing' => (int) ($entries->last()->balance_after_minor ?? $opening),
            'topups' => (int) $entries->where('kind', 'topup')->sum('amount_minor'), 'moved' => (int) $entries->where('kind', 'move')->sum('amount_minor'), 'by_category' => $by,
            'lines' => $entries->map(fn (Entry $e): array => ['at' => $e->created_at->setTimezone(self::TZ)->format('Y-m-d H:i'), 'kind' => $e->kind, 'category' => $e->category,
                'market' => $e->market, 'amount' => $e->amount_minor, 'balance' => $e->balance_after_minor])->values()->all(),
        ];
    }

    /** @param  array<string, mixed>  $statement */
    public static function csv(array $statement): string
    {
        $out = "When,What,Category,Country,Amount (R),Balance (R)\n";
        foreach ((array) $statement['lines'] as $l) {
            $out .= implode(',', [$l['at'], $l['kind'], $l['category'] ?? '', $l['market'] === 'ZA' ? 'South Africa' : ($l['market'] === null ? '' : 'Other'),
                number_format($l['amount'] / 100, 2, '.', ''), number_format($l['balance'] / 100, 2, '.', '')])."\n";
        }

        return $out;
    }

    public static function rand(int $cents): string
    {
        return ($cents < 0 ? '-' : '').'R'.number_format(abs($cents) / 100, abs($cents) % 100 === 0 ? 0 : 2, '.', ' ');
    }

    private function wallet(?string $companyId, bool $lock = false): Wallet
    {
        $query = Wallet::query()->where(fn ($q) => $companyId === null ? $q->whereNull('company_id') : $q->where('company_id', $companyId));
        $wallet = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($wallet !== null) {
            return $wallet;
        }
        $group = $this->organisations->currentGroup()->id ?? throw new \LogicException('No workspace.');
        DB::table('credits_groups')->insertOrIgnore(['group_id' => $group]);

        return Wallet::create(['company_id' => $companyId, 'balance_minor' => 0]);
    }

    private function freeServiceUsed(string $phoneNumberId): int
    {
        return Entry::query()->where('phone_number_id', $phoneNumberId)->where('category', 'service')->whereIn('kind', ['charge', 'free'])
            ->where('created_at', '>=', Carbon::now(self::TZ)->startOfMonth()->utc())->count();
    }

    private function freeServiceUsedByCompany(?string $companyId): int
    {
        return (int) Entry::query()->where(fn ($q) => $companyId === null ? $q->whereNull('company_id') : $q->where('company_id', $companyId))
            ->where('category', 'service')->whereIn('kind', ['charge', 'free'])->where('created_at', '>=', Carbon::now(self::TZ)->startOfMonth()->utc())
            ->selectRaw('phone_number_id, count(*) as used')->groupBy('phone_number_id')->get()->max('used');
    }

    private function lowBalance(Wallet $wallet): void
    {
        if ($wallet->alerted_at === null) {
            $wallet->forceFill(['alerted_at' => now()])->save();
            $this->people->notify($this->recipients($wallet->company_id), new CreditLow($this->label($wallet), $wallet->balance_minor, $this->host(), autoTopUp: $wallet->auto_topup_minor));
        }
        if ($wallet->auto_topup_minor !== null && ($wallet->auto_topup_at === null || $wallet->auto_topup_at->lt(now()->subHour()))) {
            $group = $this->organisations->currentGroup()->id ?? '';
            AutoTopUp::dispatch($group, $wallet->id)->afterCommit();
        }
    }

    /** @return list<string> owners, and that company's admins */
    private function recipients(?string $companyId): array
    {
        $ids = $this->people->withRole('group_owner', null);
        if ($companyId !== null) {
            $ids = [...$ids, ...$this->people->withRole('company_owner', $companyId), ...$this->people->withRole('company_admin', $companyId)];
        }

        return array_values(array_unique($ids));
    }

    private function label(Wallet $wallet): string
    {
        return $wallet->company_id !== null ? ($this->organisations->companyNames()[$wallet->company_id] ?? 'A company') : 'Group inbox';
    }

    private function host(): string
    {
        return $this->organisations->currentGroup()->primaryHost ?? '';
    }

    /** @return list<string> */
    private function visibleCompanies(): array
    {
        return array_values($this->access->companiesWhere(Permissions::VIEW));
    }

    private function assertSees(?string $companyId): void
    {
        $ok = $this->access->allowsGroupWide(Permissions::MANAGE) || ($companyId !== null && in_array($companyId, $this->visibleCompanies(), true));
        if (! $ok) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see this company’s WhatsApp credit.');
        }
    }

    private function assertManage(): void
    {
        if (! $this->access->allowsGroupWide(Permissions::MANAGE)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only the group’s owners and admins top up and move WhatsApp credit.');
        }
    }

    /**
     * @param  array<array-key, mixed>  $split
     * @return array<string, int>
     */
    private function cleanSplit(array $split): array
    {
        $names = $this->organisations->companyNames();
        $out = [];
        foreach ($split as $key => $amount) {
            $key = (string) $key;
            if (($key === 'group' || isset($names[$key])) && is_numeric($amount) && (int) $amount > 0) {
                $out[$key] = (int) $amount;
            }
        }

        return $out;
    }
}

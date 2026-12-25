<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Partners;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Partner;
use App\Modules\Hq\Models\PartnerLedger;
use App\Modules\Hq\Models\PartnerReferral;
use App\Modules\Hq\Models\PartnerUser;
use App\Modules\Hq\Services\HqAudit;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The partner programme as HQ runs it (Sprint 46A, ADR-0131): partners,
 * their people, the customers they brought, and their balance and payouts.
 */
final readonly class Partners
{
    public function __construct(private Customers $customers, private PartnerLinks $links, private HqAudit $audit) {}

    /** @return list<array<string, mixed>> */
    public function list(): array
    {
        $partners = Partner::query()->orderBy('name')->get();
        $balances = PartnerLedger::query()->selectRaw('partner_id, sum(amount_minor) as balance, sum(case when kind = \'commission\' then amount_minor else 0 end) as earned')
            ->groupBy('partner_id')->get()->keyBy('partner_id');
        $counts = PartnerReferral::query()->selectRaw('partner_id, count(*) filter (where group_id is not null) as customers, count(*) filter (where first_paid_at is not null) as paying')
            ->groupBy('partner_id')->get()->keyBy('partner_id');

        return array_values($partners->map(fn (Partner $p): array => [...$this->present($p),
            'balance' => (int) ($balances[$p->id]->balance ?? 0), 'earned' => (int) ($balances[$p->id]->earned ?? 0),
            'customers' => (int) ($counts[$p->id]->customers ?? 0), 'paying' => (int) ($counts[$p->id]->paying ?? 0)])->all());
    }

    /**
     * @param  array{name: string, email: string, contact_name: string, code?: string|null, commission_percent?: int|null, commission_months?: int|null}  $in
     * @return array<string, mixed>
     */
    public function create(array $in, HqStaff $staff): array
    {
        $code = strtoupper(trim((string) ($in['code'] ?? ''))) ?: self::codeFor($in['name']);
        if (preg_match('/^[A-Z0-9]{4,10}$/', $code) !== 1) {
            throw new ProblemException(422, 'bad-code', 'Check the code', 'Codes are 4 to 10 letters and numbers, like EKASI.');
        }
        if (Partner::query()->where('code', $code)->exists()) {
            throw new ProblemException(422, 'code-taken', 'Choose another code', "{$code} is already another partner’s code.");
        }
        if (PartnerUser::query()->where('email', mb_strtolower($in['email']))->exists()) {
            throw new ProblemException(422, 'email-taken', 'That person is already a partner', 'Each person signs in to one partner.');
        }
        $partner = DB::transaction(function () use ($in, $code, $staff): Partner {
            $partner = Partner::query()->create(['name' => trim($in['name']), 'code' => $code, 'email' => mb_strtolower(trim($in['email'])),
                'commission_percent' => $in['commission_percent'] ?? 20, 'commission_months' => $in['commission_months'] ?? 12, 'created_by' => $staff->id]);
            PartnerUser::query()->create(['partner_id' => $partner->id, 'name' => trim($in['contact_name']), 'email' => mb_strtolower(trim($in['email']))]);
            $this->audit->record('hq.partner.added', 'partner', $partner->id, ['after' => ['name' => $partner->name, 'code' => $code, 'percent' => $partner->commission_percent]], $staff);

            return $partner;
        });

        return $this->show($partner->id);
    }

    /** @return array<string, mixed> */
    public function show(string $partnerId): array
    {
        $partner = Partner::query()->find($partnerId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That partner doesn’t exist.');

        return [...$this->present($partner), ...$this->statement($partner),
            'people' => array_values(PartnerUser::query()->where('partner_id', $partner->id)->orderBy('name')->get()
                ->map(fn (PartnerUser $u): array => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'last_sign_in_at' => $u->last_sign_in_at?->toIso8601String()])->all())];
    }

    /**
     * @param  array{status?: string, commission_percent?: int, commission_months?: int, payout_details?: string|null}  $in
     * @return array<string, mixed>
     */
    public function change(string $partnerId, array $in, HqStaff $staff): array
    {
        $partner = Partner::query()->findOrFail($partnerId);
        $partner->forceFill(array_intersect_key($in, array_flip(['status', 'commission_percent', 'commission_months', 'payout_details'])))->save();
        $this->audit->record('hq.partner.changed', 'partner', $partner->id, ['after' => $in], $staff);

        return $this->show($partner->id);
    }

    /**
     * Records money paid to the partner (outside the app), which comes off their balance.
     *
     * @return array<string, mixed>
     */
    public function payout(string $partnerId, int $amount, string $note, HqStaff $staff): array
    {
        $partner = Partner::query()->findOrFail($partnerId);
        $balance = (int) PartnerLedger::query()->where('partner_id', $partner->id)->sum('amount_minor');
        if ($amount > $balance) {
            throw new ProblemException(422, 'more-than-balance', 'More than they’re owed', 'A payout can’t be more than the partner’s balance.');
        }
        PartnerLedger::query()->create(['partner_id' => $partner->id, 'kind' => 'payout', 'amount_minor' => -$amount, 'note' => $note, 'created_by' => $staff->id]);
        $this->audit->record('hq.partner.paid', 'partner', $partner->id, ['after' => ['amount' => $amount, 'note' => $note]], $staff);

        return $this->show($partner->id);
    }

    /** A workspace appeared with a referral code: it becomes that partner's customer (first touch). */
    public function customerAdded(string $groupId, ?string $code): void
    {
        if ($code === null || PartnerReferral::query()->where('group_id', $groupId)->exists()) {
            return;
        }
        $code = strtoupper($code);
        // An invitation the partner sent (its own code), or their general link.
        $invited = PartnerReferral::query()->where('invite_code', $code)->whereNull('group_id')->first();
        $partner = Partner::query()->where('id', $invited->partner_id ?? null)->orWhere('code', $code)->first();
        if (! $partner instanceof Partner || $partner->status !== 'active') {
            return;
        }
        $name = $this->customers->find($groupId)->name ?? $invited->customer_name ?? 'New customer';
        ($invited ?? new PartnerReferral(['partner_id' => $partner->id]))->forceFill(['customer_name' => mb_substr($name, 0, 160), 'group_id' => $groupId, 'signed_up_at' => now()])->save();
    }

    /**
     * Balance, earnings and customers, for HQ and for the partner's own portal.
     *
     * @return array{link: string, balance: int, earned: int, paid_out: int, customers: list<array<string, mixed>>, ledger: list<array<string, mixed>>}
     */
    public function statement(Partner $partner): array
    {
        $ledger = PartnerLedger::query()->where('partner_id', $partner->id)->latest()->limit(200)->get();
        $referrals = PartnerReferral::query()->where('partner_id', $partner->id)->latest()->limit(500)->get();
        $byGroup = PartnerLedger::query()->where('partner_id', $partner->id)->where('kind', 'commission')->selectRaw('group_id, sum(amount_minor) as total')->groupBy('group_id')->pluck('total', 'group_id');
        $names = $referrals->pluck('customer_name', 'group_id');

        return [
            'link' => $this->links->signUp($partner->code),
            'balance' => (int) $ledger->sum('amount_minor'),
            'earned' => (int) $ledger->where('kind', 'commission')->sum('amount_minor'),
            'paid_out' => (int) -$ledger->where('kind', 'payout')->sum('amount_minor'),
            'customers' => array_values($referrals->map(function (PartnerReferral $r) use ($partner, $byGroup): array {
                $summary = $r->group_id !== null ? $this->customers->find($r->group_id) : null;
                $until = $r->first_paid_at?->copy()->addMonths($partner->commission_months);

                return ['id' => $r->id, 'name' => $summary->name ?? $r->customer_name, 'email' => $r->customer_email,
                    'stage' => match (true) {
                        $r->first_paid_at !== null => 'paying', $r->group_id !== null => 'trial', default => 'invited'
                    },
                    'status' => $summary?->status, 'seats' => $summary?->paidSeats, 'invited_at' => $r->invited_at?->toIso8601String(),
                    'signed_up_at' => $r->signed_up_at?->toIso8601String(), 'first_paid_at' => $r->first_paid_at?->toIso8601String(),
                    'earning_until' => $until?->toDateString(), 'earning' => $until === null || $until->isFuture(), 'earned' => (int) ($byGroup[$r->group_id] ?? 0)];
            })->all()),
            'ledger' => array_values($ledger->map(fn (PartnerLedger $l): array => ['id' => $l->id, 'kind' => $l->kind, 'amount' => $l->amount_minor,
                'note' => $l->note, 'customer' => $l->group_id !== null ? ($names[$l->group_id] ?? null) : null, 'at' => $l->created_at->toIso8601String()])->all()),
        ];
    }

    /** @return array<string, mixed> */
    private function present(Partner $p): array
    {
        return ['id' => $p->id, 'name' => $p->name, 'code' => $p->code, 'email' => $p->email, 'commission_percent' => $p->commission_percent,
            'commission_months' => $p->commission_months, 'status' => $p->status, 'payout_details' => $p->payout_details, 'since' => $p->created_at->toDateString()];
    }

    private static function codeFor(string $name): string
    {
        $base = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper(Str::ascii($name))) ?? '', 0, 8) ?: 'PARTNER';
        $code = $base;
        for ($i = 2; Partner::query()->where('code', $code)->exists(); $i++) {
            $code = substr($base, 0, 6).$i;
        }

        return strlen($code) >= 4 ? $code : str_pad($code, 4, '0');
    }

    /** Today, for tests and display. */
    public static function today(): Carbon
    {
        return Carbon::now('Africa/Johannesburg');
    }
}

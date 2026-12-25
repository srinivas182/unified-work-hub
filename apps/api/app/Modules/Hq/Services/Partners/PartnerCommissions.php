<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Partners;

use App\Modules\Hq\Models\HqInvoice;
use App\Modules\Hq\Models\Partner;
use App\Modules\Hq\Models\PartnerLedger;
use App\Modules\Hq\Models\PartnerReferral;
use App\Modules\Hq\Notifications\PartnerMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Credits a partner when a customer they referred pays (Sprint 46A,
 * ADR-0131): their percentage of the invoice before VAT (after any rewards),
 * for the partner's commission months from the customer's first payment.
 * Each paid invoice earns once; card checks earn nothing.
 */
final readonly class PartnerCommissions
{
    public function __construct(private PartnerLinks $links) {}

    /** Call inside the transaction that marks the invoice paid. Returns the amount credited. */
    public function invoicePaid(HqInvoice $invoice): int
    {
        if ($invoice->kind === 'card-check' || $invoice->subtotal_minor <= 0) {
            return 0;
        }
        $referral = PartnerReferral::query()->where('group_id', $invoice->group_id)->lockForUpdate()->first();
        $partner = $referral !== null ? Partner::query()->find($referral->partner_id) : null;
        if ($referral === null || ! $partner instanceof Partner || $partner->status !== 'active') {
            return 0;
        }
        $paidAt = $invoice->paid_at ?? now();
        $first = $referral->first_paid_at ?? $paidAt;
        if ($referral->first_paid_at === null) {
            $referral->forceFill(['first_paid_at' => $paidAt])->save();
        }
        if ($paidAt->greaterThan($first->copy()->addMonths($partner->commission_months))) {
            return 0;
        }
        $amount = intdiv($invoice->subtotal_minor * $partner->commission_percent, 100);
        if ($amount <= 0 || PartnerLedger::query()->where('invoice_id', $invoice->id)->exists()) {
            return 0;
        }
        PartnerLedger::query()->create(['partner_id' => $partner->id, 'group_id' => $invoice->group_id, 'invoice_id' => $invoice->id, 'kind' => 'commission',
            'amount_minor' => $amount, 'note' => "{$partner->commission_percent}% of invoice {$invoice->number}"]);
        DB::afterCommit(fn () => Notification::route('mail', $partner->email)->notify(new PartnerMail('credited', $this->links->portal(), customerName: $referral->customer_name, amountMinor: $amount)));

        return $amount;
    }
}

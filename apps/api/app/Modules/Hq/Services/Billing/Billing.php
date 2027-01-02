<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Billing;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Jobs\PushAiCredits;
use App\Modules\Hq\Jobs\RecheckCharge;
use App\Modules\Hq\Jobs\RefreshEntitlements;
use App\Modules\Hq\Models\Addon;
use App\Modules\Hq\Models\BillingAccount;
use App\Modules\Hq\Models\HqInvoice;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\Subscription;
use App\Modules\Hq\Models\SubscriptionAddon;
use App\Modules\Hq\Notifications\BillingNotice;
use App\Modules\Hq\Services\CustomerAccount;
use App\Modules\Hq\Services\HqAudit;
use App\Modules\Hq\Services\Partners\PartnerCommissions;
use App\Modules\Hq\Services\PlatformSettings;
use App\Modules\Hq\Services\SignUpSettings;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Paying for a package in rand (Sprint 29C, ADR-0076).
 *
 * - The first payment, or a bigger package part-way through the month, is
 *   charged at once: on the provider's page the first time, then to the saved
 *   card or debit order. A smaller package or fewer people waits for the next
 *   charge, so nobody loses what they paid for.
 * - Each month the saved card or debit order is charged and a VAT invoice
 *   is emailed. A failed charge is tried again (1, 3 and 5 days later by
 *   default). The owner can pay with another card or switch to a debit order
 *   from the email, with no support call. After the grace days the workspace
 *   moves to the after-trial package; its work is kept.
 */
final readonly class Billing
{
    public const TZ = 'Africa/Johannesburg';

    /** When the bank's answer got lost on an immediate charge: never send the owner to pay again. */
    public const CONFIRMING = 'We’re confirming the payment with your bank. This takes a few minutes; you’ll get an email, and there’s no need to pay again.';

    public function __construct(
        private Payments $payments,
        private CustomerAccount $accounts,
        private SignUpSettings $signUps,
        private PlatformSettings $settings,
        private HqAudit $audit,
        private Cache $cache,
        private InvoicePdf $pdf,
        private Customers $customers,
        private Rewards $rewards,
        private PartnerCommissions $commissions,
        private Addons $addons,
    ) {}

    /** @return array<string, mixed> */
    public function summary(string $groupId): array
    {
        $sub = Subscription::query()->with('package')->where('group_id', $groupId)->first();
        $account = BillingAccount::query()->find($groupId);
        $paying = $this->paying($sub);
        $next = null;
        $pending = null;
        if ($sub !== null && $paying && $sub->package !== null) {
            $nextPackage = $sub->pending_package_id !== null ? Package::query()->find($sub->pending_package_id) ?? $sub->package : $sub->package;
            $nextSeats = $sub->pending_seats ?? $sub->seats;
            $nextMonthly = Prices::monthly($nextPackage, $nextSeats)
                + $this->addons->monthly($groupId, $nextSeats, $sub->next_charge_on !== null ? Carbon::parse($sub->next_charge_on->toDateString()) : null);
            $off = $this->rewards->offFor($groupId, $nextMonthly)['discount'];
            $next = $sub->cancel_at_period_end ? null : ['on' => $sub->next_charge_on?->toDateString(), 'rewards_off' => $off] + $this->amounts($nextMonthly - $off);
            if ($sub->pending_package_id !== null || $sub->pending_seats !== null) {
                $pending = ['package' => $nextPackage->name, 'seats' => $nextSeats, 'on' => $sub->next_charge_on?->toDateString()];
            }
        }
        $owing = HqInvoice::query()->where('group_id', $groupId)->where('status', 'open')->where('attempts', '>', 0)->latest()->first();

        return [
            'status' => $sub->status ?? 'none',
            'paying' => $paying,
            'package' => $sub?->package !== null ? ['key' => $sub->package->key, 'name' => $sub->package->name] : null,
            'seats' => $sub?->seats,
            'trial_ends_on' => $sub?->trial_ends_on?->toDateString(),
            'monthly' => $paying && $sub?->package !== null ? $this->amounts(Prices::monthly($sub->package, $sub->seats) + $this->addons->monthly($groupId, $sub->seats)) : null,
            // Sprint 57H: add-ons on top of the package.
            'addons' => $this->addons->offers($groupId, $sub?->package, $sub->seats ?? 1),
            'next_charge' => $next,
            'pending' => $pending,
            'cancel_at_period_end' => $sub->cancel_at_period_end ?? false,
            'ends_on' => $sub !== null && $sub->cancel_at_period_end ? $sub->next_charge_on?->toDateString() : null,
            'method' => $account !== null && $account->method !== 'none'
                ? ['kind' => $account->method, 'label' => $account->method === 'card' ? $account->card_label : $account->mandate_label] : null,
            'details' => $account !== null ? ['email' => $account->email, 'billing_name' => $account->billing_name, 'vat_number' => $account->vat_number, 'address' => $account->address] : null,
            'owing' => $owing !== null ? ['invoice' => $owing->id, 'number' => $owing->number, 'total' => $owing->total_minor, 'since' => $sub?->past_due_since?->toDateString(),
                'attempts' => $owing->attempts, 'next_attempt_on' => $owing->next_attempt_on?->toDateString(), 'failure' => $owing->failure] : null,
            'invoices' => array_values(HqInvoice::query()->where('group_id', $groupId)->whereIn('status', ['paid', 'open', 'refunded'])->where(fn ($q) => $q->whereIn('status', ['paid', 'refunded'])->orWhere('attempts', '>', 0))
                ->orderByDesc('created_at')->limit(24)->get()
                ->map(fn (HqInvoice $i): array => ['id' => $i->id, 'number' => $i->number, 'date' => $i->created_at->setTimezone(self::TZ)->toDateString(),
                    'period' => $i->period_start->toDateString().' – '.$i->period_end->toDateString(), 'total' => $i->total_minor, 'status' => $i->status,
                    'state' => self::state($i), 'refunded' => $i->refunded_minor])->all()),
            'offers' => array_values(Package::query()->where('status', Package::STATUS_PUBLISHED)->orderBy('price_per_seat_minor')->get()
                ->unique('key')->map(fn (Package $p): array => ['key' => $p->key, 'name' => $p->name, 'description' => $p->description, 'price_per_seat' => $p->price_per_seat_minor,
                    'min_seats' => $p->min_seats, 'modules' => $p->modules])->values()->all()),
            'methods' => $this->payments->methods(),
            'rewards' => $this->rewards->statement($groupId),
            'vat_registered' => $this->registered(),
            'test_mode' => ! $this->payments->live(),
        ];
    }

    /** @return array<string, mixed> */
    public function quote(string $groupId, string $packageKey, int $seats): array
    {
        $sub = Subscription::query()->with('package')->where('group_id', $groupId)->first();
        $package = $this->package($packageKey, $seats);
        $plan = $this->plan($sub, $package, $seats, $this->today(), $groupId);
        $monthly = Prices::monthly($package, $seats) + $this->addons->monthly($groupId, max($seats, $package->min_seats));

        return [
            'package' => ['key' => $package->key, 'name' => $package->name],
            'seats' => max($seats, $package->min_seats),
            'monthly' => $this->amounts($monthly),
            'today' => $this->amounts($plan['subtotal']),
            'when' => $plan['when'],
            'explain' => $plan['explain'],
            'next_charge_on' => $plan['when'] === 'now' && $plan['new_period'] ? $plan['end']->copy()->addDay()->toDateString() : $sub?->next_charge_on?->toDateString(),
        ];
    }

    /**
     * Starts paying for a package (or changes it). Returns the provider's page,
     * or done when nothing needed paying now or the saved card covered it.
     *
     * @param  array{package: string, seats: int, method: string, email: string, billing_name: string, vat_number: string|null, address: string|null, return_url: string}  $in
     * @return array{url?: string, done?: bool, message?: string}
     */
    public function checkout(string $groupId, array $in): array
    {
        $sub = Subscription::query()->with('package')->where('group_id', $groupId)->first();
        if ($sub !== null && $sub->status === 'past_due') {
            throw new ProblemException(409, 'pay-first', 'Pay what’s owing first', 'Pay the open invoice first; then you can change your package.');
        }
        $package = $this->package($in['package'], $in['seats']);
        $provider = $this->payments->for($in['method']) ?? throw new ProblemException(422, 'method-unavailable', 'Not available yet',
            'Paying this way isn’t switched on yet. Choose another way to pay.');
        $account = BillingAccount::query()->updateOrCreate(['group_id' => $groupId], [
            'email' => $in['email'], 'billing_name' => $in['billing_name'], 'vat_number' => $in['vat_number'], 'address' => $in['address'],
        ]);
        $seats = max($in['seats'], $package->min_seats);
        $plan = $this->plan($sub, $package, $seats, $this->today(), $groupId);

        if ($plan['when'] === 'next_charge') {
            $sub?->forceFill(['pending_package_id' => $package->id === $sub->package_id ? null : $package->id, 'pending_seats' => $seats === $sub->seats ? null : $seats])->save();
            $this->audit->record('hq.billing.scheduled', 'customer', $groupId, ['after' => ['package' => $package->key, 'seats' => $seats]]);

            return ['done' => true, 'message' => $plan['explain']];
        }

        $invoice = $this->invoice($groupId, $plan['new_period'] ? 'first' : 'change', $plan['start'], $plan['end'], $plan['lines'], $plan['subtotal'],
            ['package_id' => $package->id, 'seats' => $seats, 'new_period' => $plan['new_period']]);
        $invoice->forceFill(['method' => $in['method']])->save();

        $token = $this->token($account, $in['method']);
        if ($token !== null) {
            $result = $this->chargeNow($invoice, $provider, $in['method'], $token, $account);
            if ($result->status === PaymentResult::PAID) {
                return ['done' => true, 'message' => "Done: you’re on {$package->name}. The invoice is on its way to {$account->email}."];
            }
            if ($result->status === PaymentResult::PENDING) {
                return ['done' => true, 'message' => self::CONFIRMING];
            }
        }

        return ['url' => $provider->checkout($in['method'], $invoice->id, $invoice->total_minor, $account->email, $in['return_url'])];
    }

    /**
     * Back from the provider's page: checks the payment with the provider.
     *
     * @return array{status: string, message: string}
     */
    public function confirm(string $groupId, string $reference): array
    {
        $check = $this->cache->get('billing-check:'.$reference);
        if (is_array($check) && ($check['group'] ?? null) === $groupId) {
            return $this->confirmCheck($groupId, $reference, (string) $check['method']);
        }
        $invoice = HqInvoice::query()->where('group_id', $groupId)->find($reference);
        if ($invoice === null) {
            throw new ProblemException(404, 'not-found', 'Not found', 'We couldn’t find that payment.');
        }
        if ($invoice->status === 'paid') {
            return ['status' => 'paid', 'message' => 'Paid. Thank you.'];
        }
        $result = $this->payments->for((string) $invoice->method)?->verify((string) $invoice->method, $invoice->id) ?? new PaymentResult(PaymentResult::PENDING, 0);
        if ($result->status === PaymentResult::PAID && $result->amountMinor >= $invoice->total_minor) {
            $this->settle($invoice, $result);

            return ['status' => 'paid', 'message' => 'Paid. Thank you: your invoice is on its way.'];
        }

        return $result->status === PaymentResult::FAILED
            ? ['status' => 'failed', 'message' => $result->failure ?? 'The payment didn’t go through. Try again or choose another way to pay.']
            : ['status' => 'pending', 'message' => 'We’re waiting for the bank to confirm. This page updates by itself.'];
    }

    /** A signed notification from the provider confirmed a payment. */
    public function confirmFromProvider(string $reference): void
    {
        $invoice = $this->invoiceFor($reference, null);
        if ($invoice === null || $invoice->status !== 'open') {
            return;
        }
        if ($invoice->pending_ref !== null && $invoice->pending_ref === $reference) {
            $this->recheck($invoice->id, $reference, 99); // a lost charge answer, now confirmed

            return;
        }
        $this->confirm($invoice->group_id, $invoice->id);
    }

    /** A signed event from the provider: paid, refunded or disputed (R1). */
    public function fromProvider(ProviderEvent $event): void
    {
        if ($event->kind === ProviderEvent::PAID && $event->reference !== null) {
            $this->confirmFromProvider($event->reference);

            return;
        }
        if (! in_array($event->kind, [ProviderEvent::REFUNDED, ProviderEvent::DISPUTED], true)) {
            return;
        }
        $invoice = $this->invoiceFor($event->reference, $event->providerRef);
        if ($invoice === null || ! in_array($invoice->status, ['paid', 'refunded'], true)) {
            return;
        }
        if ($event->kind === ProviderEvent::REFUNDED) {
            // The event carries the total given back so far, so a repeat changes nothing.
            $refunded = min($invoice->total_minor, max($invoice->refunded_minor, $event->amountMinor));
            if ($refunded === $invoice->refunded_minor) {
                return;
            }
            $invoice->forceFill(['refunded_minor' => $refunded, 'status' => $refunded >= $invoice->total_minor ? 'refunded' : 'paid'])->save();
            $this->audit->record('hq.billing.refunded', 'customer', $invoice->group_id, ['after' => ['invoice' => $invoice->number, 'refunded' => $refunded]]);

            return;
        }
        if ($invoice->disputed_at === null) {
            // A chargeback: nothing is switched off by itself; HQ sees it on the customer and decides.
            $invoice->forceFill(['disputed_at' => now()])->save();
            $this->audit->record('hq.billing.disputed', 'customer', $invoice->group_id, ['after' => ['invoice' => $invoice->number, 'amount' => $event->amountMinor]]);
        }
    }

    /**
     * A charge whose answer got lost (R1): ask the provider what happened to
     * that attempt. Paid settles it; refused counts as a failed try; still
     * unknown is asked again later, and after a day counts as failed.
     */
    public function recheck(string $invoiceId, string $reference, int $try): void
    {
        $invoice = HqInvoice::query()->find($invoiceId);
        if ($invoice === null || $invoice->status !== 'open' || $invoice->pending_ref !== $reference) {
            return;
        }
        $method = (string) $invoice->method;
        $result = $this->payments->for($method)?->verify($method, $reference) ?? new PaymentResult(PaymentResult::PENDING, 0);
        if ($result->status === PaymentResult::PAID && $result->amountMinor >= $invoice->total_minor) {
            $this->settle($invoice, $result);

            return;
        }
        $last = count(RecheckCharge::DELAYS_MINUTES);
        if ($result->status === PaymentResult::PENDING && $try !== $last) {
            if ($try < $last) {
                RecheckCharge::dispatch($invoice->id, $reference, $try + 1)->delay(now()->addMinutes(RecheckCharge::DELAYS_MINUTES[$try]));
            }

            return; // a webhook nudge (try above the last) never counts as a failure
        }
        // Only one check may record the failure.
        if (HqInvoice::query()->whereKey($invoice->id)->where('pending_ref', $reference)->update(['pending_ref' => null]) !== 1) {
            return;
        }
        $invoice->refresh();
        $result = $result->status === PaymentResult::FAILED ? $result
            : new PaymentResult(PaymentResult::FAILED, 0, failure: 'We couldn’t confirm the payment with the bank, so nothing was taken.');
        if ($invoice->kind !== 'renewal') {
            // A change, add-on or credit bought just now simply didn't happen: nothing is owed.
            $invoice->forceFill(['status' => 'void', 'failure' => $result->failure])->save();
            $this->audit->record('hq.billing.failed', 'customer', $invoice->group_id, ['after' => ['invoice' => $invoice->number, 'kind' => $invoice->kind]]);
            $account = BillingAccount::query()->find($invoice->group_id);
            if ($account !== null) {
                Notification::route('mail', $account->email)->notify(new BillingNotice('failed', $this->billingUrl($invoice->group_id), (string) $invoice->number, $invoice->total_minor, null, false, $result->failure));
            }

            return;
        }
        $this->failed($invoice, $result);
    }

    /** The invoice a provider reference points to: ours ("id" or "id-aN"), or the provider's own payment id. */
    private function invoiceFor(?string $reference, ?string $providerRef): ?HqInvoice
    {
        if ($reference !== null) {
            $id = preg_replace('/-a\d+$/', '', $reference) ?? $reference;
            if (Str::isUuid($id)) {
                $invoice = HqInvoice::query()->find($id);
                if ($invoice !== null) {
                    return $invoice;
                }
            }
        }

        return $providerRef !== null ? HqInvoice::query()->where('provider_ref', $providerRef)->first() : null;
    }

    /**
     * Pay with another card, or set up a debit order. With money owing, it
     * pays the open invoice; otherwise a card is checked with R1, given back.
     */
    public function paymentMethod(string $groupId, string $method, string $returnUrl): string
    {
        $account = BillingAccount::query()->find($groupId) ?? throw new ProblemException(409, 'no-account', 'Choose a package first', 'Choose a package first.');
        $provider = $this->payments->for($method) ?? throw new ProblemException(422, 'method-unavailable', 'Not available yet', 'Paying this way isn’t switched on yet.');
        $owing = HqInvoice::query()->where('group_id', $groupId)->where('status', 'open')->where('attempts', '>', 0)->latest()->first();
        if ($owing !== null) {
            $owing->forceFill(['method' => $method])->save();

            return $provider->checkout($method, $owing->id, $owing->total_minor, $account->email, $returnUrl);
        }
        $reference = 'check-'.Str::lower(Str::random(24));
        $this->cache->put('billing-check:'.$reference, ['group' => $groupId, 'method' => $method], 3600);

        return $provider->checkout($method, $reference, $method === 'card' ? 100 : 0, $account->email, $returnUrl);
    }

    /**
     * Buys WhatsApp credit (Sprint 29D): charged to the saved card or debit
     * order at once, or on the provider's page the first time. VAT is added on
     * the invoice; the credit is before VAT. Automatic top-ups never redirect.
     *
     * @param  array<string, int>  $split  wallet (company id or "group") => cents
     * @return array{url?: string, done?: bool, message?: string, failed?: bool}
     */
    public function topUp(string $groupId, array $split, bool $automatic, string $returnUrl): array
    {
        $account = BillingAccount::query()->find($groupId);
        $total = array_sum($split);
        if ($total < 1) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose an amount.', ['errors' => ['split' => ['Choose an amount.']]]);
        }
        if ($account === null) {
            throw new ProblemException(409, 'no-account', 'Add your billing details first', 'Choose a package or add a card under Your package first; then top up here.');
        }
        $method = $account->method !== 'none' ? $account->method : 'card';
        $provider = $this->payments->for($method) ?? throw new ProblemException(422, 'method-unavailable', 'Not available yet', 'Paying this way isn’t switched on yet.');
        $today = $this->today();
        $invoice = $this->invoice($groupId, 'credit', $today, $today, [['description' => 'WhatsApp credit', 'quantity' => 1, 'unit_minor' => $total, 'amount_minor' => $total]], $total, null);
        $invoice->forceFill(['method' => $method, 'credit' => $split])->save();
        $token = $this->token($account, $method);
        if ($token !== null) {
            $result = $this->chargeNow($invoice, $provider, $method, $token, $account);
            if ($result->status === PaymentResult::PAID) {
                return ['done' => true, 'message' => 'Added '.Prices::money($total).' of WhatsApp credit. The invoice is on its way to '.$account->email.'.'];
            }
            if ($result->status === PaymentResult::PENDING) {
                return ['done' => true, 'message' => self::CONFIRMING];
            }
            if ($automatic) {
                $invoice->forceFill(['status' => 'void', 'failure' => $result->failure])->save();

                return ['failed' => true, 'message' => $result->failure ?? 'The card was declined.'];
            }
        } elseif ($automatic) {
            $invoice->forceFill(['status' => 'void'])->save();

            return ['failed' => true, 'message' => 'There’s no saved card or debit order.'];
        }

        return ['url' => $provider->checkout($method, $invoice->id, $invoice->total_minor, $account->email, $returnUrl)];
    }

    public function cancel(string $groupId, bool $cancel): void
    {
        $sub = Subscription::query()->where('group_id', $groupId)->first();
        if (! $this->paying($sub) || $sub === null) {
            throw new ProblemException(409, 'not-paying', 'Nothing to stop', 'There’s no paid package to stop.');
        }
        $sub->forceFill(['cancel_at_period_end' => $cancel])->save();
        $this->audit->record($cancel ? 'hq.billing.cancelled' : 'hq.billing.resumed', 'customer', $groupId);
    }

    public function invoicePdf(string $groupId, string $invoiceId): string
    {
        $invoice = HqInvoice::query()->where('group_id', $groupId)->findOrFail($invoiceId);

        return $this->pdf->render($invoice, BillingAccount::query()->findOrFail($groupId));
    }

    /**
     * The daily run: monthly charges, retries, and moving on after the grace days.
     *
     * @return array{charged: int, retried: int, ended: int}
     */
    public function runDue(): array
    {
        $today = $this->today();
        $counts = ['charged' => 0, 'retried' => 0, 'ended' => 0];
        $due = Subscription::query()->with('package')->where('status', 'active')->whereNotNull('next_charge_on')->where('next_charge_on', '<=', $today->toDateString())->get();
        foreach ($due as $sub) {
            if ($sub->cancel_at_period_end) {
                $this->endPaid($sub, 'cancelled');
                $counts['ended']++;

                continue;
            }
            $package = $sub->pending_package_id !== null ? Package::query()->findOrFail($sub->pending_package_id) : $sub->package;
            $seats = $sub->pending_seats ?? $sub->seats;
            if ($package === null) {
                continue;
            }
            $start = Carbon::parse($sub->next_charge_on?->toDateString());
            $end = Prices::periodEnd($start);
            $this->endAddons($sub->group_id, $start);
            $extra = $this->addons->lines($sub->group_id, $seats, $start, $end);
            $monthly = Prices::monthly($package, $seats) + array_sum(array_column($extra, 'amount_minor'));
            // Rewards come off the renewal on their own (Sprint 30D).
            $off = $this->rewards->offFor($sub->group_id, $monthly);
            $lines = [$this->line($package, $seats, $start, $end), ...$extra];
            if ($off['line'] !== null) {
                $lines[] = $off['line'];
            }
            $invoice = DB::transaction(function () use ($sub, $start, $end, $lines, $monthly, $off, $package, $seats): HqInvoice {
                $invoice = $this->invoice($sub->group_id, 'renewal', $start, $end, $lines, $monthly - $off['discount'],
                    ['package_id' => $package->id, 'seats' => $seats, 'new_period' => true]);
                $this->rewards->applied($invoice, $off['discount']);

                return $invoice;
            });
            $sub->forceFill(['next_charge_on' => null])->save(); // claimed: a second run the same day won't charge twice
            $this->charge($invoice);
            $counts['charged']++;
        }
        foreach (HqInvoice::query()->where('status', 'open')->where('attempts', '>', 0)->whereNull('pending_ref')->whereNotNull('next_attempt_on')->where('next_attempt_on', '<=', $today->toDateString())->get() as $invoice) {
            $this->charge($invoice);
            $counts['retried']++;
        }
        $grace = (int) config('uwh.subscriptions.grace_days', 14);
        foreach (Subscription::query()->where('status', 'past_due')->where('past_due_since', '<=', $today->copy()->subDays($grace)->toDateString())->get() as $sub) {
            foreach (HqInvoice::query()->where('group_id', $sub->group_id)->where('status', 'open')->get() as $open) {
                $open->forceFill(['status' => 'void', 'next_attempt_on' => null])->save();
                $this->rewards->returnFrom($open); // rewards used on an unpaid invoice go back
            }
            $this->endPaid($sub, 'unpaid');
            $counts['ended']++;
        }
        $this->warnExpiringCards($today);

        return $counts;
    }

    /**
     * Adds an add-on (Sprint 57H, ADR-0165). On a trial, or before paying, it's on straight away and
     * paid from the first charge. When paying, the days left in this month are charged now (to the
     * saved card, or on the provider's page) and it's on once paid. Adding one that was being
     * removed simply keeps it.
     *
     * @return array{url?: string, done?: bool, message: string}
     */
    public function addAddon(string $groupId, string $key, int $quantity, string $returnUrl): array
    {
        $addon = Addon::query()->where('key', $key)->where('status', Addon::STATUS_PUBLISHED)->first()
            ?? throw new ProblemException(404, 'not-found', 'Not available', 'That add-on isn’t on sale.');
        $sub = Subscription::query()->with('package')->where('group_id', $groupId)->first();
        if ($addon->module !== null && in_array($addon->module, $sub?->package->modules ?? [], true)) {
            throw new ProblemException(409, 'included', 'Already included', "{$addon->name} is already in your package.");
        }
        if ($sub !== null && $sub->status === 'past_due') {
            throw new ProblemException(409, 'pay-first', 'Pay what’s owing first', 'Pay the open invoice first; then you can add things.');
        }
        $quantity = $addon->pricing === Addon::FLAT ? max(1, min(100, $quantity)) : 1;
        $existing = SubscriptionAddon::query()->where('group_id', $groupId)->where('addon_id', $addon->id)->first();
        if ($existing !== null && ($existing->ends_on !== null || $existing->quantity === $quantity)) {
            $existing->forceFill(['ends_on' => null])->save();
            $this->audit->record('hq.billing.addon_kept', 'customer', $groupId, ['after' => ['addon' => $addon->key]]);

            return ['done' => true, 'message' => "{$addon->name} stays on."];
        }
        if (! $this->paying($sub) || $sub === null || $sub->period_start === null || $sub->next_charge_on === null) {
            $this->startAddon($groupId, $addon->id, $quantity);

            return ['done' => true, 'message' => "{$addon->name} is on. It’s paid with your package from your first payment."];
        }
        $seats = $sub->seats;
        $more = $addon->monthly($seats, $quantity) - ($existing !== null ? $addon->monthly($seats, $existing->quantity) : 0);
        $today = $this->today();
        $next = Carbon::parse($sub->next_charge_on->toDateString());
        $amount = $more > 0 ? Prices::prorate($more, Carbon::parse($sub->period_start->toDateString()), $next, $today) : 0;
        if ($amount === 0) {
            $this->startAddon($groupId, $addon->id, $quantity);

            return ['done' => true, 'message' => "{$addon->name} is on. It’s on your next invoice."];
        }
        $days = (int) $today->diffInDays($next);
        $line = ['description' => sprintf('Add-on: %s, %d days (%s to %s)', $addon->name, $days, $today->format('j M'), $next->copy()->subDay()->format('j M Y')),
            'quantity' => 1, 'unit_minor' => $amount, 'amount_minor' => $amount];
        $account = BillingAccount::query()->find($groupId) ?? throw new ProblemException(409, 'no-details', 'Add billing details', 'Pay for your package first, then add things to it.');
        $method = $account->method === 'debit_order' ? 'debit_order' : 'card';
        $provider = $this->payments->for($method) ?? throw new ProblemException(422, 'method-unavailable', 'Not available yet', 'Paying this way isn’t switched on yet.');
        $invoice = $this->invoice($groupId, 'addon', $today, $next->copy()->subDay(), [$line], $amount, ['addon_id' => $addon->id, 'quantity' => $quantity]);
        $invoice->forceFill(['method' => $method])->save();
        $token = $this->token($account, $method);
        if ($token !== null) {
            $result = $this->chargeNow($invoice, $provider, $method, $token, $account);
            if ($result->status === PaymentResult::PAID) {
                return ['done' => true, 'message' => "{$addon->name} is on. The invoice is on its way to {$account->email}."];
            }
            if ($result->status === PaymentResult::PENDING) {
                return ['done' => true, 'message' => self::CONFIRMING];
            }
        }

        return ['url' => $provider->checkout($method, $invoice->id, $invoice->total_minor, $account->email, $returnUrl), 'message' => 'Pay for the days left in this month.'];
    }

    /**
     * Buys a pack of AI credits (R2, ADR-0168): charged to the saved card at
     * once, or paid on the provider's page; the credits are added in the
     * workspace once paid. Packs and prices are HQ's (config uwh.ai.packs).
     *
     * @return array{url?: string, done?: bool, message: string}
     */
    public function buyAiCredits(string $groupId, int $credits, string $returnUrl): array
    {
        $packs = (array) config('uwh.ai.packs', []);
        $price = $packs[$credits] ?? throw new ProblemException(422, 'validation', 'Choose a pack', 'Choose one of the AI credit packs.', ['errors' => ['credits' => ['Choose one of the AI credit packs.']]]);
        $account = BillingAccount::query()->find($groupId) ?? throw new ProblemException(409, 'no-details', 'Add billing details', 'Choose a package and pay for it first, then buy AI credits.');
        $method = $account->method === 'debit_order' ? 'debit_order' : 'card';
        $provider = $this->payments->for($method) ?? throw new ProblemException(422, 'method-unavailable', 'Not available yet', 'Paying this way isn’t switched on yet.');
        $today = $this->today();
        $label = number_format($credits, 0, '.', ' ').' AI credits';
        $invoice = $this->invoice($groupId, 'ai-credit', $today, $today, [['description' => $label, 'quantity' => 1, 'unit_minor' => (int) $price, 'amount_minor' => (int) $price]], (int) $price, null);
        $invoice->forceFill(['method' => $method, 'credit' => ['ai' => $credits]])->save();
        $token = $this->token($account, $method);
        if ($token !== null) {
            $result = $this->chargeNow($invoice, $provider, $method, $token, $account);
            if ($result->status === PaymentResult::PAID) {
                return ['done' => true, 'message' => "Added {$label}. The invoice is on its way to {$account->email}."];
            }
            if ($result->status === PaymentResult::PENDING) {
                return ['done' => true, 'message' => self::CONFIRMING];
            }
        }

        return ['url' => $provider->checkout($method, $invoice->id, $invoice->total_minor, $account->email, $returnUrl), 'message' => "Pay for {$label}."];
    }

    /**
     * Removes an add-on: when paying it stays until the next charge (already paid for), otherwise it goes now.
     *
     * @return array{done: bool, message: string}
     */
    public function removeAddon(string $groupId, string $key): array
    {
        $row = SubscriptionAddon::query()->with('addon')->where('group_id', $groupId)->whereHas('addon', fn ($q) => $q->where('key', $key))->first()
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'You don’t have that add-on.');
        $sub = Subscription::query()->where('group_id', $groupId)->first();
        $name = $row->addon->name ?? $key;
        if ($this->paying($sub) && $sub?->next_charge_on !== null) {
            $row->forceFill(['ends_on' => $sub->next_charge_on->toDateString()])->save();
            $this->audit->record('hq.billing.addon_removed', 'customer', $groupId, ['after' => ['addon' => $key, 'ends_on' => $row->ends_on?->toDateString()]]);

            return ['done' => true, 'message' => sprintf('%s stays until %s, then it’s off your bill.', $name, $sub->next_charge_on->format('j M'))];
        }
        $row->delete();
        RefreshEntitlements::dispatch($groupId)->afterCommit();
        $this->audit->record('hq.billing.addon_removed', 'customer', $groupId, ['after' => ['addon' => $key]]);

        return ['done' => true, 'message' => "{$name} is off."];
    }

    private function startAddon(string $groupId, string $addonId, int $quantity): void
    {
        SubscriptionAddon::query()->updateOrCreate(['group_id' => $groupId, 'addon_id' => $addonId],
            ['quantity' => $quantity, 'started_on' => $this->today()->toDateString(), 'ends_on' => null]);
        $key = Addon::query()->whereKey($addonId)->value('key');
        $this->audit->record('hq.billing.addon_added', 'customer', $groupId, ['after' => ['addon' => $key, 'quantity' => $quantity]]);
        RefreshEntitlements::dispatch($groupId)->afterCommit();
    }

    /** Add-ons removed before this charge come off now. */
    private function endAddons(string $groupId, Carbon $on): void
    {
        $ended = SubscriptionAddon::query()->where('group_id', $groupId)->whereNotNull('ends_on')->where('ends_on', '<=', $on->toDateString())->delete();
        if ($ended > 0) {
            RefreshEntitlements::dispatch($groupId)->afterCommit();
        }
    }

    /** Charges an invoice to the saved card or debit order; a failure plans the next try. */
    private function charge(HqInvoice $invoice): void
    {
        if ($invoice->total_minor === 0) {
            // Rewards covered all of it: nothing to take from the card.
            $this->settle($invoice, new PaymentResult(PaymentResult::PAID, 0, 'rewards'));

            return;
        }
        $account = BillingAccount::query()->find($invoice->group_id);
        $method = $account->method ?? 'none';
        $token = $account !== null ? $this->token($account, $method) : null;
        $provider = $this->payments->for($method);
        $result = $token !== null && $provider !== null && $account !== null
            ? $provider->charge($method, $token, $invoice->id.'-a'.($invoice->attempts + 1), $invoice->total_minor, $account->email)
            : new PaymentResult(PaymentResult::FAILED, 0, failure: 'There’s no card or debit order to charge.');
        if ($result->status === PaymentResult::PAID) {
            $invoice->forceFill(['method' => $method])->save();
            $this->settle($invoice, $result);

            return;
        }
        if ($result->status === PaymentResult::PENDING) {
            // The answer got lost: the money may have gone. Never charge again until the provider says.
            $reference = $invoice->id.'-a'.($invoice->attempts + 1);
            $invoice->forceFill(['method' => $method, 'pending_ref' => $reference])->save();
            RecheckCharge::dispatch($invoice->id, $reference, 1)->delay(now()->addMinutes(RecheckCharge::DELAYS_MINUTES[0]));

            return;
        }
        $invoice->forceFill(['method' => $method])->save();
        $this->failed($invoice, $result);
    }

    /**
     * Charges the saved card now, as attempt 1 of a new invoice. Paid settles
     * it; a lost answer is checked again later (and must not send the owner to
     * the payment page, which could charge twice).
     */
    private function chargeNow(HqInvoice $invoice, PaymentProvider $provider, string $method, string $token, BillingAccount $account): PaymentResult
    {
        $reference = $invoice->id.'-a1';
        $result = $provider->charge($method, $token, $reference, $invoice->total_minor, $account->email);
        if ($result->status === PaymentResult::PAID) {
            $this->settle($invoice, $result);
        } elseif ($result->status === PaymentResult::PENDING) {
            $invoice->forceFill(['pending_ref' => $reference])->save();
            RecheckCharge::dispatch($invoice->id, $reference, 1)->delay(now()->addMinutes(RecheckCharge::DELAYS_MINUTES[0]));
        }

        return $result;
    }

    /** A try that didn't go through: plan the next one and tell the owner how to fix it. */
    private function failed(HqInvoice $invoice, PaymentResult $result): void
    {
        $account = BillingAccount::query()->find($invoice->group_id);
        $method = (string) ($invoice->method ?? $account->method ?? 'none');
        $attempts = $invoice->attempts + 1;
        $retryDays = (array) config('uwh.subscriptions.retry_days', [1, 3, 5]);
        $next = isset($retryDays[$attempts - 1]) ? $invoice->created_at->setTimezone(self::TZ)->startOfDay()->addDays((int) $retryDays[$attempts - 1]) : null;
        $invoice->forceFill(['attempts' => $attempts, 'failure' => $result->failure, 'next_attempt_on' => $next?->toDateString(), 'method' => $method])->save();

        $sub = Subscription::query()->where('group_id', $invoice->group_id)->first();
        if ($sub !== null && $sub->status !== 'past_due') {
            $this->accounts->subscribe($sub->group_id, $sub->package_id, $sub->seats, 'past_due', null);
            $sub->refresh()->forceFill(['past_due_since' => $this->today()->toDateString()])->save();
        }
        $this->audit->record('hq.billing.failed', 'customer', $invoice->group_id, ['after' => ['invoice' => $invoice->number, 'attempt' => $attempts]]);
        if ($account !== null) {
            $offerDebitOrder = $method === 'card' && $attempts >= 2 && $this->payments->for('debit_order') !== null;
            Notification::route('mail', $account->email)->notify(new BillingNotice($result->needsApproval ? 'approve' : 'failed', $this->billingUrl($invoice->group_id), $invoice->number, $invoice->total_minor, $next?->toDateString(), $offerDebitOrder, $result->failure));
        }
    }

    /** A payment went through: the invoice is paid, the card kept, the package applied. */
    private function settle(HqInvoice $invoice, PaymentResult $result): void
    {
        $paidNow = DB::transaction(function () use ($invoice, $result): bool {
            $locked = HqInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($locked->status === 'paid') {
                return false;
            }
            $locked->forceFill(['status' => 'paid', 'paid_at' => now(), 'provider_ref' => $result->providerRef, 'next_attempt_on' => null, 'failure' => null, 'pending_ref' => null])->save();
            $account = BillingAccount::query()->findOrFail($locked->group_id);
            $method = (string) $locked->method;
            if ($result->token !== null) {
                $account->forceFill($method === 'debit_order'
                    ? ['method' => 'debit_order', 'mandate_token' => $result->token, 'mandate_status' => 'active', 'mandate_label' => $result->label, 'provider' => $this->payments->name()]
                    : ['method' => 'card', 'card_token' => $result->token, 'card_label' => $result->label, 'provider' => $this->payments->name(),
                        'card_expires_on' => self::expiryDate($result->expires)])->save();
            }
            $change = $locked->change;
            if (isset($change['addon_id'])) { // Sprint 57H: an add-on paid for the days left
                $this->startAddon($locked->group_id, (string) $change['addon_id'], (int) ($change['quantity'] ?? 1));
            } elseif ($change !== null) {
                $this->accounts->subscribe($locked->group_id, $change['package_id'], $change['seats'], 'active', null);
                $fields = ['pending_package_id' => null, 'pending_seats' => null, 'past_due_since' => null];
                if ($change['new_period']) {
                    $fields += ['period_start' => $locked->period_start->toDateString(), 'next_charge_on' => $locked->period_end->copy()->addDay()->toDateString(), 'cancel_at_period_end' => false];
                }
                Subscription::query()->where('group_id', $locked->group_id)->firstOrFail()->forceFill($fields)->save();
            }
            $credit = $locked->credit;
            if (isset($credit['ai'])) { // R2: a pack of AI credits
                PushAiCredits::dispatch($locked->group_id, $locked->id, (int) $credit['ai'])->afterCommit();
            } elseif ($credit !== null) {
                DB::afterCommit(fn () => $this->customers->pushCredit($locked->group_id, $locked->id, $credit));
            }
            $this->audit->record('hq.billing.paid', 'customer', $locked->group_id, ['after' => ['invoice' => $locked->number, 'total' => $locked->total_minor]]);
            // Sprint 46A: the partner who brought this customer earns their share.
            $this->commissions->invoicePaid($locked);
            $invoice->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
        if ($paidNow) {
            $account = BillingAccount::query()->findOrFail($invoice->group_id);
            Notification::route('mail', $account->email)->notify(new BillingNotice('paid', $this->billingUrl($invoice->group_id), $invoice->number, $invoice->total_minor, pdf: $this->pdf->render($invoice, $account)));
        }
    }

    /** @return array{status: string, message: string} */
    private function confirmCheck(string $groupId, string $reference, string $method): array
    {
        $provider = $this->payments->for($method);
        $result = $provider?->verify($method, $reference) ?? new PaymentResult(PaymentResult::PENDING, 0);
        if ($result->status !== PaymentResult::PAID || $result->token === null) {
            return ['status' => $result->status, 'message' => $result->failure ?? 'We’re waiting for the bank to confirm.'];
        }
        BillingAccount::query()->findOrFail($groupId)->forceFill($method === 'debit_order'
            ? ['method' => 'debit_order', 'mandate_token' => $result->token, 'mandate_status' => 'active', 'mandate_label' => $result->label, 'provider' => $this->payments->name()]
            : ['method' => 'card', 'card_token' => $result->token, 'card_label' => $result->label, 'provider' => $this->payments->name(),
                'card_expires_on' => self::expiryDate($result->expires)])->save();
        if ($method === 'card' && $result->amountMinor > 0) {
            $provider?->refund($reference);
        }
        $this->cache->forget('billing-check:'.$reference);
        $this->audit->record('hq.billing.method_changed', 'customer', $groupId, ['after' => ['method' => $method]]);

        return ['status' => 'paid', 'message' => $method === 'card' ? 'Card saved. The R1 check is given back.' : 'Debit order set up.'];
    }

    /** The paid package ends: the after-trial package keeps the work and access to it. */
    private function endPaid(Subscription $sub, string $why): void
    {
        $after = $this->signUps->afterTrialPackage();
        if ($after !== null) {
            $this->accounts->subscribe($sub->group_id, $after->id, max($sub->seats, $after->min_seats), 'active', null);
        } else {
            $this->accounts->subscribe($sub->group_id, $sub->package_id, $sub->seats, 'cancelled', null);
        }
        $sub->refresh()->forceFill(['next_charge_on' => null, 'period_start' => null, 'pending_package_id' => null, 'pending_seats' => null, 'cancel_at_period_end' => false, 'past_due_since' => null])->save();
        $this->audit->record('hq.billing.ended', 'customer', $sub->group_id, ['after' => ['why' => $why, 'package' => $after?->key]]);
        $account = BillingAccount::query()->find($sub->group_id);
        if ($account !== null) {
            // No free package to land on: the workspace is cancelled; 53I's emails come before anything is deleted.
            $kind = $after === null ? 'cancelled' : ($why === 'unpaid' ? 'ended-unpaid' : 'ended');
            Notification::route('mail', $account->email)->notify(new BillingNotice($kind, $this->billingUrl($sub->group_id), detail: $after?->name));
        }
    }

    /**
     * @return array{when: 'now'|'next_charge', subtotal: int, start: Carbon, end: Carbon, lines: list<array{description: string, quantity: int, unit_minor: int, amount_minor: int}>, new_period: bool, explain: string}
     */
    private function plan(?Subscription $sub, Package $package, int $seats, Carbon $today, ?string $groupId = null): array
    {
        $seats = max($seats, $package->min_seats);
        $monthly = Prices::monthly($package, $seats);
        if (! $this->paying($sub) || $sub === null || $sub->package === null || $sub->period_start === null || $sub->next_charge_on === null) {
            $end = Prices::periodEnd($today);
            // Add-ons start paying with the package (Sprint 57H).
            $extra = $groupId !== null ? $this->addons->lines($groupId, $seats, $today, $end) : [];
            $monthly += array_sum(array_column($extra, 'amount_minor'));

            return ['when' => 'now', 'subtotal' => $monthly, 'start' => $today, 'end' => $end, 'lines' => [$this->line($package, $seats, $today, $end), ...$extra], 'new_period' => true,
                'explain' => sprintf('%s now, then the same on the %s of each month.', Prices::money($monthly + $this->vatOn($monthly)), $end->copy()->addDay()->format('jS'))];
        }
        $current = Prices::monthly($sub->package, $sub->seats);
        $next = Carbon::parse($sub->next_charge_on->toDateString());
        if ($monthly <= $current) {
            return ['when' => 'next_charge', 'subtotal' => 0, 'start' => $next, 'end' => $next, 'lines' => [], 'new_period' => false,
                'explain' => sprintf('Nothing to pay now. From %s: %s for %d people, %s a month.', $next->format('j M'), $package->name, $seats, Prices::money($monthly + $this->vatOn($monthly)))];
        }
        $amount = Prices::prorate($monthly - $current, Carbon::parse($sub->period_start->toDateString()), $next, $today);
        $days = (int) $today->diffInDays($next);
        $line = ['description' => sprintf('Change to %s for %d people, %d days (%s to %s)', $package->name, $seats, $days, $today->format('j M'), $next->copy()->subDay()->format('j M Y')),
            'quantity' => 1, 'unit_minor' => $amount, 'amount_minor' => $amount];

        return ['when' => 'now', 'subtotal' => $amount, 'start' => $today, 'end' => $next->copy()->subDay(), 'lines' => [$line], 'new_period' => false,
            'explain' => sprintf('%s now for the %d days left, then %s a month from %s.', Prices::money($amount + $this->vatOn($amount)), $days, Prices::money($monthly + $this->vatOn($monthly)), $next->format('j M'))];
    }

    /** @return array{description: string, quantity: int, unit_minor: int, amount_minor: int} */
    private function line(Package $package, int $seats, Carbon $start, Carbon $end): array
    {
        $seats = max($seats, $package->min_seats);

        return ['description' => sprintf('%s for %d people, %s to %s', $package->name, $seats, $start->format('j M'), $end->format('j M Y')),
            'quantity' => $seats, 'unit_minor' => $package->price_per_seat_minor, 'amount_minor' => Prices::monthly($package, $seats)];
    }

    /**
     * @param  list<array{description: string, quantity: int, unit_minor: int, amount_minor: int}>  $lines
     * @param  array<string, mixed>|null  $change
     */
    private function invoice(string $groupId, string $kind, Carbon $start, Carbon $end, array $lines, int $subtotal, ?array $change): HqInvoice
    {
        $vat = $this->vatOn($subtotal);

        // Tax invoices are numbered per year without gaps (Sprint 52 fix): a database sequence skips
        // numbers when a transaction rolls back, so the next number is counted under a lock instead.
        return DB::transaction(function () use ($groupId, $kind, $start, $end, $lines, $change, $subtotal, $vat): HqInvoice {
            DB::select('select pg_advisory_xact_lock(4801)');
            $prefix = 'UWH-'.$this->today()->year.'-';
            $next = HqInvoice::query()->where('number', 'like', $prefix.'%')->count() + 1;
            $invoice = HqInvoice::create([
                'group_id' => $groupId, 'kind' => $kind,
                'period_start' => $start->toDateString(), 'period_end' => $end->toDateString(), 'lines' => $lines, 'change' => $change,
                'subtotal_minor' => $subtotal, 'vat_minor' => $vat, 'total_minor' => $subtotal + $vat, 'status' => 'open',
            ]);
            $invoice->forceFill(['number' => $prefix.str_pad((string) $next, 6, '0', STR_PAD_LEFT)])->save();

            return $invoice;
        });
    }

    private function package(string $key, int $seats): Package
    {
        $package = Package::query()->where('key', $key)->where('status', Package::STATUS_PUBLISHED)->orderByDesc('version')->first();
        if ($package === null) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose a package that is on sale.', ['errors' => ['package' => ['Choose a package that is on sale.']]]);
        }
        if ($seats < 1 || $seats > 10000) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose how many people.', ['errors' => ['seats' => ['Choose how many people.']]]);
        }

        return $package;
    }

    private function paying(?Subscription $sub): bool
    {
        return $sub !== null && $sub->next_charge_on !== null && in_array($sub->status, ['active', 'past_due'], true)
            || ($sub !== null && $sub->status === 'past_due');
    }

    private function token(BillingAccount $account, string $method): ?string
    {
        // A card saved with another provider (HQ switched Paystack ↔ Stripe, or test ↔ live) can't
        // be charged here: the customer pays once on the new provider's page, which saves it again.
        if ($account->provider !== null && $account->provider !== $this->payments->name()) {
            return null;
        }

        return match ($method) {
            'card' => $account->card_token,
            'debit_order' => $account->mandate_status === 'active' ? $account->mandate_token : null,
            default => null,
        };
    }

    /** @return array{subtotal: int, vat: int, total: int} */
    private function amounts(int $subtotal): array
    {
        $vat = $this->vatOn($subtotal);

        return ['subtotal' => $subtotal, 'vat' => $vat, 'total' => $subtotal + $vat];
    }

    private function vatOn(int $subtotal): int
    {
        return $this->registered() ? Prices::vat($subtotal) : 0;
    }

    private function registered(): bool
    {
        return $this->settings->value('billing.seller_vat_number') !== '';
    }

    /** The customer's own Settings → Billing page. */
    /** One word for an invoice, the same in HQ and in the workspace. */
    public static function state(HqInvoice $i): string
    {
        return match (true) {
            $i->disputed_at !== null => 'chargeback',
            $i->status === 'refunded' => 'refunded',
            $i->status === 'paid' && $i->refunded_minor > 0 => 'part_refunded',
            $i->status === 'paid' => 'paid',
            $i->status === 'open' && $i->pending_ref !== null => 'confirming',
            $i->status === 'open' => 'not_paid',
            default => 'cancelled',
        };
    }

    /**
     * A customer's billing for HQ staff (R1): how they pay, what's owed and
     * being retried, and every invoice with refunds and chargebacks.
     *
     * @return array<string, mixed>
     */
    public function forHq(string $groupId): array
    {
        $sub = Subscription::query()->with('package')->where('group_id', $groupId)->first();
        $account = BillingAccount::query()->find($groupId);
        $owing = HqInvoice::query()->where('group_id', $groupId)->where('status', 'open')->where(fn ($q) => $q->where('attempts', '>', 0)->orWhereNotNull('pending_ref'))->latest()->first();

        return [
            'status' => $sub?->status, 'package' => $sub?->package?->name, 'seats' => $sub?->seats, 'next_charge_on' => $sub?->next_charge_on?->toDateString(),
            'cancel_at_period_end' => (bool) $sub?->cancel_at_period_end, 'past_due_since' => $sub?->past_due_since?->toDateString(),
            'method' => $account->method ?? 'none', 'card' => $account?->card_label, 'card_expires_on' => $account?->card_expires_on?->toDateString(),
            'debit_order' => $account?->mandate_label, 'provider' => $account?->provider, 'email' => $account?->email,
            'owing' => $owing !== null ? ['number' => $owing->number, 'total' => $owing->total_minor, 'attempts' => $owing->attempts, 'next_attempt_on' => $owing->next_attempt_on?->toDateString(),
                'failure' => $owing->failure, 'confirming' => $owing->pending_ref !== null] : null,
            'invoices' => array_values(HqInvoice::query()->where('group_id', $groupId)->where(fn ($q) => $q->where('status', '<>', 'open')->orWhere('attempts', '>', 0)->orWhereNotNull('pending_ref'))
                ->whereNotNull('number')->orderByDesc('created_at')->limit(24)->get()
                ->map(fn (HqInvoice $i): array => ['id' => $i->id, 'number' => $i->number, 'date' => $i->created_at->setTimezone(self::TZ)->toDateString(), 'kind' => $i->kind,
                    'total' => $i->total_minor, 'refunded' => $i->refunded_minor, 'state' => self::state($i), 'method' => $i->method, 'failure' => $i->failure])->all()),
        ];
    }

    /** "2028-11" → 30 Nov 2028, the last day the card works. */
    private static function expiryDate(?string $expires): ?string
    {
        return $expires !== null && preg_match('/^\d{4}-\d{2}$/', $expires) === 1 ? Carbon::parse($expires.'-01')->endOfMonth()->toDateString() : null;
    }

    /**
     * Owners whose saved card stops working before the next charge get one
     * email a few weeks ahead (R1), with a link to put in the new card.
     */
    private function warnExpiringCards(Carbon $today): void
    {
        $soon = $today->copy()->addDays(30)->toDateString();
        $accounts = BillingAccount::query()->where('method', 'card')->whereNotNull('card_expires_on')->where('card_expires_on', '<=', $soon)
            ->where('card_expires_on', '>=', $today->copy()->subDays(1)->toDateString())
            ->where(fn ($q) => $q->whereNull('card_expiry_warned_for')->orWhereColumn('card_expiry_warned_for', '<>', 'card_expires_on'))->get();
        foreach ($accounts as $account) {
            $sub = Subscription::query()->where('group_id', $account->group_id)->first();
            if ($sub === null || $sub->next_charge_on === null || $sub->cancel_at_period_end || $sub->next_charge_on->toDateString() <= (string) $account->card_expires_on?->toDateString()) {
                continue;
            }
            $account->forceFill(['card_expiry_warned_for' => $account->card_expires_on?->toDateString()])->save();
            Notification::route('mail', $account->email)->notify(new BillingNotice('card-expiring', $this->billingUrl($account->group_id), detail: (string) $account->card_label,
                nextTry: $sub->next_charge_on->toDateString()));
        }
    }

    private function billingUrl(string $groupId): string
    {
        $host = $this->customers->find($groupId)->primaryHost ?? ('app.'.config('uwh.platform_domain'));
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/settings/plan';
    }

    private function today(): Carbon
    {
        return Carbon::parse(Carbon::now(self::TZ)->toDateString());
    }
}

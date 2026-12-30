<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Billing\Models\InvoiceLink;
use App\Modules\Billing\Models\PaymentAttempt;
use App\Modules\Integrations\Contracts\PaymentLinks;
use App\Modules\Integrations\Contracts\PaymentRequest;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Money\Vat;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The client's invoice page (Sprint 22D): see the invoice and what's owed,
 * pay online through the company's connected provider, or pay by EFT with
 * the reference. Payment is confirmed by the provider, never by the browser.
 */
final readonly class PublicInvoices
{
    public function __construct(
        private TenantContextManager $tenancy,
        private Organisations $organisations,
        private BillingSettings $settings,
        private PaymentLinks $payments,
        private Payments $ledger,
        private InvoiceSending $sending,
        private DocumentPdf $pdf,
    ) {}

    /**
     * @template T
     *
     * @param  \Closure(InvoiceLink, Invoice): T  $work
     * @return T
     */
    public function withLink(string $token, \Closure $work): mixed
    {
        return $this->inWorkspace(function () use ($token, $work): mixed {
            $link = strlen($token) === 48 ? InvoiceLink::query()->where('token_hash', hash('sha256', $token))->first() : null;
            $invoice = $link !== null ? Invoice::query()->find($link->invoice_id) : null;
            if ($link === null || $invoice === null || $invoice->status !== Invoice::ISSUED) {
                throw new ProblemException(404, 'link-not-found', 'Link not found', 'This invoice link isn’t valid. Check the message you received, or ask for a new link.');
            }

            return $work($link, $invoice);
        });
    }

    /** @return array<string, mixed> */
    public function show(string $token): array
    {
        return $this->withLink($token, function (InvoiceLink $link, Invoice $invoice): array {
            $link->forceFill(['views' => $link->views + 1, 'last_viewed_at' => Carbon::now()])->save();

            return $this->present($invoice);
        });
    }

    public function pdf(string $token): string
    {
        return $this->withLink($token, function (InvoiceLink $l, Invoice $invoice): string {
            $brand = $this->organisations->mailBrand($invoice->company_id);

            return $this->pdf->invoice($invoice, $this->settings->for($invoice->company_id), ['name' => $brand->name, 'color' => $brand->toView()['color']], null);
        });
    }

    /** Starts an online payment of what's owed; returns where to send the payer. */
    public function pay(string $token, string $provider, ?string $email): string
    {
        return $this->withLink($token, function (InvoiceLink $l, Invoice $invoice) use ($token, $provider, $email): string {
            $owed = Payments::balance($invoice);
            if ($owed === 0) {
                throw new ProblemException(409, 'paid', 'Already paid', 'This invoice is already paid. Thank you.');
            }
            if (! in_array($provider, $this->payments->available($invoice->company_id, $invoice->currency), true)) {
                throw new ProblemException(422, 'not-connected', 'Not available', 'That way of paying isn’t available. Choose another, or pay by EFT.');
            }
            $email ??= $invoice->bill_to['email'] ?? null;
            $attempt = PaymentAttempt::query()->create(['company_id' => $invoice->company_id, 'invoice_id' => $invoice->id, 'provider' => $provider,
                'reference' => 'UWH-'.Str::upper(Str::random(20)), 'amount_minor' => $owed, 'status' => 'pending', 'payer_email' => $email]);
            $page = $this->sending->webUrl($invoice->company_id, '/i/'.$token);

            $started = $this->payments->start($invoice->company_id, $provider, new PaymentRequest(
                $attempt->reference, $owed, $invoice->currency, 'Invoice '.$invoice->number.' from '.$this->sending->companyName($invoice), $email,
                $page.'?paid='.$attempt->reference, $page.'?cancelled=1',
                $this->sending->webUrl($invoice->company_id, '/api/v1/billing/webhooks/'.$provider.'/'.$attempt->id),
                $this->sending->webUrl($invoice->company_id, '/api/v1/billing/webhooks/'.$provider),
            ));
            if ($started->providerReference !== null) {
                $attempt->forceFill(['provider_reference' => mb_substr($started->providerReference, 0, 255)])->save();
            }

            return $started->url;
        });
    }

    /**
     * The payer came back from the provider: ask the provider what happened.
     *
     * @return array<string, mixed>
     */
    public function returned(string $token, string $reference): array
    {
        return $this->withLink($token, function (InvoiceLink $l, Invoice $invoice) use ($reference): array {
            $attempt = PaymentAttempt::query()->where('invoice_id', $invoice->id)->where('reference', $reference)->first();
            if ($attempt instanceof PaymentAttempt && $attempt->status === 'pending') {
                $this->ledger->fromProvider($attempt, $this->payments->verify($invoice->company_id, $attempt->provider, $attempt->reference, $attempt->provider_reference));
            }

            return $this->present($invoice->refresh()) + ['attempt' => $attempt instanceof PaymentAttempt ? $attempt->refresh()->status : null];
        });
    }

    /**
     * A provider's notification: to the attempt's own address, or to the
     * company's address for providers with one webhook per account.
     *
     * @param  array<string, string>  $fields
     * @param  array<string, string>  $headers
     */
    public function notified(string $provider, ?string $attemptId, array $fields, string $raw, array $headers): bool
    {
        return $this->inWorkspace(function () use ($provider, $attemptId, $fields, $raw, $headers): bool {
            // Per-payment addresses name the attempt; account-wide webhooks are matched by the provider's reference (Sprint 56B).
            $attempt = null;
            if ($attemptId !== null) {
                $attempt = PaymentAttempt::query()->where('provider', $provider)->find($attemptId);
            } else {
                $hint = $this->payments->lookup($provider, $fields, $raw);
                $attempt = isset($hint['reference']) ? PaymentAttempt::query()->where('provider', $provider)->where('reference', $hint['reference'])->first() : null;
                if (! $attempt instanceof PaymentAttempt && isset($hint['provider_reference'])) {
                    $attempt = PaymentAttempt::query()->where('provider', $provider)->where('provider_reference', $hint['provider_reference'])->first();
                }
            }
            if (! $attempt instanceof PaymentAttempt) {
                return false;
            }
            $result = $this->payments->notification($attempt->company_id, $provider, $fields, $raw, $headers);
            if ($result === null || $result->reference !== $attempt->reference) {
                return false;
            }
            $this->ledger->fromProvider($attempt, $result);

            return true;
        });
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    private function inWorkspace(\Closure $work): mixed
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');

        return $this->tenancy->run(new TenantContext($context->groupId, $this->organisations->companyIds()), $work);
    }

    /** @return array<string, mixed> */
    private function present(Invoice $i): array
    {
        $s = $this->settings->for($i->company_id);
        $brand = $this->organisations->mailBrand($i->company_id);
        $owed = Payments::balance($i);

        return [
            'number' => $i->number, 'title' => $i->title, 'issued_on' => $i->issued_on->toDateString(), 'due_on' => $i->due_on?->toDateString(),
            'overdue' => $owed > 0 && $i->due_on !== null && $i->due_on->lt(Quotes::today()),
            'company' => ['name' => $s->legal_name ?? $brand->name, 'logo_url' => $brand->logoUrl, 'color' => $brand->toView()['color'], 'address' => $s->address,
                'vat_number' => $i->vat_registered ? $s->vat_number : null, 'email' => $s->email, 'phone' => $s->phone],
            'bill_to' => array_merge(array_fill_keys(Quotes::BILL_TO, null), $i->bill_to),
            'vat_registered' => $i->vat_registered, 'vat_rate_bp' => Vat::standardRate(), 'prices_include_vat' => $i->prices_include_vat,
            'lines' => array_values(InvoiceLine::query()->where('invoice_id', $i->id)->orderBy('position')->get()->map(fn (InvoiceLine $l): array => [
                'id' => $l->id, 'kind' => $l->kind, 'description' => $l->description, 'quantity_milli' => $l->quantity_milli, 'unit' => $l->unit,
                'unit_price_minor' => $l->unit_price_minor, 'discount_bp' => $l->discount_bp, 'vat_code' => $l->vat_code,
                'net_minor' => $l->net_minor, 'vat_minor' => $l->vat_minor, 'total_minor' => $l->total_minor,
            ])->all()),
            'totals' => ['subtotal_minor' => $i->subtotal_minor, 'vat_minor' => $i->vat_minor, 'total_minor' => $i->total_minor],
            'owed_minor' => $owed, 'paid_minor' => $i->total_minor - $owed,
            'pay_with' => $owed > 0 ? $this->payments->available($i->company_id, $i->currency) : [],
            'bank_details' => $s->bank_details, 'reference' => $i->number,
            'notes' => $i->notes, 'terms' => $i->terms,
        ];
    }
}

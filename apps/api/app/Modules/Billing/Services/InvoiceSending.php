<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Mail\DocumentEmail;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLink;
use App\Modules\Billing\Permissions;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use Illuminate\Support\Str;

/**
 * Sending an issued invoice to the client (Sprint 22D): by email with the
 * PDF, by WhatsApp, or as a link. Every link opens the client's invoice page,
 * where they can pay online or see the bank details.
 */
final readonly class InvoiceSending
{
    public function __construct(
        private BillingAccess $access,
        private BillingSettings $settings,
        private CompanyMail $mail,
        private WhatsAppActions $whatsapp,
        private Organisations $organisations,
        private DocumentPdf $pdf,
        private AuditTrail $audit,
    ) {}

    /** @return array{url: string, invoice_id: string} */
    public function send(Invoice $invoice, string $channel, ?string $to, ?string $message): array
    {
        $this->access->assert(Permissions::MANAGE, $invoice->company_id, 'You can’t send this company’s invoices.');
        if ($invoice->status !== Invoice::ISSUED || $invoice->kind !== Invoice::INVOICE) {
            throw new ProblemException(409, 'not-issued', 'Issue it first', 'Issue the invoice before sending it, so it has its number.');
        }
        if ($channel === 'whatsapp' && ! $this->whatsapp->available($invoice->company_id)) {
            throw new ProblemException(422, 'no-whatsapp', 'WhatsApp isn’t connected', 'Connect a WhatsApp number on the Integrations page first, or send the invoice by email.');
        }
        $url = $this->link($invoice, $channel, $to, $this->access->userId());
        $owed = Payments::balance($invoice);
        $client = (string) ($invoice->bill_to['name'] ?? 'there');
        $company = $this->companyName($invoice);
        $due = $invoice->due_on?->format('j F Y');
        if ($channel === 'email') {
            $this->email($invoice, (string) $to, "Invoice {$invoice->number} from {$company}",
                ["{$company} sent you invoice {$invoice->number} for ".Payments::rand($owed).($due !== null ? ", due {$due}." : '.'), 'You can pay it online or by EFT from the invoice page.'],
                $message, 'View and pay the invoice', $url, true);
        }
        if ($channel === 'whatsapp') {
            $body = "Hi {$client}, here’s invoice {$invoice->number} from {$company} for ".Payments::rand($owed).($due !== null ? ", due {$due}" : '').'.'
                .($message !== null && trim($message) !== '' ? "\n\n".mb_substr(trim($message), 0, 500) : '')."\n\nView and pay it here: {$url}";
            if (! $this->whatsapp->message($invoice->company_id, (string) $to, $body, (string) config('uwh.billing.whatsapp_invoice_template', 'uwh_invoice'),
                [$client, (string) $invoice->number, $company, Payments::rand($owed), $url])) {
                throw new ProblemException(422, 'whatsapp-failed', 'WhatsApp didn’t send', 'WhatsApp didn’t accept the message. Check the number, or send the invoice by email.');
            }
        }
        $this->audit->record('billing.invoice.sent', 'invoice', $invoice->id, $invoice->company_id, ['after' => ['channel' => $channel]]);

        return ['url' => $url, 'invoice_id' => $invoice->id];
    }

    /** A new personal link to the client's invoice page. */
    public function link(Invoice $invoice, string $channel, ?string $recipient, ?string $by): string
    {
        $token = Str::random(48);
        InvoiceLink::query()->create(['company_id' => $invoice->company_id, 'invoice_id' => $invoice->id, 'token_hash' => hash('sha256', $token),
            'channel' => $channel, 'recipient' => $recipient, 'created_by' => $by]);

        return $this->webUrl($invoice->company_id, '/i/'.$token);
    }

    /** @param list<string> $lines */
    public function email(Invoice $invoice, string $to, string $subject, array $lines, ?string $message, string $button, string $url, bool $attachPdf): void
    {
        $settings = $this->settings->for($invoice->company_id);
        $brand = $this->organisations->mailBrand($invoice->company_id);
        $pdf = $attachPdf ? $this->pdf->invoice($invoice, $settings, ['name' => $brand->name, 'color' => $brand->toView()['color']], null) : null;
        $this->mail->mailer($invoice->company_id)->to($to)->send(new DocumentEmail('invoice', $subject, $this->companyName($invoice), (string) $invoice->number,
            (string) ($invoice->bill_to['name'] ?? 'there'), $lines, $message, $button, $url, $brand->toView()['color'], $pdf, $this->mail->from($invoice->company_id)));
    }

    public function companyName(Invoice $invoice): string
    {
        return $this->settings->for($invoice->company_id)->legal_name ?? $this->organisations->mailBrand($invoice->company_id)->name;
    }

    public function webUrl(string $companyId, string $path): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').$path;
    }
}

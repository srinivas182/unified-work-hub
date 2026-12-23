<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Inbox\Contracts\InboundEmail;
use App\Modules\Inbox\Contracts\InboundMailHandler;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/**
 * Email to a company's (or the group's) invoice address (Sprint 23C). A reply
 * to one of our questions lands on its invoice; every PDF or photo attached
 * becomes an invoice to check. The same email arriving twice is kept once.
 */
final readonly class InvoiceInbox implements InboundMailHandler
{
    public function __construct(private TenantContextManager $tenancy, private Organisations $organisations, private SupplierInvoices $invoices) {}

    public function handles(string $token): bool
    {
        return InvoiceAddresses::find($token) !== null;
    }

    public function receive(string $token, string $recipient, InboundEmail $email): void
    {
        $address = InvoiceAddresses::find($token);
        if ($address === null || $email->fromEmail === '' || $email->automated) {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($address->group_id), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($address->group_id, $companies), function () use ($address, $email): void {
            if ($email->messageId !== null && SupplierInvoice::query()->where('message_id', $email->messageId)->exists()) {
                return;
            }
            $answering = $this->invoices->answering($email->inReplyTo, $email->references, $email->subject);
            if ($answering !== null && trim((string) $email->text) !== '') {
                $this->invoices->supplierWrote($answering, $email->fromName ?? $email->fromEmail, self::newPart((string) $email->text), $email->messageId);
            }
            foreach ($email->attachments as $a) {
                if (isset(Photos::TYPES[$a['mime']]) && strlen($a['content']) > 0) {
                    $this->invoices->take($address->company_id, 'email', $a['name'], $a['mime'], $a['content'], $email->fromEmail, $email->fromName, $email->subject,
                        $email->messageId, null, null, $address->company_id);
                }
            }
        });
    }

    /** The reply without the quoted email under it. */
    public static function newPart(string $text): string
    {
        $out = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (preg_match('/^\s*>/', $line) === 1 || preg_match('/^On .+wrote:\s*$/', trim($line)) === 1 || trim($line) === '-----Original Message-----') {
                break;
            }
            $out[] = $line;
        }

        return trim(implode("\n", $out)) ?: trim($text);
    }
}

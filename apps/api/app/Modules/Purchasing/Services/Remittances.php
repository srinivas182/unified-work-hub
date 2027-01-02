<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Billing\Contracts\BusinessDirectory;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Models\Supplier;
use App\Support\Mail\DocumentEmail;
use Carbon\CarbonImmutable;

/**
 * "We've paid you" emails to suppliers (Sprint R3, ADR-0169): one email per
 * supplier listing the invoices paid, the amount and the date, from the
 * company. Made-up and test addresses are skipped by the mailer (ADR-0166).
 */
final readonly class Remittances
{
    public function __construct(private CompanyMail $mail, private BusinessDirectory $business, private Organisations $organisations) {}

    /**
     * @param  list<array{number: string|null, amount_minor: int, paid_on: string}>  $paid
     * @return bool whether an email went (false when there's no address to send to)
     */
    public function send(string $companyId, ?string $supplierId, ?string $fallbackEmail, ?string $fallbackName, array $paid, ?string $reference): bool
    {
        $supplier = $supplierId !== null ? Supplier::query()->find($supplierId) : null;
        $to = ($supplier instanceof Supplier ? $supplier->email : null) ?? $fallbackEmail;
        if ($to === null || $paid === []) {
            return false;
        }
        $company = $this->business->details($companyId)->name;
        $total = array_sum(array_column($paid, 'amount_minor'));
        $lines = ["{$company} has paid you ".self::rand($total).'.'];
        foreach ($paid as $p) {
            $lines[] = ($p['number'] !== null ? "Invoice {$p['number']}" : 'Your invoice').': '.self::rand($p['amount_minor']).', paid on '.CarbonImmutable::parse($p['paid_on'])->format('j M Y').'.';
        }
        if ($reference !== null && trim($reference) !== '') {
            $lines[] = 'Bank reference: '.trim($reference).'.';
        }
        $lines[] = 'It can take a day or two to show in your account.';
        $first = $paid[0]['number'];
        $subject = count($paid) === 1 && $first !== null ? "Payment for invoice {$first}" : "Payment from {$company}";
        $name = $supplier instanceof Supplier ? ($supplier->contact_name ?? $supplier->name) : ($fallbackName ?? 'there');
        $this->mail->mailer($companyId)->to($to)->send(new DocumentEmail('remittance', $subject, $company, 'Remittance', $name, $lines, null, null, null,
            $this->organisations->mailBrand($companyId)->toView()['color'], null, $this->mail->from($companyId)));

        return true;
    }

    public static function rand(int $minor): string
    {
        return 'R '.number_format($minor / 100, 2, '.', ' ');
    }
}

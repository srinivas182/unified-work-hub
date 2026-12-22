<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Contracts;

use Illuminate\Contracts\Mail\Mailer;

/**
 * How a company sends email to clients and suppliers (quotes, invoices,
 * reminders): through its own mail server or email service when it connected
 * one on the Integrations page, otherwise through the platform's.
 */
interface CompanyMail
{
    public function mailer(?string $companyId): Mailer;

    /**
     * The address and name the company sends from, when it set its own.
     *
     * @return array{address: string, name: string|null}|null
     */
    public function from(?string $companyId): ?array;
}

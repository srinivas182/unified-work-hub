<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Contracts;

use App\Support\Http\ProblemException;

/**
 * Buying WhatsApp credit through the workspace's billing at HQ (Sprint 29D).
 * VAT is added on the invoice; the credit itself is before VAT.
 */
interface CreditTopUps
{
    /**
     * @param  array<string, int>  $split  wallet key (company id, or "group") => cents
     * @return array{url?: string, done?: bool, message?: string, failed?: bool}
     *
     * @throws ProblemException
     */
    public function topUp(array $split, bool $automatic): array;
}

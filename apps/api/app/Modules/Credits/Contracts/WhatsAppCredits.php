<?php

declare(strict_types=1);

namespace App\Modules\Credits\Contracts;

use App\Support\Http\ProblemException;

/**
 * WhatsApp credit, for the inbox (Sprint 29D, ADR-0077). Charges follow
 * Meta: per delivered message, by the category Meta reports, with the 1,000
 * free service replies a month per business number. Service replies are
 * never stopped; a template is stopped only when the credit can't cover it.
 */
interface WhatsAppCredits
{
    /** Whether this workspace's WhatsApp is paid from credit (switched on by HQ). */
    public function enabled(): bool;

    /** @throws ProblemException 402 when there isn't enough credit for a template to this number */
    public function assertCanSendTemplate(?string $companyId, string $toPhone): void;

    /**
     * Records what Meta reported for one sent message: charged once, however
     * many status updates arrive.
     */
    public function charge(?string $companyId, string $phoneNumberId, string $messageId, string $category, bool $billable, string $toPhone): void;
}

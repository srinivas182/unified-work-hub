<?php

declare(strict_types=1);

namespace App\Modules\Sales\Contracts;

/**
 * Turns a customer's message into a lead on the sales board (Sprint 21D).
 * AI drafts, a person confirms (ADR-0011): `draft` never saves anything.
 */
interface Leads
{
    /**
     * A suggested lead from a message: what they need, who they are, and a
     * value if they mentioned one. Works without AI too (from the subject).
     *
     * @return array{title: string, client_name: string, value_minor: int|null, from_ai: bool}
     */
    public function draft(string $subject, string $text, ?string $contactName, ?string $contactEmail): array;

    /**
     * Adds the confirmed lead as a deal in the first stage, finding or
     * adding the client by their email or number.
     *
     * @param  array{title: string, client_name: string, value_minor: int, contact_email: string|null, contact_phone: string|null, owner_id: string|null}  $lead
     * @return array{id: string, title: string, client_id: string|null}
     */
    public function create(string $companyId, array $lead, string $sourceModule, string $sourceId): array;
}

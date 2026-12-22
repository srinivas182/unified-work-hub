<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Contracts;

/**
 * Lets other modules reach a staff member on WhatsApp with buttons (for
 * example Approve / Reject), from the company's own WhatsApp number, or the
 * group's. Presses come back as Inbox\Events\WhatsAppActionPressed.
 */
interface WhatsAppActions
{
    /** Does this company (or the group) have a connected WhatsApp number? */
    public function available(?string $companyId): bool;

    /**
     * Sends a message with up to three buttons. Inside the 24-hour window it is a
     * plain interactive message; outside, the configured approved template is
     * used, filled with $templateParameters, its quick replies carrying the ids.
     *
     * @param  array<string, string>  $buttons  id (must start with "uwh:") => title
     * @param  list<string>  $templateParameters
     * @param  string|null  $template  the approved template to use outside the window (default: the approvals one)
     * @return bool false when no number is connected or Meta refused it
     */
    public function send(?string $companyId, string $toPhone, string $body, array $buttons, array $templateParameters, ?string $template = null): bool;

    /**
     * A plain message (e.g. the morning summary): text inside the 24-hour window,
     * otherwise the named approved template with one-line parameters.
     *
     * @param  list<string>  $templateParameters
     */
    public function message(?string $companyId, string $toPhone, string $body, string $template, array $templateParameters): bool;

    /** A short text reply, right after someone pressed a button (their window is open). */
    public function reply(?string $companyId, string $toPhone, string $body): bool;
}

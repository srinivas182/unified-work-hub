<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Contracts;

/**
 * Implemented by modules that own a kind of connection themselves (the inbox
 * owns mailboxes and WhatsApp numbers; the calendar owns calendar links), so
 * the Integrations page can show them next to the rest. Register the
 * implementation with the container tag {@see self::TAG}.
 */
interface IntegrationSource
{
    public const TAG = 'integrations.sources';

    /**
     * Connections the signed-in person may see.
     *
     * @return list<array{provider: string, id: string, company_id: string|null, label: string, status: string, detail: string|null}>
     *                                                                                                                                status: connected | needs_attention | paused
     */
    public function connections(): array;

    /**
     * Which of this source's providers can be connected on this deployment
     * (some need platform keys set in the HQ console first).
     *
     * @return array<string, bool> provider key => available
     */
    public function availability(): array;
}

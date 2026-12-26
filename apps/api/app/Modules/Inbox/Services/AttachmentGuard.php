<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Support\Files\MalwareScanner;
use App\Support\Files\ScannerUnavailable;
use App\Support\Security\SecurityAlerts;

/**
 * The malware verdict for an incoming email or WhatsApp file (Sprint 54C,
 * ADR-0153). We can't refuse a message that has already arrived, so a file
 * we couldn't check is kept but can't be opened until a later check passes.
 */
final readonly class AttachmentGuard
{
    public function __construct(private MalwareScanner $scanner) {}

    /** @return array{status: string, threat: string|null}|null null when scanning isn't set up */
    public function verdict(string $bytes): ?array
    {
        if (! $this->scanner->enabled()) {
            return null;
        }
        try {
            $r = $this->scanner->scan($bytes);
        } catch (ScannerUnavailable) {
            SecurityAlerts::raise('malware.scanner_down', 'high', 'The malware scanner can’t be reached: email files are waiting to be checked', [], null);

            return ['status' => 'pending', 'threat' => null];
        }
        if (! $r->clean) {
            SecurityAlerts::raise('malware.email', 'medium', 'An email arrived with malware; the file was removed', ['threat' => $r->threat]);
        }

        return $r->clean ? ['status' => 'clean', 'threat' => null] : ['status' => 'infected', 'threat' => mb_substr((string) $r->threat, 0, 200)];
    }
}

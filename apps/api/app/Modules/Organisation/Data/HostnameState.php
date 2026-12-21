<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Data;

/** A custom domain's state as reported by the control plane (from Cloudflare). */
final readonly class HostnameState
{
    /**
     * @param  'pending'|'active'|'failed'  $status
     * @param  list<array{type: string, name: string, value: string, purpose: string}>  $dnsRecords
     */
    public function __construct(
        public string $status,
        public ?string $providerId,
        public array $dnsRecords,
        public ?string $failureReason = null,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $status = in_array($data['status'] ?? null, ['pending', 'active', 'failed'], true) ? $data['status'] : 'pending';
        $records = [];
        foreach ((array) ($data['dns_records'] ?? []) as $record) {
            if (is_array($record) && is_string($record['type'] ?? null) && is_string($record['name'] ?? null) && is_string($record['value'] ?? null)) {
                $records[] = ['type' => $record['type'], 'name' => $record['name'], 'value' => $record['value'], 'purpose' => (string) ($record['purpose'] ?? '')];
            }
        }

        return new self(
            $status,
            is_string($data['provider_id'] ?? null) ? $data['provider_id'] : null,
            $records,
            is_string($data['failure_reason'] ?? null) ? $data['failure_reason'] : null,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Contracts;

/**
 * Issues HTTPS for customers' own domains (Cloudflare for SaaS, ADR-0016/0018).
 *
 * Each method returns ['provider_id' => ?string, 'status' => 'pending'|'active'|'failed',
 * 'records' => list of {type, name, value, purpose} beyond the CNAME, 'failure_reason' => ?string].
 */
interface CustomHostnameProvider
{
    /** @return array{provider_id: string|null, status: string, records: list<array{type: string, name: string, value: string, purpose: string}>, failure_reason: string|null} */
    public function create(string $host): array;

    /** @return array{provider_id: string|null, status: string, records: list<array{type: string, name: string, value: string, purpose: string}>, failure_reason: string|null} */
    public function status(string $providerId): array;

    public function delete(string $providerId): void;
}

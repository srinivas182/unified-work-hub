<?php

declare(strict_types=1);

use App\Support\Tenancy\EdgeTenantHeader;

const EDGE_VECTOR_KEY = 'uwh-test-vector-key-0123456789abcdef';
const EDGE_VECTOR = 'v1.eyJnIjoiMDE5MGY1YTgtMDAwMC03MDAwLTgwMDAtMDAwMDAwMDAwMDAxIiwiaCI6ImVrYXNpLnV3aC5leGFtcGxlIiwiYyI6InphLTEiLCJleHAiOjE4OTM0NTYwMDB9.82EbaTJ0OnzNxrbQYEfXJo0lAZTyBWMZlx0UciLuGZw';

it('matches the shared test vector (docs/architecture/edge-header.md)', function (): void {
    expect(EdgeTenantHeader::sign('0190f5a8-0000-7000-8000-000000000001', 'ekasi.uwh.example', 'za-1', 1893456000, EDGE_VECTOR_KEY))
        ->toBe(EDGE_VECTOR);

    $header = EdgeTenantHeader::verify(EDGE_VECTOR, EDGE_VECTOR_KEY, 1893456000 - 60, 300);
    expect($header?->groupId)->toBe('0190f5a8-0000-7000-8000-000000000001')
        ->and($header?->host)->toBe('ekasi.uwh.example')
        ->and($header?->cell)->toBe('za-1');
});

it('rejects a wrong key, a changed payload, expiry and too long a lifetime', function (): void {
    $now = 1893456000 - 60;
    [$v, $payload, $sig] = explode('.', EDGE_VECTOR);
    $otherPayload = rtrim(strtr(base64_encode('{"g":"x","h":"evil.example","c":"za-1","exp":1893456000}'), '+/', '-_'), '=');

    expect(EdgeTenantHeader::verify(EDGE_VECTOR, 'another-key', $now, 300))->toBeNull()
        ->and(EdgeTenantHeader::verify("{$v}.{$otherPayload}.{$sig}", EDGE_VECTOR_KEY, $now, 300))->toBeNull()
        ->and(EdgeTenantHeader::verify(EDGE_VECTOR, EDGE_VECTOR_KEY, 1893456001, 300))->toBeNull()
        ->and(EdgeTenantHeader::verify(EDGE_VECTOR, EDGE_VECTOR_KEY, 1893456000 - 3600, 300))->toBeNull()
        ->and(EdgeTenantHeader::verify('garbage', EDGE_VECTOR_KEY, $now, 300))->toBeNull();
});

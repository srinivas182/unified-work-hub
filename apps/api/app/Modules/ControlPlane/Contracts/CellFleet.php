<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Contracts;

/**
 * The cells we run and new ones made on demand (Sprint 47A, ADR-0133).
 * Published for HQ, which asks for a cell and starts the pipeline.
 */
interface CellFleet
{
    /** @return list<array<string, mixed>> every cell with its customers and provisioning steps */
    public function all(): array;

    /**
     * Records a new cell waiting to be built, with a ticket the pipeline uses
     * to report steps and collect the cell's signing key once.
     *
     * @param  array{kind: string, region: string, size: string, dedicated_group_id: string|null, requested_by: string, move_group_when_ready?: bool}  $spec
     * @return array{id: string, key: string, origin_url: string, ticket: string}
     */
    public function request(array $spec): array;

    /**
     * A fresh ticket for a cell whose build failed or stalled; its steps start again.
     *
     * @return array{id: string, key: string, origin_url: string, ticket: string}
     */
    public function retry(string $cellId): array;

    /** @return array<string, mixed>|null */
    public function find(string $cellId): ?array;

    /**
     * How full the shared cells are, and whether to build another (Sprint 47A-3).
     *
     * @return array{capacity: int, open: int, room: int, fullest_open_percent: int, warn: bool}
     */
    public function capacity(): array;

    /** Sprint 52: whether new sign-ups only go to cells with every hosting safeguard confirmed. */
    public function safeguardsRequired(): bool;

    /** Sprint 52: switched on at launch; placement is refreshed straight away. */
    public function requireSafeguards(bool $on): void;
}

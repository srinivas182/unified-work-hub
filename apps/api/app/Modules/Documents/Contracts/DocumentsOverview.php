<?php

declare(strict_types=1);

namespace App\Modules\Documents\Contracts;

/** Document figures and search for dashboards (what the signed-in person can see). */
interface DocumentsOverview
{
    /**
     * @param  list<string>|null  $companyIds
     * @return array{out_for_signature: int, signed_7d: int}
     */
    public function counts(?array $companyIds = null): array;

    /** @return list<array{id: string, title: string, status: string, job_id: string|null, updated_at: string|null}> */
    public function search(string $term, int $limit = 8, ?string $companyId = null): array;
}

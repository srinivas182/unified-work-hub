<?php

declare(strict_types=1);

namespace App\Modules\Work\Contracts;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Jobs, as other modules may use them (published interface). Every call runs
 * as the signed-in person and applies the same permissions as the Jobs pages.
 */
interface Jobs
{
    /**
     * Creates a job that links back to where it came from, e.g.
     * source "inbox" + the conversation id + its subject.
     *
     * @throws AuthorizationException when the person can't create jobs there
     */
    public function createFromSource(string $companyId, string $title, ?string $description, string $sourceModule, string $sourceId, string $sourceLabel, ?string $ownerId = null): JobRef;

    /** The job, if it exists and the signed-in person may see it. */
    public function find(string $jobId): ?JobRef;

    /**
     * Adds a line to a job's history (e.g. "email received") without a person
     * being signed in. Unknown jobs are ignored.
     *
     * @param  array<string, mixed>  $data
     */
    public function note(string $jobId, string $type, array $data = [], bool $internal = true): void;
}

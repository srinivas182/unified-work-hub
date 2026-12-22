<?php

declare(strict_types=1);

namespace App\Modules\Home\Services;

use App\Modules\Documents\Contracts\DocumentsOverview;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Inbox\Contracts\InboxOverview;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;

/** One search box for jobs, messages and documents; each module only returns what the person may see. */
final readonly class Search
{
    public function __construct(private Jobs $jobs, private InboxOverview $inbox, private DocumentsOverview $documents, private Access $access) {}

    /** @return array{jobs: list<array<string, mixed>>, conversations: list<array<string, mixed>>, documents: list<array<string, mixed>>} */
    public function run(string $term, ?string $companyId): array
    {
        $staff = array_filter($this->access->companiesWhere('work.job.view'), fn (string $c): bool => ! $this->access->isGuestIn($c)) !== []
            || $this->access->allowsGroupWide('work.job.view');

        return [
            'jobs' => array_map(fn (JobRef $j): array => $j->toArray(), $this->jobs->search($term, 8, $companyId)),
            // Guests only ever search their own jobs.
            'conversations' => $staff ? $this->inbox->search($term, 8, $companyId) : [],
            'documents' => $staff ? $this->documents->search($term, 8, $companyId) : [],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Work\Contracts;

/** Counts of jobs the signed-in person can see, for dashboards. */
final readonly class JobStats
{
    /**
     * @param  array<string, array{open: int, overdue: int, due_today: int, done_7d: int}>  $byCompany
     * @param  list<array{owner_id: string|null, open: int, overdue: int}>  $byOwner
     */
    public function __construct(
        public int $open,
        public int $overdue,
        public int $dueToday,
        public int $unassigned,
        public int $created7d,
        public int $done7d,
        public array $byCompany,
        public array $byOwner,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'open' => $this->open, 'overdue' => $this->overdue, 'due_today' => $this->dueToday, 'unassigned' => $this->unassigned,
            'created_7d' => $this->created7d, 'done_7d' => $this->done7d, 'by_company' => $this->byCompany, 'by_owner' => $this->byOwner,
        ];
    }
}

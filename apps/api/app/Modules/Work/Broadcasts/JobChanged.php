<?php

declare(strict_types=1);

namespace App\Modules\Work\Broadcasts;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

/** Live update for an open job page: something changed (ids only). */
final class JobChanged implements ShouldBroadcast
{
    public bool $afterCommit = true;

    public function __construct(public string $jobId, public string $type) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("job.{$this->jobId}")];
    }

    public function broadcastAs(): string
    {
        return 'job.changed';
    }

    /** @return array{job_id: string, type: string} */
    public function broadcastWith(): array
    {
        return ['job_id' => $this->jobId, 'type' => $this->type];
    }
}

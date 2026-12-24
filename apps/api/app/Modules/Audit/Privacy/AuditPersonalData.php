<?php

declare(strict_types=1);

namespace App\Modules\Audit\Privacy;

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditLog;
use App\Support\Privacy\PersonalDataSource;

/** What the audit log holds about a person: the things they did (Sprint 31D). */
final readonly class AuditPersonalData implements PersonalDataSource
{
    /** Exports stay a readable size; the full log is the company's to give. */
    private const LIMIT = 1000;

    public function __construct(private AuditLog $log) {}

    public function label(): string
    {
        return 'Things you did (audit log)';
    }

    public function export(string $userId): array
    {
        return AuditEvent::query()->where('actor_id', $userId)->latest('occurred_at')->limit(self::LIMIT)
            ->get(['action', 'subject_type', 'occurred_at', 'ip', 'device'])
            ->map(static fn (AuditEvent $e): array => [
                'action' => $e->action, 'about' => $e->subject_type, 'when' => $e->occurred_at->toIso8601String(), 'ip' => $e->ip, 'device' => $e->device,
            ])->values()->all();
    }

    public function erase(string $userId): array
    {
        // Append-only by design (ADR-0012): the company must be able to show who did what.
        return ['The audit log keeps what you did for '.$this->log->retentionDays().' days so the company can show who changed what. It is deleted on that schedule.'];
    }
}

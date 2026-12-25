<?php

declare(strict_types=1);

namespace App\Modules\Audit\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Models\AuditSetting;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Reading the audit log and its retention setting. */
final readonly class AuditLog
{
    /** Areas people filter the log by (Sprint 39B): finance is everything that touches money. */
    public const AREAS = ['finance' => ['accounting.', 'billing.', 'purchasing.', 'payroll.']];

    public function __construct(private AuditTrail $audit) {}

    /**
     * @param  list<string>  $companyIds  Companies whose events may be shown.
     * @param  bool  $groupWide  Also show group-wide events.
     * @param  array{company_id?: string, actor_id?: string, subject_id?: string, action?: string, area?: string, from?: Carbon|null, to?: Carbon|null}  $filters
     * @return CursorPaginator<int, AuditEvent>
     */
    public function search(array $companyIds, bool $groupWide, array $filters, int $perPage, ?Cursor $cursor = null): CursorPaginator
    {
        $query = AuditEvent::query()->where(function (Builder $q) use ($companyIds, $groupWide): void {
            $q->whereIn('company_id', $companyIds);
            if ($groupWide) {
                $q->orWhereNull('company_id');
            }
        });

        if (isset($filters['area'])) {
            $prefixes = self::AREAS[$filters['area']] ?? [];
            $query->where(function (Builder $q) use ($prefixes): void {
                foreach ($prefixes as $p) {
                    $q->orWhere('action', 'like', $p.'%');
                }
            });
        }
        foreach (['company_id', 'actor_id', 'subject_id', 'action'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['from'])) {
            $query->where('occurred_at', '>=', $filters['from']->copy()->startOfDay());
        }
        if (isset($filters['to'])) {
            $query->where('occurred_at', '<=', $filters['to']->copy()->endOfDay());
        }

        return $query->orderByDesc('occurred_at')->orderByDesc('id')->cursorPaginate($perPage, ['*'], 'cursor', $cursor);
    }

    /** Downloading the log is itself recorded. */
    public function recordExport(int $events, ?string $area): void
    {
        $this->audit->record('audit.exported', 'group', null, null, ['after' => ['events' => $events, 'area' => $area]]);
    }

    public function retentionDays(): int
    {
        $days = AuditSetting::query()->value('retention_days');

        return is_int($days) ? $days : (int) config('uwh.audit.retention_days', 365);
    }

    public function setRetentionDays(int $days): void
    {
        $before = $this->retentionDays();

        DB::transaction(function () use ($days, $before): void {
            $setting = AuditSetting::query()->first() ?? new AuditSetting;
            $setting->fill(['retention_days' => $days])->save();
            $this->audit->record('audit.settings.updated', 'audit_settings', $setting->group_id,
                changes: ['before' => ['retention_days' => $before], 'after' => ['retention_days' => $days]]);
        });
    }
}

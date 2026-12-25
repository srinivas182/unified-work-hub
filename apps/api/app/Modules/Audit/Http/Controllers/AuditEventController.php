<?php

declare(strict_types=1);

namespace App\Modules\Audit\Http\Controllers;

use App\Modules\Audit\Http\Requests\AuditQuery;
use App\Modules\Audit\Http\Requests\AuditSettingsInput;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditLog;
use App\Modules\Identity\Contracts\Access;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final readonly class AuditEventController
{
    private const VIEW = 'audit.event.view';

    public function __construct(private Access $access, private ModuleRegistry $modules, private AuditLog $log) {}

    /**
     * Audit log.
     *
     * Who did what, and when, newest first. Shows events for companies where
     * you may see the audit log; group-wide events (sign-ins, group settings)
     * need a group-level role. Page through with `next_cursor`.
     *
     * @response array{data: list<array{id: string, occurred_at: string, action: string, label: string, actor: array{id: string|null, name: string|null, type: string}, company_id: string|null, subject_type: string|null, subject_id: string|null, changes: array<string, mixed>, ip: string|null, device: string|null}>, next_cursor: string|null}
     */
    public function index(AuditQuery $request): JsonResponse
    {
        $companies = $this->access->companiesWhere(self::VIEW);
        $groupWide = $this->access->allowsGroupWide(self::VIEW);
        if ($companies === [] && ! $groupWide) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You don’t have permission to see the audit log.');
        }

        $filters = array_filter([
            'company_id' => $request->filled('company_id') ? $request->string('company_id')->value() : null,
            'actor_id' => $request->filled('actor_id') ? $request->string('actor_id')->value() : null,
            'subject_id' => $request->filled('subject_id') ? $request->string('subject_id')->value() : null,
            'action' => $request->filled('action') ? $request->string('action')->value() : null,
            'area' => $request->filled('area') ? $request->string('area')->value() : null,
            'from' => $request->filled('from') ? $request->date('from') : null,
            'to' => $request->filled('to') ? $request->date('to') : null,
        ], static fn (mixed $v): bool => $v !== null);
        $page = $this->log->search($companies, $groupWide, $filters, $request->integer('per_page', 50));
        $labels = $this->modules->auditEvents();

        return response()->json([
            'data' => collect($page->items())->map(fn (AuditEvent $e): array => [
                'id' => $e->id,
                'occurred_at' => $e->occurred_at->toIso8601String(),
                'action' => $e->action,
                'label' => $labels[$e->action] ?? $e->action,
                'actor' => ['id' => $e->actor_id, 'name' => $e->actor_name, 'type' => $e->actor_type],
                'company_id' => $e->company_id,
                'subject_type' => $e->subject_type,
                'subject_id' => $e->subject_id,
                'changes' => (object) $e->changes,
                'ip' => $e->ip,
                'device' => $e->device,
            ])->values()->all(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    /**
     * Audit log as a CSV for an accountant or auditor (Sprint 39B).
     *
     * The same filters as the list, newest first, up to 20 000 events. The
     * download is itself recorded.
     */
    public function export(AuditQuery $request): Response
    {
        $companies = $this->access->companiesWhere(self::VIEW);
        $groupWide = $this->access->allowsGroupWide(self::VIEW);
        if ($companies === [] && ! $groupWide) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You don’t have permission to see the audit log.');
        }
        $filters = array_filter([
            'company_id' => $request->filled('company_id') ? $request->string('company_id')->value() : null,
            'action' => $request->filled('action') ? $request->string('action')->value() : null,
            'area' => $request->filled('area') ? $request->string('area')->value() : null,
            'from' => $request->filled('from') ? $request->date('from') : null,
            'to' => $request->filled('to') ? $request->date('to') : null,
        ], static fn (mixed $v): bool => $v !== null);
        $labels = $this->modules->auditEvents();
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw new ProblemException(500, 'file', 'Couldn’t make the file', 'Try again in a moment.');
        }
        $safe = static fn (string $v): string => preg_match('/^[=+\-@\t\r]/', $v) === 1 ? "'".$v : $v;
        fputcsv($out, ['When', 'Who', 'What', 'Action', 'Company', 'Record', 'Record id', 'Changes', 'IP address'], ',', '"', '');
        $count = 0;
        $cursor = null;
        do {
            $page = $this->log->search($companies, $groupWide, $filters, 500, $cursor);
            foreach ($page->items() as $e) {
                /** @var AuditEvent $e */
                fputcsv($out, array_map($safe, [$e->occurred_at->toIso8601String(), (string) ($e->actor_name ?? $e->actor_type), (string) ($labels[$e->action] ?? $e->action), $e->action,
                    (string) $e->company_id, (string) $e->subject_type, (string) $e->subject_id, (string) json_encode($e->changes, JSON_UNESCAPED_UNICODE), (string) $e->ip]), ',', '"', '');
                $count++;
            }
            $cursor = $page->nextCursor();
        } while ($cursor !== null && $count < 20000);
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);
        $this->log->recordExport($count, $filters['area'] ?? null);

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="Audit log.csv"', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Audit log settings.
     *
     * How long events are kept (90 days to 7 years).
     *
     * @response array{data: array{retention_days: int}}
     */
    public function settings(): JsonResponse
    {
        if (! $this->access->allowsGroupWide(self::VIEW)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You don’t have permission to see these settings.');
        }

        return response()->json(['data' => ['retention_days' => $this->log->retentionDays()]]);
    }

    /** Change how long audit events are kept. */
    public function updateSettings(AuditSettingsInput $request): JsonResponse
    {
        Gate::authorize('audit.settings.manage');
        $days = $request->integer('retention_days');
        $this->log->setRetentionDays($days);

        return response()->json(['data' => ['retention_days' => $days]]);
    }
}

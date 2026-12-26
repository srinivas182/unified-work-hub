<?php

declare(strict_types=1);

namespace App\Support\Security;

use App\Support\Security\Alerts\SendSecurityAlert;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Security alerts (Sprint 54D, ADR-0154): something that may be an attack,
 * or a protection that stopped working. Every alert goes to the `security`
 * log as one JSON line. The same kind for the same workspace is sent to HQ at
 * most once an hour; HQ emails the people who handle security for `high` and
 * `critical`, and lists every alert for review.
 *
 * Never put personal information in the context: ids and counts only.
 */
final class SecurityAlerts
{
    public const SEVERITIES = ['medium', 'high', 'critical'];

    /** @param array<string, scalar|null> $context */
    public static function raise(string $kind, string $severity, string $summary, array $context = [], ?string $groupId = null): void
    {
        $groupId ??= app(TenantContextManager::class)->current()?->groupId;
        $context = array_map(static fn (mixed $v): mixed => is_string($v) ? mb_substr($v, 0, 200) : $v, $context);
        Log::channel('security')->warning($summary, ['kind' => $kind, 'severity' => $severity, 'group' => $groupId, 'cell' => config('uwh.cell'), ...$context]);
        if (! Cache::add('security-alert:'.$kind.':'.($groupId ?? '-'), true, now()->addHour())) {
            return; // already sent this hour
        }
        try {
            SendSecurityAlert::dispatch((string) Str::uuid7(), $kind, in_array($severity, self::SEVERITIES, true) ? $severity : 'medium', mb_substr($summary, 0, 300), $context, $groupId);
        } catch (\Throwable $e) {
            // An alert must never break what raised it; the log line above is already written.
            Log::error('Security alert not sent to HQ.', ['kind' => $kind, 'error' => $e->getMessage()]);
        }
    }
}

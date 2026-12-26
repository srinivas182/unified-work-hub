<?php

declare(strict_types=1);

namespace App\Modules\Audit\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Audit\Models\AuditEvent;
use App\Support\Security\ApiKeyCaller;
use App\Support\Security\SecurityAlerts;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;

/** Writes audit events to the cell database, in the caller's transaction. */
final readonly class DatabaseAuditTrail implements AuditTrail
{
    /** Keys whose values never reach the log. */
    private const SENSITIVE = ['password', 'token', 'secret', 'two_factor', 'recovery', 'key', 'code'];

    public function __construct(
        private TenantContextManager $tenancy,
        private AuthFactory $auth,
    ) {}

    public function record(
        string $action,
        ?string $subjectType = null,
        ?string $subjectId = null,
        ?string $companyId = null,
        array $changes = [],
        ?string $actorId = null,
        ?string $actorName = null,
    ): void {
        if (! $this->tenancy->has()) {
            return; // Nothing to attach the event to (e.g. before a workspace is known).
        }

        $user = $this->auth->guard()->user();
        if ($actorId === null && $user !== null) {
            $actorId = (string) $user->getAuthIdentifier();
            $name = $user->getAttribute('name');
            $actorName ??= is_string($name) ? $name : null;
        }

        $request = app()->bound('request') ? app('request') : null;
        $agent = $request instanceof Request ? $request->userAgent() : null;
        // Sprint 45B: what a partner's API key does is logged against its maker, naming the key.
        $caller = $request instanceof Request ? $request->attributes->get(ApiKeyCaller::ATTRIBUTE) : null;
        if ($caller instanceof ApiKeyCaller && $actorId === $caller->userId) {
            $actorName = trim(($actorName ?? '').' via API key “'.$caller->name.'”');
        }

        AuditEvent::create([
            'company_id' => $companyId,
            'actor_id' => $actorId,
            'actor_name' => $actorName !== null ? mb_substr($actorName, 0, 120) : null,
            'actor_type' => $actorId !== null ? 'person' : 'system',
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'changes' => self::redact($changes),
            'ip' => $request instanceof Request ? $request->ip() : null,
            'device' => $agent !== null ? mb_substr($agent, 0, 160) : null,
            'occurred_at' => now(),
        ]);
        $this->alertIfRisky($action, $changes, $actorId);
    }

    /**
     * Risky actions that HQ hears about (Sprint 54D, finding 14). They are
     * normal for customers, so they come as medium alerts to review, not emails;
     * the hourly limit per workspace stops a busy day from flooding HQ.
     *
     * @param  array<mixed>  $changes
     */
    private function alertIfRisky(string $action, array $changes, ?string $actorId): void
    {
        $after = $changes['after'] ?? null;
        $role = is_array($after) && is_string($after['role'] ?? null) ? $after['role'] : null;
        $summary = match (true) {
            $action === 'developers.key.created' => 'A new developer key was made',
            $action === 'identity.person.role_changed' && in_array($role, ['owner', 'admin', 'group_owner', 'group_admin'], true) => 'Someone was made an owner or admin',
            $action === 'identity.privacy.export_requested', $action === 'audit.exported', $action === 'setup.bundle.exported' => 'A bulk export was made',
            $action === 'identity.privacy.deletion_done', $action === 'hq.retention.workspace_deleted' => 'Personal information was deleted in bulk',
            default => null,
        };
        if ($summary !== null) {
            SecurityAlerts::raise('risky.'.$action, 'medium', $summary, ['user' => $actorId]);
        }
    }

    /**
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    private static function redact(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && self::isSensitive($key)) {
                $values[$key] = '[hidden]';
            } elseif (is_array($value)) {
                $values[$key] = self::redact($value);
            }
        }

        return $values;
    }

    private static function isSensitive(string $key): bool
    {
        $key = strtolower($key);
        foreach (self::SENSITIVE as $word) {
            if (str_contains($key, $word)) {
                return true;
            }
        }

        return false;
    }

    public function firsts(string $companyId, array $actions): array
    {
        $out = [];
        $rows = AuditEvent::query()->where('company_id', $companyId)->whereIn('action', $actions)
            ->orderBy('occurred_at')->get(['action', 'occurred_at', 'changes']);
        foreach ($rows as $e) {
            $out[$e->action] ??= ['at' => $e->occurred_at->toIso8601String(), 'changes' => $e->changes];
        }

        return $out;
    }
}

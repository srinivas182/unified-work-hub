<?php

declare(strict_types=1);

namespace App\Modules\Audit\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Audit\Models\AuditEvent;
use App\Support\Security\ApiKeyCaller;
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

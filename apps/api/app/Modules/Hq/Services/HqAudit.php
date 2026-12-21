<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\Hq\Models\HqAuditEvent;
use App\Modules\Hq\Models\HqStaff;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;

/** Records what HQ staff did. Every HQ change goes through here. */
final readonly class HqAudit
{
    public function __construct(private AuthFactory $auth) {}

    /** @param array<string, mixed> $changes */
    public function record(string $action, ?string $subjectType = null, ?string $subjectId = null, array $changes = [], ?HqStaff $staff = null): void
    {
        $staff ??= $this->auth->guard('hq')->user();
        $request = app()->bound('request') ? app('request') : null;
        $agent = $request instanceof Request ? $request->userAgent() : null;

        HqAuditEvent::create([
            'staff_id' => $staff instanceof HqStaff ? $staff->id : null,
            'staff_name' => $staff instanceof HqStaff ? $staff->name : null,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'changes' => $changes,
            'ip' => $request instanceof Request ? $request->ip() : null,
            'device' => $agent !== null ? mb_substr($agent, 0, 160) : null,
            'occurred_at' => now(),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\Hq\Models\HqSecurityAlert;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Notifications\SecurityAlertMail;
use Illuminate\Support\Facades\Notification;

/**
 * HQ's end of security alerts (Sprint 54D, ADR-0154): kept for review, and
 * `high` and `critical` ones emailed straight away to everyone who handles
 * security (HQ owners and admins).
 */
final readonly class SecurityAlertInbox
{
    /** @param array{kind: string, severity: string, summary: string, context: array<string, scalar|null>, group_id: string|null} $alert */
    public function receive(string $id, string $cell, array $alert): HqSecurityAlert
    {
        $existing = HqSecurityAlert::query()->find($id);
        if ($existing !== null) {
            return $existing; // a retry
        }
        $row = HqSecurityAlert::query()->create(['id' => $id, 'cell' => $cell, 'group_id' => $alert['group_id'], 'kind' => $alert['kind'],
            'severity' => $alert['severity'], 'summary' => $alert['summary'], 'context' => $alert['context']]);
        if (in_array($row->severity, ['high', 'critical'], true)) {
            $people = HqStaff::query()->whereNull('disabled_at')->get()->filter(fn (HqStaff $s): bool => HqAccess::allows($s, HqAccess::SECURITY_MANAGE));
            Notification::send($people, new SecurityAlertMail($row->severity, $row->summary, $row->cell, $row->kind));
        }

        return $row;
    }
}

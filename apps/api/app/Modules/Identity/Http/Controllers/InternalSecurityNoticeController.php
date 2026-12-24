<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Identity\Notifications\SecurityCompromiseNotice;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tells the group's owners about a security compromise (signed call from the control plane; Sprint 31D). */
final readonly class InternalSecurityNoticeController
{
    public function store(Request $request, TenantContextManager $tenancy, People $people, AuditTrail $audit, string $group, string $notice): JsonResponse
    {
        $data = $request->validate([
            'what_happened' => ['required', 'string', 'max:4000'],
            'data_kinds' => ['required', 'string', 'max:1000'],
            'found_on' => ['required', 'date'],
            'what_to_do' => ['nullable', 'string', 'max:2000'],
        ]);
        $told = $tenancy->run(new TenantContext($group), function () use ($people, $audit, $data, $notice): int {
            $owners = array_values(array_unique([...$people->withRole('group_owner', null), ...$people->withRole('group_admin', null)]));
            $people->notify($owners, new SecurityCompromiseNotice(strip_tags((string) $data['what_happened']), strip_tags((string) $data['data_kinds']),
                date('j M Y', (int) strtotime((string) $data['found_on'])), isset($data['what_to_do']) ? strip_tags((string) $data['what_to_do']) : null));
            $audit->record('identity.privacy.security_notice', 'security_notice', $notice, changes: ['after' => ['told' => count($owners)]]);

            return count($owners);
        });

        return response()->json(['status' => 'told', 'told' => $told]);
    }
}

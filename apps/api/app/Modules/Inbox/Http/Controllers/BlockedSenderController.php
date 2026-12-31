<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Http\Controllers;

use App\Modules\Inbox\Models\BlockedSender;
use App\Modules\Inbox\Services\BlockedSenders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Blocked senders: the list, and unblocking (Sprint 57G). Blocking is done from a conversation. */
final readonly class BlockedSenderController
{
    public function index(BlockedSenders $blocked): JsonResponse
    {
        return response()->json(['data' => $blocked->list()->map(fn (BlockedSender $b): array => [
            'id' => $b->id,
            'address' => $b->address,
            'whole_domain' => str_starts_with($b->address, '@'),
            'company_id' => $b->company_id,
            'times_blocked' => $b->times_blocked,
            'last_blocked_at' => $b->last_blocked_at?->toIso8601String(),
            'created_at' => $b->created_at?->toIso8601String(),
        ])->all()]);
    }

    public function destroy(string $blocked, BlockedSenders $senders): Response
    {
        $senders->unblock($blocked);

        return response()->noContent();
    }
}

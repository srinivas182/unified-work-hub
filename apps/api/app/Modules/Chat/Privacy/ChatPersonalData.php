<?php

declare(strict_types=1);

namespace App\Modules\Chat\Privacy;

use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Models\ChatReaction;
use App\Modules\Chat\Models\ChatRead;
use App\Support\Privacy\PersonalDataSource;

/** Chat messages a person wrote (Sprint 31D). */
final class ChatPersonalData implements PersonalDataSource
{
    public const REMOVED = 'This message was removed at the writer’s request.';

    public function label(): string
    {
        return 'Chat messages you wrote';
    }

    public function export(string $userId): array
    {
        return ChatMessage::query()->where('author_id', $userId)->whereNull('deleted_at')->oldest()
            ->get(['room_id', 'body', 'created_at'])
            ->map(static fn (ChatMessage $m): array => ['room' => $m->room_id, 'message' => $m->body, 'when' => $m->created_at?->toIso8601String()])
            ->values()->all();
    }

    public function erase(string $userId): array
    {
        ChatMessage::query()->where('author_id', $userId)->update(['body' => self::REMOVED, 'deleted_at' => now()]);
        ChatReaction::query()->where('user_id', $userId)->delete();
        ChatRead::query()->where('user_id', $userId)->delete();

        return [];
    }
}

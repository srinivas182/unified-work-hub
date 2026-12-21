<?php

declare(strict_types=1);

use App\Modules\Inbox\Permissions;
use App\Modules\Inbox\Services\InboxAccess;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\Broadcast;

// Live inbox updates: a company's inbox, or "group" for the group's.
Broadcast::channel('inbox.{key}', static fn ($user, string $key): bool => app(InboxAccess::class)
    ->can(Permissions::VIEW, $key === 'group' ? null : $key));

// Who's looking at (and typing in) a conversation, for "Thandi is replying".
Broadcast::channel('conversation.{id}', static function ($user, string $id): array|false {
    try {
        app(InboxAccess::class)->conversation($id);
    } catch (ProblemException) {
        return false;
    }

    return ['id' => (string) $user->getAuthIdentifier(), 'name' => (string) $user->getAttribute('name')];
});

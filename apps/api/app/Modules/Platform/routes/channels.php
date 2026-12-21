<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Broadcast;

// Personal updates (chat, assignments): only the person themselves.
Broadcast::channel('user.{userId}', static fn ($user, string $userId): bool => (string) $user->getAuthIdentifier() === $userId);

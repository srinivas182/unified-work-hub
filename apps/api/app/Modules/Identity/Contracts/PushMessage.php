<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * A notification that can go to people's phones: add 'push' to via() and
 * implement this. Identity delivers it to the person's registered devices.
 * Keep personal and customer details out of the text: lock screens show it.
 */
interface PushMessage
{
    /** @return array{title: string, body: string, data?: array<string, string>} */
    public function toPush(object $notifiable): array;
}

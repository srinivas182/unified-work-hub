<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Contracts;

/** Files that arrived in the inbox, for other modules (e.g. a voice note turned into a workflow draft). */
interface InboxFiles
{
    /**
     * A voice note or other audio the signed-in person can see.
     *
     * @return array{bytes: string, mime: string, name: string}|null
     */
    public function audio(string $attachmentId): ?array;
}

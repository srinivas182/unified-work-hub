<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

/** Inbox permissions (declared in module.json, ADR-0020). */
final class Permissions
{
    public const VIEW = 'inbox.conversation.view';

    public const REPLY = 'inbox.conversation.reply';

    public const ASSIGN = 'inbox.conversation.assign';

    public const MANAGE = 'inbox.mailbox.manage';
}

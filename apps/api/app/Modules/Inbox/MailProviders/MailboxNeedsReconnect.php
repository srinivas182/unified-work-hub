<?php

declare(strict_types=1);

namespace App\Modules\Inbox\MailProviders;

/** The provider no longer accepts our access (password changed, access removed). Someone must connect again. */
final class MailboxNeedsReconnect extends \RuntimeException {}

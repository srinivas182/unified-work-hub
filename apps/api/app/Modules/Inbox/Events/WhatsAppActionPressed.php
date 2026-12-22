<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Someone pressed a button on one of our action messages (published event).
 * The listener must check that $phone belongs to the person the action was
 * sent to: the payload alone is not proof.
 */
final readonly class WhatsAppActionPressed
{
    use Dispatchable;

    public const PREFIX = 'uwh:';

    public function __construct(public string $groupId, public ?string $companyId, public string $phone, public string $payload) {}
}

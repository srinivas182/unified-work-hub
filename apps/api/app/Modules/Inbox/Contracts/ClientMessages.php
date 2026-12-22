<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Contracts;

/** Replies to the client a job came from (its email or WhatsApp conversation), for automations. */
interface ClientMessages
{
    /**
     * @return string sent | no_conversation | window_closed | failed
     */
    public function tellJobClient(string $jobId, string $text): string;
}

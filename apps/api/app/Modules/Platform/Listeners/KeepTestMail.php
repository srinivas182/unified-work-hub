<?php

declare(strict_types=1);

namespace App\Modules\Platform\Listeners;

use App\Modules\Platform\Models\TestMail;
use App\Support\Security\ReservedRecipientsSkipped;
use App\Support\Security\TestTwoFactorCode;
use App\Support\Tenancy\TenantContextManager;

/** Keeps a copy of an email to made-up addresses, on test servers, in the workspace it came from. */
final readonly class KeepTestMail
{
    public function __construct(private TenantContextManager $tenancy) {}

    public function handle(ReservedRecipientsSkipped $event): void
    {
        if (! TestTwoFactorCode::active() || $this->tenancy->current() === null) {
            return;
        }
        TestMail::create(['recipients' => $event->to, 'subject' => mb_substr($event->subject, 0, 300), 'body' => mb_substr($event->body, 0, 20000)]);
    }
}

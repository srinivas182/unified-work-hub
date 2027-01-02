<?php

declare(strict_types=1);

namespace App\Modules\Platform\Listeners;

use App\Modules\Platform\Models\TestMail;
use App\Support\Security\ReservedRecipientsSkipped;
use App\Support\Security\TestTwoFactorCode;
use App\Support\Tenancy\QueuedFrom;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/** Keeps a copy of an email to made-up addresses, on test servers, in the workspace it came from. */
final readonly class KeepTestMail
{
    public function __construct(private TenantContextManager $tenancy, private QueuedFrom $queuedFrom) {}

    public function handle(ReservedRecipientsSkipped $event): void
    {
        if (! TestTwoFactorCode::active()) {
            return;
        }
        $row = ['recipients' => $event->to, 'subject' => mb_substr($event->subject, 0, 300), 'body' => mb_substr($event->body, 0, 20000)];
        if ($this->tenancy->current() !== null) {
            TestMail::create($row);

            return;
        }
        // A background email: keep it in the workspace that queued it.
        $group = $this->queuedFrom->groupId();
        if ($group !== null) {
            $this->tenancy->run(new TenantContext($group), fn (): TestMail => TestMail::create($row));
        }
    }
}

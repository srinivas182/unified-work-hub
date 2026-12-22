<?php

declare(strict_types=1);

namespace App\Modules\Sales\Listeners;

use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Inbox\Events\WhatsAppActionPressed;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Sales\Models\Deal;
use App\Modules\Sales\Models\ReminderDue;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;

/**
 * "Done, followed up" or "Remind me tomorrow" pressed on a deal follow-up
 * (Sprint 21D). Only the deal's owner, from their verified number, counts.
 */
final readonly class FollowUpFromWhatsApp
{
    public function __construct(private TenantContextManager $tenancy, private Organisations $organisations, private People $people, private WhatsAppActions $whatsapp) {}

    public function handle(WhatsAppActionPressed $event): void
    {
        if (preg_match('/^uwh:sal:([0-9a-f-]{36}):([dt])$/', $event->payload, $m) !== 1) {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($event->groupId), fn (): array => $this->organisations->companyIds());
        $message = $this->tenancy->run(new TenantContext($event->groupId, $companies), function () use ($m, $event): string {
            $deal = Deal::query()->find($m[1]);
            $owner = $deal?->owner_id;
            $verified = $owner !== null ? ($this->people->verifiedPhones([$owner])[$owner] ?? null) : null;
            if ($deal === null || $verified === null || preg_replace('/\D/', '', $verified) !== preg_replace('/\D/', '', $event->phone)) {
                return 'This follow-up was for someone else, so nothing changed. Open the app instead.';
            }
            if ($m[2] === 'd') {
                $deal->forceFill(['last_activity_at' => Carbon::now()])->save();

                return "Thanks. “{$deal->title}” is marked as followed up.";
            }
            $deal->forceFill(['reminded_at' => null])->save();
            ReminderDue::query()->updateOrCreate(['deal_id' => $deal->id], ['group_id' => $deal->group_id, 'remind_at' => Carbon::now()->addDay()]);

            return "OK, I’ll remind you about “{$deal->title}” tomorrow.";
        });
        $this->whatsapp->reply($event->companyId, $event->phone, $message);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Sales\Models\Deal;
use App\Modules\Sales\Models\ReminderDue;
use App\Modules\Sales\Notifications\DealNeedsFollowUp;
use Illuminate\Support\Carbon;

/**
 * "When a deal has been in this stage for N days, remind its owner" (Sprint
 * 21C), by email, phone and WhatsApp (21D). Runs inside one group's context;
 * each deal is reminded once per stage (moving it on starts again), unless
 * its owner asks to be reminded tomorrow.
 */
final readonly class FollowUps
{
    public function __construct(private People $people, private Organisations $organisations, private WhatsAppActions $whatsapp) {}

    public function run(?Carbon $now = null): int
    {
        $now ??= Carbon::now();
        // Due times live in the no-RLS table; row-level security keeps the deals to this workspace.
        $due = ReminderDue::query()->where('remind_at', '<=', $now)->pluck('deal_id')->all();
        if ($due === []) {
            return 0;
        }
        $sent = 0;
        $deals = Deal::query()->with('stage')->whereIn('id', $due)->where('status', 'open')->whereNotNull('owner_id')->limit(1000)->get();
        foreach ($deals as $deal) {
            $stage = $deal->stage;
            if ($stage === null) {
                continue;
            }
            $days = (int) $deal->stage_entered_at->diffInDays($now);
            $host = $this->organisations->companyHost($deal->company_id) ?? $this->organisations->currentGroup()->primaryHost ?? '';
            $url = (string) config('uwh.web.scheme', 'https').'://'.$host.'/sales';
            $this->people->notify([(string) $deal->owner_id], (new DealNeedsFollowUp($deal->title, $stage->name, $days, $url))
                ->withBrand($this->organisations->mailBrand($deal->company_id)));
            $this->whatsApp($deal, $stage->name, $days);
            $deal->forceFill(['reminded_at' => $now])->save();
            $sent++;
        }

        return $sent;
    }

    /** Also on WhatsApp, with "Done" and "Remind me tomorrow" buttons, when the owner has a verified number. */
    private function whatsApp(Deal $deal, string $stage, int $days): void
    {
        $owner = (string) $deal->owner_id;
        $phone = $this->people->verifiedPhones([$owner])[$owner] ?? null;
        if ($phone === null || ! $this->whatsapp->available($deal->company_id)) {
            return;
        }
        $this->whatsapp->send($deal->company_id, $phone, "Time to follow up: “{$deal->title}” has been in {$stage} for {$days} days.", [
            "uwh:sal:{$deal->id}:d" => 'Done, followed up',
            "uwh:sal:{$deal->id}:t" => 'Remind me tomorrow',
        ], [$deal->title, $stage], (string) config('uwh.inbox.whatsapp.follow_up_template'));
    }
}

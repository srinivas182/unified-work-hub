<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Sales\Models\Deal;
use App\Modules\Sales\Models\Stage;
use App\Modules\Sales\Notifications\DealNeedsFollowUp;
use Illuminate\Support\Carbon;

/**
 * "When a deal has been in this stage for N days, remind its owner" (Sprint
 * 21C). Runs inside one group's context; each deal is reminded once per
 * stage (moving it on starts again).
 */
final readonly class FollowUps
{
    public function __construct(private People $people, private Organisations $organisations) {}

    public function run(?Carbon $now = null): int
    {
        $now ??= Carbon::now();
        $stages = Stage::query()->where('kind', 'open')->whereNotNull('remind_after_days')->get()->keyBy('id');
        if ($stages->isEmpty()) {
            return 0;
        }
        $sent = 0;
        $deals = Deal::query()->where('status', 'open')->whereNull('reminded_at')->whereNotNull('owner_id')->whereIn('stage_id', $stages->keys())->limit(1000)->get();
        foreach ($deals as $deal) {
            $stage = $stages->get($deal->stage_id);
            if ($stage === null || $deal->stage_entered_at->gt($now->copy()->subDays((int) $stage->remind_after_days))) {
                continue;
            }
            $host = $this->organisations->companyHost($deal->company_id) ?? $this->organisations->currentGroup()->primaryHost ?? '';
            $url = (string) config('uwh.web.scheme', 'https').'://'.$host.'/sales';
            $this->people->notify([(string) $deal->owner_id], (new DealNeedsFollowUp($deal->title, $stage->name, (int) $deal->stage_entered_at->diffInDays($now), $url))
                ->withBrand($this->organisations->mailBrand($deal->company_id)));
            $deal->forceFill(['reminded_at' => $now])->save();
            $sent++;
        }

        return $sent;
    }
}

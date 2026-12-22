<?php

declare(strict_types=1);

namespace App\Modules\Sales\Listeners;

use App\Modules\Billing\Events\QuoteAccepted;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Sales\Models\Deal;
use App\Modules\Sales\Models\ReminderDue;
use App\Modules\Sales\Models\Stage;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;

/** The client accepted the deal's quote: the deal is won, at the accepted total (Sprint 22B). */
final readonly class WinDealFromQuote
{
    public function __construct(private TenantContextManager $tenancy, private Organisations $organisations) {}

    public function handle(QuoteAccepted $event): void
    {
        if ($event->dealId === null) {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($event->groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($event->groupId, $companies), function () use ($event): void {
            $deal = Deal::query()->where('company_id', $event->companyId)->find($event->dealId);
            $won = $deal !== null ? Stage::query()->where('company_id', $deal->company_id)->where('kind', 'won')->first() : null;
            if (! $deal instanceof Deal || ! $won instanceof Stage || $deal->status !== 'open') {
                return;
            }
            $now = Carbon::now();
            $deal->forceFill(['stage_id' => $won->id, 'status' => 'won', 'value_minor' => $event->totalMinor, 'closed_at' => $now,
                'stage_entered_at' => $now, 'last_activity_at' => $now])->save();
            ReminderDue::query()->where('deal_id', $deal->id)->delete();
        });
    }
}

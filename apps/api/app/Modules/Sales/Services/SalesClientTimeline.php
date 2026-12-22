<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Clients\Contracts\ClientTimelineSource;
use App\Modules\Sales\Models\Deal;
use App\Modules\Sales\Permissions;

/** A client's deals on their page (Sprint 21C), from companies where the person sees deals. */
final readonly class SalesClientTimeline implements ClientTimelineSource
{
    public function __construct(private SalesAccess $access) {}

    public function forClient(string $clientId, array $emails, array $phones): array
    {
        $companies = $this->access->companies(Permissions::VIEW);
        if ($companies === []) {
            return [];
        }

        return array_values(Deal::query()->with('stage')->where('client_id', $clientId)->whereIn('company_id', $companies)->latest('last_activity_at')->limit(30)->get()
            ->map(fn (Deal $d): array => [
                'kind' => 'deal', 'id' => $d->id, 'title' => $d->title,
                'detail' => 'R '.number_format($d->value_minor / 100, 0, '.', ' '),
                'at' => $d->last_activity_at->toIso8601String(), 'status' => $d->stage?->name, 'company_id' => $d->company_id, 'link' => '/sales',
            ])->all());
    }
}

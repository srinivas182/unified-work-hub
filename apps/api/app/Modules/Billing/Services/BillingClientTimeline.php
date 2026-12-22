<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Quote;
use App\Modules\Billing\Permissions;
use App\Modules\Clients\Contracts\ClientTimelineSource;

/** A client's quotes on their page (Sprint 22A), from companies where the person sees quotes. */
final readonly class BillingClientTimeline implements ClientTimelineSource
{
    private const STATUS = ['draft' => 'Draft'];

    public function __construct(private BillingAccess $access) {}

    public function forClient(string $clientId, array $emails, array $phones): array
    {
        $companies = $this->access->companies(Permissions::VIEW);
        if ($companies === []) {
            return [];
        }

        return array_values(Quote::query()->where('client_id', $clientId)->whereIn('company_id', $companies)->latest('updated_at')->limit(30)->get()
            ->map(fn (Quote $q): array => [
                'kind' => 'quote', 'id' => $q->id, 'title' => 'Quote '.$q->number.($q->title !== null ? ': '.$q->title : ''),
                'detail' => 'R '.number_format($q->total_minor / 100, 2, '.', ' '),
                'at' => ($q->updated_at ?? $q->issued_on)->toIso8601String(), 'status' => self::STATUS[$q->status] ?? ucfirst($q->status),
                'company_id' => $q->company_id, 'link' => '/quotes/'.$q->id,
            ])->all());
    }
}

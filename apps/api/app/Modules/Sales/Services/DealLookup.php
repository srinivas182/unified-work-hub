<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Contracts\DealDirectory;
use App\Modules\Sales\Contracts\DealRef;
use App\Modules\Sales\Models\Deal;
use App\Modules\Sales\Permissions;

/** {@see DealDirectory}: only deals in companies where the person sees deals. */
final readonly class DealLookup implements DealDirectory
{
    public function __construct(private SalesAccess $access) {}

    public function find(string $dealId): ?DealRef
    {
        $deal = Deal::query()->whereKey($dealId)->first();
        if (! $deal instanceof Deal || ! $this->access->can(Permissions::VIEW, $deal->company_id)) {
            return null;
        }

        return new DealRef($deal->id, $deal->company_id, $deal->client_id, $deal->title, $deal->value_minor, $deal->currency);
    }
}

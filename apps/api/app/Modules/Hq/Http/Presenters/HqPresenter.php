<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Presenters;

use App\Modules\ControlPlane\Data\CustomerSummary;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\Subscription;
use App\Modules\Hq\Services\CustomerAccount;
use App\Support\Features\FeatureFlags;

final readonly class HqPresenter
{
    public function __construct(private CustomerAccount $accounts) {}

    /** @return array<string, mixed> */
    public function customer(CustomerSummary $c, ?Subscription $subscription = null): array
    {
        $subscription ??= Subscription::query()->with('package')->where('group_id', $c->groupId)->first();
        $package = $subscription?->package;

        return [
            'id' => $c->groupId,
            'name' => $c->name,
            'slug' => $c->slug,
            'status' => $c->status,
            'stage' => $c->stage,
            'cell' => $c->cell,
            'region' => $c->region,
            'host' => $c->primaryHost,
            'companies' => $c->companies,
            'paid_seats_used' => $c->paidSeats,
            'guests' => $c->guests,
            'usage_reported_at' => $c->usageReportedAt?->toIso8601String(),
            'created_at' => $c->createdAt?->toIso8601String(),
            'subscription' => $subscription === null || $package === null ? null : [
                'package_id' => $package->id,
                'package' => $package->name,
                'version' => $package->version,
                'seats' => $subscription->seats,
                'status' => $subscription->status,
                'trial_ends_on' => $subscription->trial_ends_on?->toDateString(),
                // Integer minor units: seats × price. Guests are free.
                'monthly_minor' => $subscription->seats * $package->price_per_seat_minor,
                'currency' => $package->currency,
                'over_by' => max(0, $c->paidSeats - $subscription->seats),
            ],
        ];
    }

    /**
     * Many customers, loading their subscriptions in one query.
     *
     * @param  list<CustomerSummary>  $customers
     * @return list<array<string, mixed>>
     */
    public function customers(array $customers): array
    {
        $subscriptions = Subscription::query()->with('package')
            ->whereIn('group_id', array_map(static fn (CustomerSummary $c): string => $c->groupId, $customers))->get()->keyBy('group_id');

        return array_map(fn (CustomerSummary $c): array => $this->customer($c, $subscriptions->get($c->groupId)), $customers);
    }

    /** @return array<string, mixed> */
    public function customerDetail(CustomerSummary $c): array
    {
        $features = [];
        foreach ($this->accounts->features($c->groupId) as $flag => $state) {
            $features[] = ['key' => $flag, 'description' => FeatureFlags::describe($flag), ...$state];
        }

        return [...$this->customer($c), 'features' => $features];
    }

    /** @return array<string, mixed> */
    public function package(Package $p, int $customers = 0): array
    {
        return [
            'id' => $p->id,
            'key' => $p->key,
            'version' => $p->version,
            'name' => $p->name,
            'description' => $p->description,
            'status' => $p->status,
            'modules' => $p->modules,
            'features' => $p->features,
            'price_per_seat_minor' => $p->price_per_seat_minor,
            'currency' => $p->currency,
            'min_seats' => $p->min_seats,
            'limits' => ['companies' => $p->limits['companies'] ?? null, 'people' => $p->limits['people'] ?? null],
            'trial_days' => $p->trial_days,
            'guests_free' => $p->guests_free,
            'published_at' => $p->published_at?->toIso8601String(),
            'customers' => $customers,
        ];
    }
}

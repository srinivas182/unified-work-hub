<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Jobs\SyncCustomerStatus;
use App\Modules\Hq\Models\FeatureOverride;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\Subscription;
use App\Modules\Hq\Models\SubscriptionAddon;
use App\Support\Features\FeatureFlags;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A customer's subscription, feature switches and access, as HQ manages them.
 * Changes are pushed to the customer's cell straight away.
 */
final readonly class CustomerAccount
{
    public function __construct(private Customers $customers, private HqAudit $audit) {}

    public function subscribe(string $groupId, string $packageId, int $seats, string $status, ?Carbon $trialEndsOn): Subscription
    {
        $this->assertCustomer($groupId);
        $package = Package::query()->findOrFail($packageId);
        $current = Subscription::query()->where('group_id', $groupId)->first();
        // A customer may stay on a superseded version they already have; new choices must be on sale.
        if ($package->status !== Package::STATUS_PUBLISHED && $current?->package_id !== $package->id) {
            throw self::invalid('package_id', 'Choose a package that is on sale.');
        }
        if ($seats < $package->min_seats) {
            throw self::invalid('seats', "This package needs at least {$package->min_seats} seats.");
        }

        $subscription = DB::transaction(function () use ($groupId, $package, $seats, $status, $trialEndsOn, $current): Subscription {
            $before = $current?->only(['package_id', 'seats', 'status']);
            // Sprint 53I: the 90 days count from the day it became cancelled; coming back clears them.
            $clock = $status === 'cancelled'
                ? ['cancelled_on' => $current?->status === 'cancelled' && $current->cancelled_on !== null ? $current->cancelled_on : now('Africa/Johannesburg')->toDateString()]
                : ['cancelled_on' => null, 'deletion_warned_on' => null, 'deletion_final_on' => null];
            $subscription = Subscription::query()->updateOrCreate(['group_id' => $groupId],
                ['package_id' => $package->id, 'seats' => $seats, 'status' => $status, 'trial_ends_on' => $trialEndsOn] + $clock);
            $this->audit->record('hq.subscription.changed', 'customer', $groupId,
                ['before' => $before, 'after' => ['package' => "{$package->key} v{$package->version}", 'seats' => $seats, 'status' => $status]]);

            return $subscription;
        });
        $this->syncFeatures($groupId);
        $this->syncEntitlements($groupId, $package, $subscription);
        SyncCustomerStatus::dispatch($groupId)->afterCommit(); // Trial → Active in HQ's list once they pay

        return $subscription;
    }

    /** true / false forces a feature for this customer; null goes back to what the package says. */
    public function setFeature(HqStaff $staff, string $groupId, string $feature, ?bool $enabled): void
    {
        $this->assertCustomer($groupId);
        if (! in_array($feature, FeatureFlags::ALL, true)) {
            throw self::invalid('feature', 'Unknown feature.');
        }

        DB::transaction(function () use ($staff, $groupId, $feature, $enabled): void {
            if ($enabled === null) {
                FeatureOverride::query()->where('group_id', $groupId)->where('feature', $feature)->delete();
            } else {
                FeatureOverride::query()->updateOrCreate(['group_id' => $groupId, 'feature' => $feature], ['enabled' => $enabled, 'set_by' => $staff->id]);
            }
            $this->audit->record('hq.feature.changed', 'customer', $groupId, ['feature' => $feature, 'enabled' => $enabled]);
        });
        $this->syncFeatures($groupId);
    }

    /**
     * What each feature is for this customer, and why.
     *
     * @return array<string, array{enabled: bool, source: 'package'|'override'|'default'}>
     */
    public function features(string $groupId): array
    {
        $package = Subscription::query()->with('package')->where('group_id', $groupId)->first()?->package;
        $overrides = FeatureOverride::query()->where('group_id', $groupId)->pluck('enabled', 'feature');
        $result = [];
        foreach (FeatureFlags::ALL as $flag) {
            $result[$flag] = match (true) {
                $overrides->has($flag) => ['enabled' => (bool) $overrides[$flag], 'source' => 'override'],
                in_array($flag, $package->features ?? [], true) => ['enabled' => true, 'source' => 'package'],
                default => ['enabled' => false, 'source' => 'default'],
            };
        }

        return $result;
    }

    public function pause(string $groupId, string $reason): void
    {
        $this->assertCustomer($groupId);
        $this->customers->setStatus($groupId, 'suspended', $reason);
        $this->audit->record('hq.customer.paused', 'customer', $groupId, ['reason' => $reason]);
    }

    public function resume(string $groupId): void
    {
        $this->assertCustomer($groupId);
        $this->customers->setStatus($groupId, 'active', null);
        $this->audit->record('hq.customer.resumed', 'customer', $groupId);
    }

    /** Pushes the effective switches to the cell (explicit values only; others stay at the default). */
    private function syncFeatures(string $groupId): void
    {
        $push = [];
        foreach ($this->features($groupId) as $flag => $state) {
            $push[$flag] = $state['source'] === 'default' ? null : $state['enabled'];
        }
        $this->customers->pushFeatures($groupId, $push);
    }

    /** Pushes the package's modules again, with the add-ons' (Sprint 57H). */
    public function refreshEntitlements(string $groupId): void
    {
        $subscription = Subscription::query()->with('package')->where('group_id', $groupId)->first();
        if ($subscription?->package !== null) {
            $this->syncEntitlements($groupId, $subscription->package, $subscription);
        }
    }

    /** The package's modules and limits apply in the cell straight away: no deploy (Sprint 29A). */
    private function syncEntitlements(string $groupId, Package $package, Subscription $subscription): void
    {
        // Sprint 57H: add-ons that switch a part of the hub on (not ended yet).
        $extra = SubscriptionAddon::query()->join('hq_addons', 'hq_addons.id', '=', 'hq_subscription_addons.addon_id')
            ->where('hq_subscription_addons.group_id', $groupId)->whereNotNull('hq_addons.module')
            ->where(fn ($q) => $q->whereNull('hq_subscription_addons.ends_on')->orWhere('hq_subscription_addons.ends_on', '>', now('Africa/Johannesburg')->toDateString()))
            ->pluck('hq_addons.module')->all();
        $modules = array_values(array_unique([...$package->modules, ...array_filter($extra, is_string(...))]));
        $offers = Package::query()->where('status', Package::STATUS_PUBLISHED)->orderBy('price_per_seat_minor')->get()
            ->map(fn (Package $p): array => ['key' => $p->key, 'name' => $p->name, 'modules' => $p->modules])->values()->all();
        $this->customers->pushEntitlements($groupId, ['package' => ['key' => $package->key, 'name' => $package->name], 'modules' => $modules,
            'limits' => ['companies' => $package->limits['companies'] ?? null, 'people' => $package->limits['people'] ?? null,
                // R2 (ADR-0168): AI credits a month for the whole workspace, from the package's credits a person.
                'ai_credits' => max(0, (int) ($package->limits['ai_credits_per_person'] ?? config('uwh.ai.credits_per_person_default', 50))) * max(1, (int) $subscription->seats)],
            'status' => $subscription->status,
            'trial_ends_on' => $subscription->trial_ends_on?->toDateString(), 'trial_days' => $package->trial_days, 'offers' => array_values($offers)]);
    }

    private function assertCustomer(string $groupId): void
    {
        $customer = $this->customers->find($groupId);
        if ($customer === null) {
            throw new ProblemException(404, 'not-found', 'Not found', 'No customer with this id.');
        }
        if ($customer->status === 'deleted') {
            throw new ProblemException(409, 'deleted', 'Deleted', 'This workspace was deleted after it cancelled. They can sign up again.');
        }
    }

    private static function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}

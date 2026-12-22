<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqFeedback;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Subscription;
use App\Modules\Hq\Services\HqAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/** HQ's front page: the business at a glance (Sprint 20E). Counts only, never customer data. */
final readonly class OverviewController
{
    public function __construct(private Customers $customers) {}

    /**
     * Overview.
     *
     * Customers by status and per week, monthly revenue, seats sold and used,
     * trials ending soon, customers over their seats, ideas waiting, and each
     * cell's health.
     */
    public function __invoke(): JsonResponse
    {
        $staff = Auth::guard('hq')->user();
        HqAccess::authorize($staff instanceof HqStaff ? $staff : throw new \LogicException('HQ staff expected.'), HqAccess::CUSTOMERS_VIEW);

        $stats = $this->customers->overview();
        $subscriptions = Subscription::query()->with('package')->whereIn('status', ['active', 'trial'])->get();
        $used = $this->customers->paidSeats(array_values($subscriptions->pluck('group_id')->all()));

        $revenue = [];
        $seatsSold = 0;
        $over = 0;
        $trialsEnding = 0;
        foreach ($subscriptions as $sub) {
            $package = $sub->package;
            if ($package === null) {
                continue;
            }
            if ($sub->status === 'active') {
                $revenue[$package->currency] = ($revenue[$package->currency] ?? 0) + $sub->seats * $package->price_per_seat_minor;
                $seatsSold += $sub->seats;
            }
            if (($used[$sub->group_id] ?? 0) > $sub->seats) {
                $over++;
            }
            if ($sub->status === 'trial' && $sub->trial_ends_on !== null && $sub->trial_ends_on->lte(now()->addDays(7))) {
                $trialsEnding++;
            }
        }

        return response()->json(['data' => [
            'customers' => $stats['by_status'] + ['total' => array_sum($stats['by_status'])],
            'new_per_week' => $stats['new_per_week'],
            'monthly_revenue' => array_map(fn (string $currency, int $minor): array => ['currency' => $currency, 'minor' => $minor], array_keys($revenue), array_values($revenue)),
            'seats' => ['sold' => $seatsSold, 'used' => $stats['paid_seats'], 'guests' => $stats['guests']],
            'attention' => [
                'over_seats' => $over,
                'trials_ending' => $trialsEnding,
                'feedback_waiting' => HqFeedback::query()->where('status', 'new')->count(),
            ],
            'cells' => $stats['cells'],
        ]]);
    }
}

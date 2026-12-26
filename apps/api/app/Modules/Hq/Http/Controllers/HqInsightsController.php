<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqFeedback;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\Partner;
use App\Modules\Hq\Models\PartnerReferral;
use App\Modules\Hq\Models\Subscription;
use App\Modules\Hq\Services\HqAccess;
use App\Support\Http\ProblemException;
use App\Support\Insights\Insight;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * The numbers at the top of HQ's list pages (Sprint 53A, ADR-0146). Counts only,
 * never customer names or messages. Anyone who can see customers can see these.
 */
final readonly class HqInsightsController
{
    public function __construct(private Customers $customers) {}

    public function __invoke(string $page): JsonResponse
    {
        $staff = Auth::guard('hq')->user();
        HqAccess::authorize($staff instanceof HqStaff ? $staff : throw new \LogicException('HQ staff expected.'), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => match ($page) {
            'customers' => $this->customerNumbers(),
            'feedback' => $this->feedback(),
            'partners' => $this->partners(),
            'packages' => $this->packages(),
            default => throw new ProblemException(404, 'not-found', 'Not found', 'No numbers for this page yet.'),
        }]);
    }

    /** @return array<string, mixed> */
    private function customerNumbers(): array
    {
        $o = $this->customers->overview(8);
        $by = $o['by_status'];
        $trialsEnding = Subscription::query()->where('status', 'trial')->whereNotNull('trial_ends_on')->where('trial_ends_on', '<=', now()->addDays(7))->count();
        $words = ['active' => 'Paying or active', 'trial' => 'On a trial', 'suspended' => 'Paused', 'quarantined' => 'Quarantined'];

        return [
            'kpis' => [
                Insight::kpi('total', 'Customers', array_sum($by)),
                Insight::kpi('new_month', 'Signed up this month', $this->customers->newSince(Insight::startOfMonth()), tone: 'good'),
                Insight::kpi('trial', 'On a trial', (int) ($by['trial'] ?? 0), link: '/customers?status=trial'),
                Insight::kpi('trials_ending', 'Trials ending in 7 days', $trialsEnding, tone: $trialsEnding > 0 ? 'warn' : 'neutral'),
                Insight::kpi('paused', 'Paused', (int) ($by['suspended'] ?? 0), tone: Insight::zeroIsGood((int) ($by['suspended'] ?? 0)), link: '/customers?status=suspended'),
            ],
            'series' => ['title' => 'New customers each week', 'unit' => 'customers', 'points' => array_map(fn (array $w): array => ['key' => $w['week'], 'value' => $w['count']], $o['new_per_week'])],
            'breakdown' => ['title' => 'Customers by status', 'items' => array_values(array_filter(array_map(fn (string $k): array => ['label' => $words[$k], 'value' => (int) ($by[$k] ?? 0)], array_keys($words)), fn (array $i): bool => $i['value'] > 0))],
        ];
    }

    /** @return array<string, mixed> */
    private function feedback(): array
    {
        $open = HqFeedback::query()->whereNull('merged_into')->whereIn('status', ['new', 'planned', 'working']);
        $new = (clone $open)->where('status', 'new')->count();
        $words = ['new' => 'New', 'planned' => 'Planned', 'working' => 'Being built', 'done' => 'Done', 'declined' => 'Not now'];
        $by = HqFeedback::query()->whereNull('merged_into')->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'kpis' => [
                Insight::kpi('new', 'Waiting for a reply', $new, tone: $new > 0 ? 'warn' : 'good'),
                Insight::kpi('ideas', 'Open ideas', (clone $open)->where('kind', 'idea')->count()),
                Insight::kpi('issues', 'Open issues', (clone $open)->where('kind', 'issue')->count(), tone: Insight::zeroIsGood((clone $open)->where('kind', 'issue')->count())),
                Insight::kpi('done_month', 'Done this month', HqFeedback::query()->where('status', 'done')->where('updated_at', '>=', Insight::startOfMonth())->count(), tone: 'good'),
            ],
            'series' => ['title' => 'Ideas and issues sent each week', 'unit' => 'items', 'points' => Insight::weekly(HqFeedback::query()->whereNull('merged_into'), 'created_at')],
            'breakdown' => ['title' => 'Everything, by where it stands', 'items' => array_values(array_filter(array_map(fn (string $k): array => ['label' => $words[$k], 'value' => (int) ($by[$k] ?? 0)], array_keys($words)), fn (array $i): bool => $i['value'] > 0))],
        ];
    }

    /** @return array<string, mixed> */
    private function partners(): array
    {
        $refs = PartnerReferral::query();
        $invited = (clone $refs)->count();
        $signed = (clone $refs)->whereNotNull('signed_up_at')->count();
        $paid = (clone $refs)->whereNotNull('first_paid_at')->count();

        return [
            'kpis' => [
                Insight::kpi('active', 'Active partners', Partner::query()->where('status', 'active')->count()),
                Insight::kpi('referrals', 'Businesses referred', $invited),
                Insight::kpi('signed', 'Signed up', $signed, hint: $invited > 0 ? (int) round($signed / $invited * 100).'% of referred' : null),
                Insight::kpi('paying', 'Now paying', $paid, tone: 'good'),
            ],
            'series' => ['title' => 'Referrals each week', 'unit' => 'referrals', 'points' => Insight::weekly(PartnerReferral::query(), 'created_at')],
            'breakdown' => $invited > 0 ? ['title' => 'From referral to paying', 'items' => [
                ['label' => 'Referred', 'value' => $invited], ['label' => 'Signed up', 'value' => $signed], ['label' => 'Paying', 'value' => $paid],
            ]] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function packages(): array
    {
        $packages = Package::query()->where('status', 'published')->get(['id', 'name', 'currency', 'price_per_seat_minor']);
        $subs = Subscription::query()->whereIn('status', ['active', 'trial'])->toBase()
            ->selectRaw("package_id, count(*) as n, coalesce(sum(seats) filter (where status = 'active'), 0) as seats, count(*) filter (where status = 'trial') as trials")
            ->groupBy('package_id')->get()->keyBy('package_id');
        $revenue = 0;
        $seats = 0;
        $trials = 0;
        foreach ($packages as $p) {
            $row = $subs->get($p->id);
            if ($row !== null && $p->currency === 'ZAR') {
                $revenue += (int) $row->seats * $p->price_per_seat_minor;
            }
            $seats += (int) ($row->seats ?? 0);
            $trials += (int) ($row->trials ?? 0);
        }

        return [
            'kpis' => [
                Insight::kpi('published', 'Packages on sale', $packages->count()),
                Insight::kpi('revenue', 'Monthly revenue', $revenue, 'rands', 'good'),
                Insight::kpi('seats', 'Seats paid for', $seats),
                Insight::kpi('trials', 'On a free trial', $trials),
            ],
            'series' => null,
            'breakdown' => ['title' => 'Customers on each package', 'items' => array_values(array_filter($packages->map(fn (Package $p): array => ['label' => $p->name, 'value' => (int) ($subs->get($p->id)->n ?? 0)])->all(), fn (array $i): bool => $i['value'] > 0))],
        ];
    }
}

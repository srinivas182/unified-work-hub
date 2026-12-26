<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqAbuseReport;
use App\Modules\Hq\Models\HqFeedback;
use App\Modules\Hq\Models\HqIncident;
use App\Modules\Hq\Models\HqQuarantine;
use App\Modules\Hq\Models\HqSecurityCompromise;
use App\Modules\Hq\Models\HqSecurityReport;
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
        $staff = $staff instanceof HqStaff ? $staff : throw new \LogicException('HQ staff expected.');
        HqAccess::authorize($staff, match ($page) {
            'security-reports' => HqAccess::SECURITY_MANAGE,
            'sign-ups' => HqAccess::PLATFORM_MANAGE,
            default => HqAccess::CUSTOMERS_VIEW,
        });

        return response()->json(['data' => Insight::decorate(match ($page) {
            'customers' => $this->customerNumbers(),
            'cells' => $this->cells(),
            'status' => $this->status(),
            'quarantines' => $this->quarantines(),
            'security-compromises' => $this->compromises(),
            'security-reports' => $this->reports(),
            'sign-ups' => $this->signUps(),
            'feedback' => $this->feedback(),
            'partners' => $this->partners(),
            'packages' => $this->packages(),
            default => throw new ProblemException(404, 'not-found', 'Not found', 'No numbers for this page yet.'),
        })]);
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
            'series' => ['kpi' => 'new_month', 'title' => 'New customers each week', 'unit' => 'customers', 'points' => array_map(fn (array $w): array => ['key' => $w['week'], 'value' => $w['count']], $o['new_per_week'])],
            'breakdown' => ['title' => 'Customers by status', 'kind' => 'segments', 'items' => array_values(array_filter(array_map(fn (string $k): array => ['label' => $words[$k], 'value' => (int) ($by[$k] ?? 0)], array_keys($words)), fn (array $i): bool => $i['value'] > 0))],
        ];
    }

    /** @return array<string, mixed> */
    private function cells(): array
    {
        $cells = $this->customers->overview(8)['cells'];
        $words = ['active' => 'Taking customers', 'full' => 'Full', 'draining' => 'Moving customers off', 'retired' => 'Retired'];

        return [
            'kpis' => [
                Insight::kpi('cells', 'Cells', count($cells)),
                Insight::kpi('customers', 'Customers on cells', array_sum(array_column($cells, 'customers'))),
                Insight::kpi('silent', 'Workspaces not reporting', $silent = array_sum(array_column($cells, 'not_reporting')), tone: Insight::zeroIsGood($silent)),
                Insight::kpi('regions', 'Regions', count(array_unique(array_column($cells, 'region')))),
            ],
            'series' => null,
            'breakdown' => $cells !== [] ? ['title' => 'Customers on each cell', 'items' => array_map(fn (array $c): array => ['label' => $c['key'].' ('.($words[$c['status']] ?? $c['status']).')', 'value' => $c['customers']], $cells)] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function status(): array
    {
        $since = now()->subDays(90);
        $incidents = HqIncident::query()->where('started_at', '>=', $since)->get(['impact', 'started_at', 'resolved_at']);
        $downMinutes = (int) $incidents->where('impact', 'major')->sum(fn (HqIncident $i): int => (int) $i->started_at->diffInMinutes($i->resolved_at ?? now()));
        $uptime = round(100 - $downMinutes / (90 * 24 * 60) * 100, 2);
        $resolved = $incidents->whereNotNull('resolved_at');
        $fixMinutes = $resolved->map(fn (HqIncident $i): float => $i->started_at->diffInMinutes($i->resolved_at ?? now()))->all();
        $mttr = $fixMinutes !== [] ? (int) round(array_sum($fixMinutes) / count($fixMinutes)) : null;

        return [
            'kpis' => [
                Insight::kpi('open', 'Incidents open now', $open = HqIncident::query()->whereNull('resolved_at')->count(), tone: Insight::zeroIsGood($open)),
                Insight::kpi('uptime', 'Up (90 days, major incidents)', $uptime, 'percent', $uptime >= 99.9 ? 'good' : 'warn'),
                Insight::kpi('incidents', 'Incidents in 90 days', $incidents->count()),
                Insight::kpi('mttr', 'Average time to fix', $mttr, hint: $mttr !== null ? 'minutes' : 'No incidents fixed yet'),
            ],
            'series' => ['title' => 'Incidents each week', 'unit' => 'incidents', 'points' => Insight::weekly(HqIncident::query(), 'started_at')],
            'breakdown' => $incidents->isNotEmpty() ? ['title' => 'Last 90 days, by impact', 'items' => array_values($incidents->groupBy('impact')->map(fn ($g, $k): array => ['label' => ucfirst(str_replace('_', ' ', (string) $k)), 'value' => $g->count()])->all())] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function quarantines(): array
    {
        return [
            'kpis' => [
                Insight::kpi('active', 'Quarantined now', $active = HqQuarantine::query()->where('status', 'active')->count(), tone: $active > 0 ? 'bad' : 'good'),
                Insight::kpi('requested', 'Waiting for a second person', $waiting = HqQuarantine::query()->where('status', 'requested')->count(), tone: $waiting > 0 ? 'warn' : 'neutral'),
                Insight::kpi('released_90', 'Released in 90 days', HqQuarantine::query()->where('status', 'released')->where('released_at', '>=', now()->subDays(90))->count()),
                // Sprint 54B (in place of "All time"): reports from the "Report it" link, waiting for someone to look.
                Insight::kpi('reports', 'Reports waiting', $reports = HqAbuseReport::query()->where('status', 'new')->count(), tone: $reports > 0 ? 'warn' : 'good'),
            ],
            'series' => ['title' => 'Quarantines asked for each week', 'unit' => 'requests', 'points' => Insight::weekly(HqQuarantine::query(), 'requested_at')],
            'breakdown' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function compromises(): array
    {
        $open = HqSecurityCompromise::query()->whereIn('status', ['open', 'contained']);
        $untold = (clone $open)->whereNull('customers_told_at')->count();

        return [
            'kpis' => [
                Insight::kpi('open', 'Open', (clone $open)->count(), tone: (clone $open)->count() > 0 ? 'bad' : 'good'),
                Insight::kpi('untold', 'Customers not told yet', $untold, tone: Insight::zeroIsGood($untold), hint: 'POPIA section 22: as soon as reasonably possible'),
                Insight::kpi('regulator', 'Not reported to the Regulator yet', $nr = (clone $open)->whereNull('regulator_told_at')->count(), tone: Insight::zeroIsGood($nr)),
                Insight::kpi('closed_year', 'Closed this year', HqSecurityCompromise::query()->where('status', 'closed')->where('updated_at', '>=', now(Insight::TZ)->startOfYear()->utc())->count()),
            ],
            'series' => null,
            'breakdown' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function reports(): array
    {
        $words = ['new' => 'New', 'triaging' => 'Being checked', 'valid' => 'Valid, to fix', 'invalid' => 'Not a problem', 'duplicate' => 'Duplicate', 'fixed' => 'Fixed'];
        $by = HqSecurityReport::query()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $toFix = (int) ($by['valid'] ?? 0);

        return [
            'kpis' => [
                Insight::kpi('new', 'New reports', (int) ($by['new'] ?? 0), tone: ((int) ($by['new'] ?? 0)) > 0 ? 'warn' : 'good'),
                Insight::kpi('to_fix', 'Valid, still to fix', $toFix, tone: Insight::zeroIsGood($toFix)),
                Insight::kpi('fixed_90', 'Fixed in 90 days', HqSecurityReport::query()->where('status', 'fixed')->where('fixed_at', '>=', now()->subDays(90))->count(), tone: 'good'),
                Insight::kpi('rewards', 'Rewards paid this year', (int) HqSecurityReport::query()->whereNotNull('paid_at')->where('paid_at', '>=', now(Insight::TZ)->startOfYear()->utc())->sum('reward_minor'), 'rands'),
            ],
            'series' => ['title' => 'Reports received each week', 'unit' => 'reports', 'points' => Insight::weekly(HqSecurityReport::query(), 'created_at')],
            'breakdown' => ['title' => 'By where they stand', 'kind' => 'segments', 'items' => array_values(array_filter(array_map(fn (string $k): array => ['label' => $words[$k], 'value' => (int) ($by[$k] ?? 0)], array_keys($words)), fn (array $i): bool => $i['value'] > 0))],
        ];
    }

    /** @return array<string, mixed> */
    private function signUps(): array
    {
        $by = $this->customers->overview(8);

        return [
            'kpis' => [
                Insight::kpi('today', 'Sign-ups today', $this->customers->newSince(Insight::startOfToday())),
                Insight::kpi('week', 'This week', $this->customers->newSince(Insight::startOfWeek())),
                Insight::kpi('month', 'This month', $this->customers->newSince(Insight::startOfMonth()), tone: 'good'),
                Insight::kpi('trials', 'On a trial now', (int) ($by['by_status']['trial'] ?? 0)),
            ],
            'series' => ['kpi' => 'week', 'title' => 'Sign-ups each week', 'unit' => 'sign-ups', 'points' => array_map(fn (array $w): array => ['key' => $w['week'], 'value' => $w['count']], $by['new_per_week'])],
            'breakdown' => null,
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
            'breakdown' => ['title' => 'Everything, by where it stands', 'kind' => 'segments', 'items' => array_values(array_filter(array_map(fn (string $k): array => ['label' => $words[$k], 'value' => (int) ($by[$k] ?? 0)], array_keys($words)), fn (array $i): bool => $i['value'] > 0))],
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
            'breakdown' => $invited > 0 ? ['title' => 'From referral to paying', 'kind' => 'funnel', 'items' => [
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
            'breakdown' => ['title' => 'Customers on each package', 'kind' => 'segments', 'items' => array_values(array_filter($packages->map(fn (Package $p): array => ['label' => $p->name, 'value' => (int) ($subs->get($p->id)->n ?? 0)])->all(), fn (array $i): bool => $i['value'] > 0))],
        ];
    }
}

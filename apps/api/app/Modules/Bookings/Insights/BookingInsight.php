<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Insights;

use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Bookings: today, this week, booked online, cancellations, by service (Sprint 53C, ADR-0146). */
final readonly class BookingInsight implements ModuleInsight
{
    public function __construct(private Access $access) {}

    public function module(): string
    {
        return 'bookings';
    }

    public function switchKey(): string
    {
        return 'bookings';
    }

    public function insights(?string $companyId): array
    {
        $companies = Insight::companies($this->allowed([Permissions::VIEW, Permissions::MANAGE]), $companyId, 'You can’t see bookings here.');
        $base = fn (): Builder => Booking::query()->whereIn('company_id', $companies);
        $week = fn (): Builder => $base()->where('starts_at', '>=', Insight::startOfWeek())->where('starts_at', '<', Insight::startOfWeek()->addWeek());
        $all = $week()->count();
        $cancelled = $week()->where('status', 'cancelled')->count();
        $services = $week()->where('status', '!=', 'cancelled')->toBase()->selectRaw('service_name, count(*) as n')->groupBy('service_name')->orderByDesc('n')->limit(6)->pluck('n', 'service_name');

        $heatmap = Insight::weekHours($base()->where('status', '!=', 'cancelled'), 'starts_at', 'When people book in (last 8 weeks)');

        return [
            'kpis' => [
                Insight::kpi('today', 'Booked today', $base()->where('status', 'booked')->whereBetween('starts_at', [Insight::startOfToday(), Insight::startOfToday()->addDay()])->count(), link: '/bookings'),
                Insight::kpi('week', 'This week', $all - $cancelled),
                Insight::kpi('online', 'Booked online this week', $week()->where('via', 'online')->count(), hint: 'From your booking page'),
                Insight::kpi('cancelled', 'Cancelled this week', $cancelled, tone: $all > 0 && $cancelled / $all > 0.15 ? 'warn' : 'neutral'),
            ],
            'series' => ['kpi' => 'week', 'title' => 'Bookings each week', 'unit' => 'bookings', 'points' => Insight::weekly($base()->where('status', '!=', 'cancelled'), 'starts_at')],
            'breakdown' => count($services) > 0 ? ['title' => 'This week, by service', 'items' => array_values(array_map(fn (string $k, mixed $n): array => ['label' => $k, 'value' => (int) $n], array_keys($services->all()), $services->all()))] : null,
            'heatmap' => $heatmap,
        ];
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function allowed(array $permissions): array
    {
        $out = [];
        foreach ($permissions as $p) {
            foreach ($this->access->companiesWhere($p) as $c) {
                if (! $this->access->isGuestIn($c)) {
                    $out[] = $c;
                }
            }
        }

        return array_values(array_unique($out));
    }
}

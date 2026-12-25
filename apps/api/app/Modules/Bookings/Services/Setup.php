<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Bookings\Models\Page;
use App\Modules\Bookings\Models\Service;
use App\Modules\Bookings\Permissions;
use App\Support\Http\ProblemException;

/** The booking page and what can be booked (Sprint 43A). */
final readonly class Setup
{
    /** Mon to Fri 08:00 to 17:00, Saturday 08:00 to 12:00: a sensible start. */
    public const DEFAULT_HOURS = ['1' => [['08:00', '17:00']], '2' => [['08:00', '17:00']], '3' => [['08:00', '17:00']], '4' => [['08:00', '17:00']],
        '5' => [['08:00', '17:00']], '6' => [['08:00', '12:00']]];

    public function __construct(private BookingAccess $access, private Availability $availability, private AuditTrail $audit) {}

    public function page(string $companyId): Page
    {
        return Page::query()->where('company_id', $companyId)->first()
            ?? Page::query()->make(['company_id' => $companyId, 'enabled' => false, 'hours' => self::DEFAULT_HOURS, 'notice_hours' => 2, 'days_ahead' => 30,
                'choose_staff' => false, 'phone_required' => true, 'intro' => null]);
    }

    /** @return array<string, mixed> */
    public function show(string $companyId): array
    {
        $this->access->assertSee($companyId);
        $p = $this->page($companyId);

        return ['page' => self::presentPage($p), 'services' => array_values(Service::query()->where('company_id', $companyId)->orderBy('position')->orderBy('name')->get()
            ->map(fn (Service $s): array => [...self::presentService($s), 'staff' => $this->availability->staff($s)])->all()),
            'staff' => $this->availability->staff(new Service(['company_id' => $companyId, 'staff_ids' => []])),
            'can_manage' => $this->access->can(Permissions::MANAGE, $companyId)];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function savePage(string $companyId, array $d): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t change the booking page.');
        $p = $this->page($companyId);
        if (isset($d['hours'])) {
            $d['hours'] = self::cleanHours((array) $d['hours']);
        }
        if (($d['enabled'] ?? $p->enabled) && ! Service::query()->where('company_id', $companyId)->where('active', true)->exists()) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add something people can book first.', ['errors' => ['enabled' => ['Nothing to book yet.']]]);
        }
        $p->fill(array_intersect_key($d, array_flip(['enabled', 'hours', 'notice_hours', 'days_ahead', 'choose_staff', 'phone_required', 'intro'])))->save();
        $this->audit->record('bookings.page.saved', 'company', $companyId, $companyId, ['after' => ['enabled' => $p->enabled]]);

        return $this->show($companyId);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function saveService(string $companyId, ?string $id, array $d): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t change what can be booked.');
        $s = $id !== null ? Service::query()->where('company_id', $companyId)->find($id) : new Service(['company_id' => $companyId, 'position' => (int) Service::query()->where('company_id', $companyId)->max('position') + 1]);
        if (! $s instanceof Service) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That isn’t there.');
        }
        if (isset($d['staff_ids'])) {
            $allowed = array_column($this->availability->staff(new Service(['company_id' => $companyId, 'staff_ids' => []])), 'id');
            $d['staff_ids'] = array_values(array_intersect(array_map('strval', (array) $d['staff_ids']), $allowed));
        }
        $s->fill(array_intersect_key($d, array_flip(['name', 'description', 'minutes', 'buffer_minutes', 'price_minor', 'place', 'staff_ids', 'active'])))->save();
        $this->audit->record('bookings.service.saved', 'company', $companyId, $companyId, ['after' => ['name' => $s->name]]);

        return $this->show($companyId);
    }

    /**
     * Weekday => ordered, non-overlapping [from, to] periods in HH:MM.
     *
     * @param  array<array-key, mixed>  $hours
     * @return array<int|string, list<array{0: string, 1: string}>>
     */
    public static function cleanHours(array $hours): array
    {
        $out = [];
        foreach ($hours as $day => $periods) {
            if (! in_array((string) $day, ['1', '2', '3', '4', '5', '6', '7'], true)) {
                continue;
            }
            $list = [];
            foreach ((array) $periods as $p) {
                [$a, $b] = array_values((array) $p) + [null, null];
                if (! is_string($a) || ! is_string($b) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $a) !== 1 || preg_match('/^([01]\d|2[0-3]):[0-5]\d$|^24:00$/', $b) !== 1 || $a >= $b) {
                    throw new ProblemException(422, 'validation', 'Some details need fixing', 'Opening times must be like 08:00 to 17:00.', ['errors' => ['hours' => ['Check the times.']]]);
                }
                $list[] = [$a, $b];
            }
            usort($list, fn (array $x, array $y): int => strcmp($x[0], $y[0]));
            for ($i = 1; $i < count($list); $i++) {
                if ($list[$i][0] < $list[$i - 1][1]) {
                    throw new ProblemException(422, 'validation', 'Some details need fixing', 'Opening times on one day can’t overlap.', ['errors' => ['hours' => ['Times overlap.']]]);
                }
            }
            if ($list !== []) {
                $out[(string) $day] = $list;
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public static function presentPage(Page $p): array
    {
        return ['company_id' => $p->company_id, 'enabled' => $p->enabled, 'hours' => (object) $p->hours, 'notice_hours' => $p->notice_hours, 'days_ahead' => $p->days_ahead,
            'choose_staff' => $p->choose_staff, 'phone_required' => $p->phone_required, 'intro' => $p->intro];
    }

    /** @return array<string, mixed> */
    public static function presentService(Service $s): array
    {
        return ['id' => $s->id, 'name' => $s->name, 'description' => $s->description, 'minutes' => $s->minutes, 'buffer_minutes' => $s->buffer_minutes,
            'price_minor' => $s->price_minor, 'place' => $s->place, 'staff_ids' => $s->staff_ids, 'active' => $s->active];
    }
}

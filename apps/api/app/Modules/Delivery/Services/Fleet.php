<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Services;

use App\Modules\Delivery\Models\DriverPapers;
use App\Modules\Delivery\Models\FleetDue;
use App\Modules\Delivery\Models\Vehicle;
use App\Modules\Delivery\Notifications\FleetPaperDue;
use App\Modules\Delivery\Permissions;
use App\Modules\Identity\Contracts\People;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;

/**
 * Fleet paperwork (Sprint 28B-2, ADR-0072): licence discs, services and
 * roadworthy certificates on vehicles; driving licences and PrDPs on drivers.
 * Reminders go to dispatchers (and the driver, for their own papers) ahead of
 * each date: driving licences and PrDPs six and four weeks ahead (government
 * advice is to renew a licence card four weeks before it expires), discs and
 * roadworthies a month and a week ahead, services two weeks ahead, and on the day.
 */
final readonly class Fleet
{
    /** @var array<string, array{label: string, days: list<int>}> */
    public const DATES = [
        'disc_expires_on' => ['label' => 'Licence disc', 'days' => [30, 7, 0]],
        'service_due_on' => ['label' => 'Service', 'days' => [14, 0]],
        'roadworthy_expires_on' => ['label' => 'Roadworthy', 'days' => [30, 7, 0]],
        'licence_expires_on' => ['label' => 'Driving licence', 'days' => [42, 28, 7, 0]],
        'prdp_expires_on' => ['label' => 'PrDP', 'days' => [42, 28, 7, 0]],
    ];

    public function __construct(private DeliveryAccess $delivery, private People $people, private TenantContextManager $tenancy) {}

    /** @return array<string, mixed> */
    public function list(string $companyId): array
    {
        $this->delivery->assert(Permissions::DISPATCH, $companyId, 'Only dispatchers see the fleet.');
        $drivers = $this->delivery->drivers($companyId);
        $papers = DriverPapers::query()->where('company_id', $companyId)->get()->keyBy('user_id');
        $names = $this->delivery->names(array_values(array_filter(Vehicle::query()->where('company_id', $companyId)->pluck('driver_id')->all(), 'is_string')));
        $vehicles = Vehicle::query()->where('company_id', $companyId)->whereNull('archived_at')->orderBy('registration')->get();

        return [
            // Vans moved into Equipment (Sprint 41B) are looked after there.
            'moved_to_equipment' => Vehicle::query()->where('company_id', $companyId)->whereNotNull('moved_to_asset_id')->count(),
            'vehicles' => array_values($vehicles->map(fn (Vehicle $v): array => ['id' => $v->id, 'registration' => $v->registration, 'description' => $v->description,
                'driver_id' => $v->driver_id, 'driver' => $v->driver_id !== null ? ($names[$v->driver_id] ?? null) : null,
                'dates' => $this->dates(['disc_expires_on' => $v->disc_expires_on, 'service_due_on' => $v->service_due_on, 'roadworthy_expires_on' => $v->roadworthy_expires_on])])->all()),
            'drivers' => array_values(array_map(function (array $d) use ($papers): array {
                $p = $papers->get($d['id']);

                return $d + ['licence_code' => $p?->licence_code, 'dates' => $this->dates(['licence_expires_on' => $p?->licence_expires_on, 'prdp_expires_on' => $p?->prdp_expires_on])];
            }, $drivers)),
        ];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function saveVehicle(string $companyId, ?string $id, array $d): array
    {
        $this->delivery->assert(Permissions::DISPATCH, $companyId, 'Only dispatchers change vehicles.');
        $v = $id !== null ? Vehicle::query()->where('company_id', $companyId)->find($id) : new Vehicle(['company_id' => $companyId, 'reminded' => []]);
        if (! $v instanceof Vehicle) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This vehicle doesn’t exist.');
        }
        $reg = strtoupper(trim((string) preg_replace('/\s+/', ' ', is_string($d['registration'] ?? null) ? $d['registration'] : $v->registration)));
        if (mb_strlen($reg) < 3) {
            throw DeliveryAccess::invalid('registration', 'Enter the registration, such as ND 123-456.');
        }
        if (Vehicle::query()->where('company_id', $companyId)->where('registration', $reg)->when($v->exists, fn ($q) => $q->where('id', '!=', $v->id))->exists()) {
            throw DeliveryAccess::invalid('registration', 'You already have a vehicle with this registration.');
        }
        $driver = is_string($d['driver_id'] ?? null) && $d['driver_id'] !== '' ? $d['driver_id'] : null;
        if ($driver !== null && ! in_array($driver, array_column($this->delivery->drivers($companyId), 'id'), true)) {
            throw DeliveryAccess::invalid('driver_id', 'Choose someone in this company.');
        }
        $v->fill(['registration' => mb_substr($reg, 0, 20), 'description' => is_string($d['description'] ?? null) && trim($d['description']) !== '' ? mb_substr(trim($d['description']), 0, 120) : null,
            'driver_id' => $driver, 'disc_expires_on' => self::date($d['disc_expires_on'] ?? null), 'service_due_on' => self::date($d['service_due_on'] ?? null),
            'roadworthy_expires_on' => self::date($d['roadworthy_expires_on'] ?? null)])->save();
        $this->schedule($v->id, self::reminders(['disc_expires_on' => $v->disc_expires_on, 'service_due_on' => $v->service_due_on, 'roadworthy_expires_on' => $v->roadworthy_expires_on]), $v->reminded);

        return $this->list($companyId);
    }

    public function archiveVehicle(string $companyId, string $id): void
    {
        $this->delivery->assert(Permissions::DISPATCH, $companyId, 'Only dispatchers change vehicles.');
        $v = Vehicle::query()->where('company_id', $companyId)->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This vehicle doesn’t exist.');
        $v->forceFill(['archived_at' => now()])->save();
        FleetDue::query()->where('item_id', $v->id)->delete();
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function savePapers(string $companyId, string $userId, array $d): array
    {
        $this->delivery->assert(Permissions::DISPATCH, $companyId, 'Only dispatchers change drivers’ papers.');
        if (! in_array($userId, array_column($this->delivery->drivers($companyId), 'id'), true)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This person isn’t in this company.');
        }
        $p = DriverPapers::query()->where('company_id', $companyId)->where('user_id', $userId)->first() ?? new DriverPapers(['company_id' => $companyId, 'user_id' => $userId, 'reminded' => []]);
        $p->fill(['licence_expires_on' => self::date($d['licence_expires_on'] ?? null), 'prdp_expires_on' => self::date($d['prdp_expires_on'] ?? null),
            'licence_code' => is_string($d['licence_code'] ?? null) && trim($d['licence_code']) !== '' ? mb_substr(strtoupper(trim($d['licence_code'])), 0, 8) : null])->save();
        $this->schedule($p->id, self::reminders(['licence_expires_on' => $p->licence_expires_on, 'prdp_expires_on' => $p->prdp_expires_on]), $p->reminded);

        return $this->list($companyId);
    }

    /**
     * Sends the reminders due today for these vehicles and papers (inside the workspace).
     *
     * @param  list<string>  $itemIds
     */
    public function remindDue(array $itemIds): int
    {
        $today = self::today();
        $sent = 0;
        foreach (Vehicle::query()->whereIn('id', $itemIds)->whereNull('archived_at')->get() as $v) {
            $dates = ['disc_expires_on' => $v->disc_expires_on, 'service_due_on' => $v->service_due_on, 'roadworthy_expires_on' => $v->roadworthy_expires_on];
            $sent += $this->send($v->id, $v->company_id, $dates, $v->reminded, $v->registration.($v->description !== null ? " ({$v->description})" : ''), null,
                fn (array $r) => $v->forceFill(['reminded' => $r])->save(), $today);
        }
        foreach (DriverPapers::query()->whereIn('id', $itemIds)->get() as $p) {
            $name = $this->delivery->names([$p->user_id])[$p->user_id] ?? 'A driver';
            $sent += $this->send($p->id, $p->company_id, ['licence_expires_on' => $p->licence_expires_on, 'prdp_expires_on' => $p->prdp_expires_on], $p->reminded,
                $name, $p->user_id, fn (array $r) => $p->forceFill(['reminded' => $r])->save(), $today);
        }

        return $sent;
    }

    /**
     * @param  array<string, Carbon|null>  $dates
     * @param  list<string>  $reminded
     * @param  \Closure(list<string>): mixed  $save
     */
    private function send(string $itemId, string $companyId, array $dates, array $reminded, string $who, ?string $driverId, \Closure $save, Carbon $today): int
    {
        $sent = 0;
        foreach (self::reminders($dates) as $r) {
            if (in_array($r['key'], $reminded, true) || $r['on']->gt($today) || $r['about']->lt($today)) {
                continue;
            }
            $reminded[] = $r['key'];
            $to = array_values(array_unique([...$this->managers($companyId), ...($driverId !== null ? [$driverId] : [])]));
            $this->people->notify($to, new FleetPaperDue(self::DATES[$r['field']]['label'], $who, $r['about']->format('D j M Y'), (int) $today->diffInDays($r['about'])));
            $sent++;
        }
        $save(array_values($reminded));
        $this->schedule($itemId, self::reminders($dates), $reminded);

        return $sent;
    }

    /**
     * @param  array<string, Carbon|null>  $dates
     * @return list<array{key: string, field: string, on: Carbon, about: Carbon}>
     */
    public static function reminders(array $dates): array
    {
        $out = [];
        foreach ($dates as $field => $date) {
            if ($date === null) {
                continue;
            }
            foreach (self::DATES[$field]['days'] as $days) {
                $on = $date->copy()->subDays($days);
                $out[] = ['key' => "{$field}:{$date->toDateString()}:{$days}", 'field' => $field, 'on' => $on, 'about' => $date->copy()];
            }
        }
        usort($out, fn (array $a, array $b): int => $a['on'] <=> $b['on']);

        return $out;
    }

    /**
     * @param  list<array{key: string, field: string, on: Carbon, about: Carbon}>  $reminders
     * @param  list<string>  $reminded
     */
    private function schedule(string $itemId, array $reminders, array $reminded): void
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $today = self::today();
        foreach ($reminders as $r) {
            if (! in_array($r['key'], $reminded, true) && $r['about']->gte($today)) {
                FleetDue::query()->updateOrCreate(['item_id' => $itemId], ['group_id' => $context->groupId, 'remind_on' => ($r['on']->lt($today) ? $today : $r['on'])->toDateString()]);

                return;
            }
        }
        FleetDue::query()->where('item_id', $itemId)->delete();
    }

    /**
     * @param  array<string, Carbon|null>  $dates
     * @return list<array{field: string, label: string, on: string|null, days: int|null, state: string}>
     */
    private function dates(array $dates): array
    {
        $today = self::today();
        $out = [];
        foreach ($dates as $field => $date) {
            $days = $date !== null ? (int) $today->diffInDays($date, false) : null;
            $soon = max(self::DATES[$field]['days']);
            $out[] = ['field' => $field, 'label' => self::DATES[$field]['label'], 'on' => $date?->toDateString(), 'days' => $days,
                'state' => $days === null ? 'missing' : ($days < 0 ? 'overdue' : ($days <= $soon ? 'soon' : 'ok'))];
        }

        return $out;
    }

    /** @return list<string> */
    private function managers(string $companyId): array
    {
        return array_values(array_unique([...$this->people->withRole('company_owner', $companyId), ...$this->people->withRole('company_admin', $companyId), ...$this->people->withRole('supervisor', $companyId)]));
    }

    public static function today(): Carbon
    {
        return Carbon::parse(Carbon::now(Stops::TZ)->toDateString());
    }

    private static function date(mixed $v): ?string
    {
        if (! is_string($v) || trim($v) === '') {
            return null;
        }
        try {
            return Carbon::parse($v)->toDateString();
        } catch (\Throwable) {
            throw DeliveryAccess::invalid('date', 'Enter a date.');
        }
    }
}

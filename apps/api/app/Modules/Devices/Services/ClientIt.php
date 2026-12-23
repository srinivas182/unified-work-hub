<?php

declare(strict_types=1);

namespace App\Modules\Devices\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Devices\Models\Contract;
use App\Modules\Devices\Models\Device;
use App\Modules\Devices\Models\DeviceJob;
use App\Modules\Devices\Models\Due;
use App\Modules\Devices\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Time\Contracts\JobHours;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;

/**
 * IT services pack v2 (Sprint 28C, ADR-0073): each client's devices (linked
 * to the tickets about them), their support contract (hours this month from
 * timesheets, its own time targets) and maintenance visits on schedule.
 * Passwords are never kept here; use a password manager.
 */
final readonly class ClientIt
{
    public const TZ = 'Africa/Johannesburg';

    public const KINDS = ['laptop', 'desktop', 'printer', 'router', 'switch', 'server', 'phone', 'cctv', 'other'];

    public function __construct(
        private Access $access,
        private Jobs $jobs,
        private ClientDirectory $clients,
        private JobHours $hours,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
    ) {}

    /** @return array<string, mixed> */
    public function forClient(string $clientId): array
    {
        $companies = $this->companies();
        if ($companies === [] || ! isset($this->clients->names([$clientId])[$clientId])) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This client doesn’t exist or you can’t see their IT.');
        }
        $devices = Device::query()->whereIn('company_id', $companies)->where('client_id', $clientId)->whereNull('archived_at')->orderBy('kind')->orderBy('name')->get();
        $tickets = DeviceJob::query()->whereIn('device_id', $devices->pluck('id'))->selectRaw('device_id, count(*) as n')->groupBy('device_id')->pluck('n', 'device_id');
        $contracts = Contract::query()->whereIn('company_id', $companies)->where('client_id', $clientId)->orderByDesc('starts_on')->get();

        return ['can_devices' => array_values(array_filter($companies, fn (string $c): bool => $this->can(Permissions::DEVICES, $c))),
            'can_contracts' => array_values(array_filter($companies, fn (string $c): bool => $this->can(Permissions::CONTRACTS, $c))),
            'devices' => array_values($devices->map(fn (Device $d): array => $this->device($d) + ['tickets' => (int) ($tickets[$d->id] ?? 0)])->all()),
            'contracts' => array_values($contracts->map(fn (Contract $c): array => $this->contract($c))->all())];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function saveDevice(?string $id, array $d): array
    {
        $device = $id !== null ? $this->findDevice($id) : null;
        $companyId = $device !== null ? $device->company_id : (string) ($d['company_id'] ?? '');
        $clientId = $device !== null ? $device->client_id : (string) ($d['client_id'] ?? '');
        $this->assert(Permissions::DEVICES, $companyId, 'Only owners, admins and technicians keep clients’ devices.');
        if ($device === null && ! isset($this->clients->names([$clientId])[$clientId])) {
            throw self::invalid('client_id', 'Choose the client.');
        }
        $name = self::clean($d['name'] ?? ($device?->name), 120) ?? throw self::invalid('name', 'Give the device a name, such as “Reception PC”.');
        $kind = is_string($d['kind'] ?? null) && in_array($d['kind'], self::KINDS, true) ? $d['kind'] : ($device !== null ? $device->kind : 'other');
        $device ??= new Device(['company_id' => $companyId, 'client_id' => $clientId, 'reminded' => []]);
        $device->fill(['name' => $name, 'kind' => $kind, 'make_model' => self::clean($d['make_model'] ?? null, 120), 'serial' => self::clean($d['serial'] ?? null, 80),
            'site' => self::clean($d['site'] ?? null, 120), 'used_by' => self::clean($d['used_by'] ?? null, 120), 'purchased_on' => self::date($d['purchased_on'] ?? null),
            'warranty_ends_on' => self::date($d['warranty_ends_on'] ?? null), 'notes' => self::clean($d['notes'] ?? null, 1000)])->save();
        $this->scheduleDevice($device);
        $this->audit->record('devices.device.saved', 'client', $device->client_id, $device->company_id, ['after' => ['name' => $device->name]]);

        return $this->device($device);
    }

    public function archiveDevice(string $id): void
    {
        $d = $this->findDevice($id);
        $this->assert(Permissions::DEVICES, $d->company_id, 'Only owners, admins and technicians keep clients’ devices.');
        $d->forceFill(['archived_at' => now()])->save();
        Due::query()->where('item_id', $d->id)->delete();
    }

    /** @return array<string, mixed> the ticket's devices, the client's others to pick from, and their contract */
    public function forJob(string $jobId): array
    {
        $job = $this->job($jobId);
        $linked = DeviceJob::query()->where('job_id', $job->id)->pluck('device_id')->all();
        $devices = $job->clientId !== null
            ? Device::query()->where('company_id', $job->companyId)->where('client_id', $job->clientId)->whereNull('archived_at')->orderBy('name')->get()
            : collect();
        $contract = $job->clientId !== null ? $this->activeContract($job->companyId, $job->clientId) : null;

        return ['can_link' => $this->can(Permissions::DEVICES, $job->companyId), 'has_client' => $job->clientId !== null,
            'linked' => array_values($devices->filter(fn (Device $d): bool => in_array($d->id, $linked, true))->map(fn (Device $d): array => $this->device($d) + ['history' => $this->history($d->id, $job->id)])->all()),
            'others' => array_values($devices->reject(fn (Device $d): bool => in_array($d->id, $linked, true))->map(fn (Device $d): array => ['id' => $d->id, 'name' => $d->name, 'kind' => $d->kind])->all()),
            'contract' => $contract !== null ? $this->contract($contract) : null];
    }

    /** @return array<string, mixed> */
    public function link(string $jobId, string $deviceId, bool $on): array
    {
        $job = $this->job($jobId);
        $this->assert(Permissions::DEVICES, $job->companyId, 'Only owners, admins and technicians link devices.');
        $device = Device::query()->where('company_id', $job->companyId)->find($deviceId);
        if (! $device instanceof Device || $device->client_id !== $job->clientId) {
            throw self::invalid('device_id', 'Choose one of this client’s devices.');
        }
        if ($on) {
            DeviceJob::query()->firstOrCreate(['device_id' => $device->id, 'job_id' => $job->id], ['company_id' => $job->companyId]);
            $this->jobs->note($job->id, 'devices.device.linked', ['device' => $device->name]);
            $this->audit->record('devices.device.linked', 'job', $job->id, $job->companyId, ['after' => ['device' => $device->name]]);
        } else {
            DeviceJob::query()->where('device_id', $device->id)->where('job_id', $job->id)->delete();
        }

        return $this->forJob($job->id);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function saveContract(?string $id, array $d): array
    {
        $c = $id !== null ? Contract::query()->whereIn('company_id', $this->companies())->find($id) : null;
        if ($id !== null && ! $c instanceof Contract) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This contract doesn’t exist.');
        }
        $companyId = $c !== null ? $c->company_id : (string) ($d['company_id'] ?? '');
        $clientId = $c !== null ? $c->client_id : (string) ($d['client_id'] ?? '');
        $this->assert(Permissions::CONTRACTS, $companyId, 'Only owners, admins and finance set up contracts.');
        if ($c === null && ! isset($this->clients->names([$clientId])[$clientId])) {
            throw self::invalid('client_id', 'Choose the client.');
        }
        $plan = self::clean($d['plan'] ?? ($c?->plan), 60) ?? throw self::invalid('plan', 'Name the plan, such as Gold.');
        $starts = self::date($d['starts_on'] ?? ($c?->starts_on?->toDateString())) ?? throw self::invalid('starts_on', 'Choose when the contract starts.');
        $ends = self::date($d['ends_on'] ?? null);
        if ($ends !== null && $ends <= $starts) {
            throw self::invalid('ends_on', 'The contract must end after it starts.');
        }
        $every = isset($d['visit_every_months']) && is_numeric($d['visit_every_months']) && (int) $d['visit_every_months'] > 0 ? min(24, (int) $d['visit_every_months']) : null;
        $owner = is_string($d['visit_owner_id'] ?? null) && $d['visit_owner_id'] !== '' ? $d['visit_owner_id'] : null;
        $c ??= new Contract(['company_id' => $companyId, 'client_id' => $clientId]);
        $c->fill(['plan' => $plan, 'monthly_minutes' => max(0, min(100_000, (int) ($d['monthly_minutes'] ?? 0))),
            'respond_minutes' => self::minutes($d['respond_minutes'] ?? null), 'resolve_minutes' => self::minutes($d['resolve_minutes'] ?? null),
            'after_hours' => (bool) ($d['after_hours'] ?? false), 'monthly_fee_minor' => max(0, (int) ($d['monthly_fee_minor'] ?? 0)),
            'starts_on' => $starts, 'ends_on' => $ends, 'visit_every_months' => $every, 'visit_owner_id' => $owner,
            'next_visit_on' => $every !== null ? (self::date($d['next_visit_on'] ?? null) ?? $c->next_visit_on?->toDateString() ?? $starts) : null])->save();
        $this->scheduleContract($c);
        $this->audit->record('devices.contract.saved', 'client', $c->client_id, $c->company_id, ['after' => ['plan' => $plan]]);

        return $this->contract($c);
    }

    /**
     * The time targets a ticket gets from its client's active contract.
     *
     * @return array{respond: int|null, resolve: int|null}|null
     */
    public function contractMinutes(string $jobId): ?array
    {
        $job = $this->jobs->findForPlatform([$jobId])[$jobId] ?? null;
        if ($job === null || $job->clientId === null) {
            return null;
        }
        $c = $this->activeContract($job->companyId, $job->clientId);

        return $c !== null && ($c->respond_minutes !== null || $c->resolve_minutes !== null) ? ['respond' => $c->respond_minutes, 'resolve' => $c->resolve_minutes] : null;
    }

    public function activeContract(string $companyId, string $clientId): ?Contract
    {
        $today = self::today()->toDateString();

        return Contract::query()->where('company_id', $companyId)->where('client_id', $clientId)->where('starts_on', '<=', $today)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))->orderByDesc('starts_on')->first();
    }

    /** @return array<string, mixed> */
    public function contract(Contract $c): array
    {
        $today = self::today();
        $from = $today->copy()->startOfMonth()->toDateString();
        $jobIds = array_values(array_map(fn (JobRef $j): string => $j->id, array_filter($this->jobs->forClient($c->client_id, 100), fn (JobRef $j): bool => $j->companyId === $c->company_id)));
        $used = $this->hours->minutesBetween($jobIds, $from, $today->toDateString());
        $active = $c->starts_on->lte($today) && ($c->ends_on === null || $c->ends_on->gte($today));

        return ['id' => $c->id, 'company_id' => $c->company_id, 'client_id' => $c->client_id, 'plan' => $c->plan, 'monthly_minutes' => $c->monthly_minutes,
            'used_minutes' => $used, 'respond_minutes' => $c->respond_minutes, 'resolve_minutes' => $c->resolve_minutes, 'after_hours' => $c->after_hours,
            'monthly_fee_minor' => $c->monthly_fee_minor, 'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on?->toDateString(),
            'visit_every_months' => $c->visit_every_months, 'next_visit_on' => $c->next_visit_on?->toDateString(), 'visit_owner_id' => $c->visit_owner_id,
            'active' => $active, 'over' => $c->monthly_minutes > 0 && $used > $c->monthly_minutes];
    }

    // --- the daily run ---

    /**
     * Warranty reminders and maintenance visits due today (inside the workspace).
     *
     * @param  list<string>  $itemIds
     */
    public function runDue(array $itemIds, \Closure $warn): int
    {
        $today = self::today();
        $n = 0;
        foreach (Device::query()->whereIn('id', $itemIds)->whereNull('archived_at')->get() as $d) {
            foreach ([30, 0] as $days) {
                $on = $d->warranty_ends_on?->copy()->subDays($days);
                $key = 'warranty:'.$d->warranty_ends_on?->toDateString().":{$days}";
                if ($on !== null && $on->lte($today) && $d->warranty_ends_on !== null && $d->warranty_ends_on->gte($today) && ! in_array($key, $d->reminded, true)) {
                    $warn($d, (int) $today->diffInDays($d->warranty_ends_on), $this->clients->names([$d->client_id])[$d->client_id] ?? 'a client');
                    $d->forceFill(['reminded' => [...$d->reminded, $key]])->save();
                    $n++;
                }
            }
            $this->scheduleDevice($d);
        }
        foreach (Contract::query()->whereIn('id', $itemIds)->get() as $c) {
            while ($c->visit_every_months !== null && $c->next_visit_on !== null && $c->next_visit_on->lte($today) && ($c->ends_on === null || $c->next_visit_on->lte($c->ends_on))) {
                $client = $this->clients->names([$c->client_id])[$c->client_id] ?? 'Client';
                $devices = Device::query()->where('company_id', $c->company_id)->where('client_id', $c->client_id)->whereNull('archived_at')->orderBy('name')->pluck('name')->all();
                $job = $this->jobs->createFromSource($c->company_id, "Maintenance visit: {$client}", "Planned {$c->plan} maintenance visit on ".$c->next_visit_on->format('j M Y').'.'
                    .($devices !== [] ? "\n\nDevices to check:\n- ".implode("\n- ", $devices) : ''), 'devices', $c->id, 'Support contract', $c->visit_owner_id, $c->client_id);
                $this->audit->record('devices.visit.created', 'job', $job->id, $c->company_id, ['after' => ['contract' => $c->plan]]);
                $c->forceFill(['next_visit_on' => $c->next_visit_on->copy()->addMonthsNoOverflow($c->visit_every_months)->toDateString()])->save();
                $n++;
            }
            $this->scheduleContract($c);
        }

        return $n;
    }

    private function scheduleDevice(Device $d): void
    {
        $next = null;
        if ($d->archived_at === null && $d->warranty_ends_on !== null && $d->warranty_ends_on->gte(self::today())) {
            foreach ([30, 0] as $days) {
                $key = 'warranty:'.$d->warranty_ends_on->toDateString().":{$days}";
                if (! in_array($key, $d->reminded, true)) {
                    $on = $d->warranty_ends_on->copy()->subDays($days);
                    $next = $on->lt(self::today()) ? self::today() : $on;
                    break;
                }
            }
        }
        $this->due($d->id, $next);
    }

    private function scheduleContract(Contract $c): void
    {
        $next = $c->visit_every_months !== null && $c->next_visit_on !== null && ($c->ends_on === null || $c->next_visit_on->lte($c->ends_on)) ? $c->next_visit_on : null;
        $this->due($c->id, $next);
    }

    private function due(string $id, ?Carbon $on): void
    {
        if ($on === null) {
            Due::query()->where('item_id', $id)->delete();

            return;
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        Due::query()->updateOrCreate(['item_id' => $id], ['group_id' => $context->groupId, 'remind_on' => $on->toDateString()]);
    }

    // --- helpers ---

    /** @return list<array{id: string, reference: string|null, title: string|null}> other tickets on this device, newest first */
    private function history(string $deviceId, string $exceptJob): array
    {
        $ids = DeviceJob::query()->where('device_id', $deviceId)->where('job_id', '!=', $exceptJob)->latest()->limit(10)->pluck('job_id')->all();
        $refs = $this->jobs->findMany(array_values($ids));

        return array_values(array_map(fn (string $id): array => ['id' => $id, 'reference' => ($refs[$id] ?? null)?->reference, 'title' => ($refs[$id] ?? null)?->title], array_values($ids)));
    }

    /** @return array<string, mixed> */
    private function device(Device $d): array
    {
        $days = $d->warranty_ends_on !== null ? (int) self::today()->diffInDays($d->warranty_ends_on, false) : null;

        return ['id' => $d->id, 'company_id' => $d->company_id, 'client_id' => $d->client_id, 'name' => $d->name, 'kind' => $d->kind, 'make_model' => $d->make_model,
            'serial' => $d->serial, 'site' => $d->site, 'used_by' => $d->used_by, 'purchased_on' => $d->purchased_on?->toDateString(),
            'warranty_ends_on' => $d->warranty_ends_on?->toDateString(), 'warranty' => $days === null ? 'unknown' : ($days < 0 ? 'ended' : ($days <= 30 ? 'ending' : 'ok')), 'notes' => $d->notes];
    }

    private function findDevice(string $id): Device
    {
        $d = Device::query()->whereIn('company_id', $this->companies())->find($id);

        return $d instanceof Device ? $d : throw new ProblemException(404, 'not-found', 'Not found', 'This device doesn’t exist or you can’t see it.');
    }

    private function job(string $jobId): JobRef
    {
        return $this->jobs->find($jobId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This ticket doesn’t exist or you can’t see it.');
    }

    /** @return list<string> */
    private function companies(): array
    {
        $ids = array_values(array_unique([...$this->access->companiesWhere(Permissions::DEVICES), ...$this->access->companiesWhere(Permissions::CONTRACTS)]));

        return array_values(array_filter($ids, fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }

    private function can(string $permission, string $companyId): bool
    {
        return in_array($companyId, $this->access->companiesWhere($permission), true) && ! $this->access->isGuestIn($companyId);
    }

    private function assert(string $permission, string $companyId, string $message): void
    {
        if (! $this->can($permission, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $message);
        }
    }

    public static function today(): Carbon
    {
        return Carbon::parse(Carbon::now(self::TZ)->toDateString());
    }

    private static function clean(mixed $v, int $max): ?string
    {
        return is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : null;
    }

    private static function minutes(mixed $v): ?int
    {
        return is_numeric($v) && (int) $v > 0 ? min(60 * 24 * 30, (int) $v) : null;
    }

    private static function date(mixed $v): ?string
    {
        if (! is_string($v) || trim($v) === '') {
            return null;
        }
        try {
            return Carbon::parse($v)->toDateString();
        } catch (\Throwable) {
            throw self::invalid('date', 'Enter a date.');
        }
    }

    private static function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}

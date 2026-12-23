<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Delivery\Models\Stop;
use App\Modules\Delivery\Permissions;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Planning stops (Sprint 28B, ADR-0071): collections and deliveries on a job,
 * the dispatch board (stops dragged to drivers, in order) and a simple route
 * order for a driver's day.
 */
final readonly class Stops
{
    public const TZ = 'Africa/Johannesburg';

    public function __construct(private DeliveryAccess $delivery, private Jobs $jobs, private AuditTrail $audit) {}

    /** @return array<string, mixed> */
    public function forJob(string $jobId): array
    {
        $job = $this->delivery->job($jobId);
        $canDispatch = $this->delivery->can(Permissions::DISPATCH, $job->companyId);
        $stops = Stop::query()->where('job_id', $job->id)->orderBy('run_date')->orderByRaw("kind = 'deliver'")->orderBy('sequence')->get();
        $fields = $this->jobs->brief($job->id)->customFields ?? [];

        return ['can_dispatch' => $canDispatch, 'rules' => $this->delivery->proofRules($job->companyId), 'drivers' => $canDispatch ? $this->delivery->drivers($job->companyId) : [],
            'suggested' => ['collect' => is_string($fields['pickup'] ?? null) ? $fields['pickup'] : null, 'deliver' => is_string($fields['dropoff'] ?? null) ? $fields['dropoff'] : null],
            'stops' => $this->present($stops->all(), $canDispatch)];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function add(string $jobId, array $d): array
    {
        $job = $this->delivery->job($jobId);
        $this->delivery->assert(Permissions::DISPATCH, $job->companyId, 'Only dispatchers add stops.');
        $kind = (string) ($d['kind'] ?? 'deliver');
        $values = $this->values($job->companyId, $d) + ['kind' => $kind];
        $stop = DB::transaction(function () use ($job, $values, $kind): Stop {
            $next = (int) Stop::query()->where('company_id', $job->companyId)->where('run_date', $values['run_date'])
                ->when($values['driver_id'] === null, fn ($q) => $q->whereNull('driver_id'), fn ($q) => $q->where('driver_id', $values['driver_id']))
                ->orderByDesc('sequence')->lockForUpdate()->value('sequence') + 1;

            return Stop::query()->create($values + ['company_id' => $job->companyId, 'job_id' => $job->id, 'sequence' => $next, 'status' => 'pending',
                'code' => $kind === 'deliver' ? str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT) : null, 'photos' => [], 'created_by' => $this->delivery->me()]);
        });
        $this->jobs->note($job->id, 'delivery.stop.added', ['kind' => $kind, 'address' => $stop->address]);
        $this->audit->record('delivery.stop.added', 'job', $job->id, $job->companyId, ['after' => ['kind' => $kind]]);

        return $this->present([$stop], true)[0];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function update(string $id, array $d): array
    {
        $s = $this->delivery->stop($id);
        $this->delivery->assert(Permissions::DISPATCH, $s->company_id, 'Only dispatchers change stops.');
        if ($s->status === 'done') {
            throw new ProblemException(409, 'done', 'Already done', 'This stop is done; its proof can’t change.');
        }
        $s->fill($this->values($s->company_id, $d + ['address' => $s->address, 'run_date' => $s->run_date->toDateString(), 'driver_id' => $s->driver_id]))->save();

        return $this->present([$s], true)[0];
    }

    public function remove(string $id): void
    {
        $s = $this->delivery->stop($id);
        $this->delivery->assert(Permissions::DISPATCH, $s->company_id, 'Only dispatchers remove stops.');
        if ($s->status === 'done') {
            throw new ProblemException(409, 'done', 'Already done', 'A stop with proof stays on the job.');
        }
        $s->delete();
    }

    /**
     * The dispatch board for one company and day: a column per driver (in order) and the stops nobody has yet.
     *
     * @return array<string, mixed>
     */
    public function board(string $companyId, string $date): array
    {
        $this->delivery->assert(Permissions::DISPATCH, $companyId, 'Only dispatchers see the board.');
        $day = self::day($date);
        $stops = Stop::query()->where('company_id', $companyId)->where('run_date', $day)->orderBy('sequence')->get();
        $drivers = $this->delivery->drivers($companyId);
        $rows = $this->present($stops->all(), true);
        $by = [];
        foreach ($rows as $r) {
            $by[$r['driver_id'] ?? ''][] = $r;
        }

        return ['date' => $day, 'rules' => $this->delivery->proofRules($companyId),
            'unassigned' => $by[''] ?? [],
            'drivers' => array_values(array_map(function (array $d) use ($by): array {
                $list = $by[$d['id']] ?? [];

                return $d + ['stops' => $list, 'done' => count(array_filter($list, fn (array $s): bool => $s['status'] === 'done'))];
            }, $drivers))];
    }

    /**
     * Drag on the board: gives a stop to a driver (or back to nobody) at a place in their list.
     *
     * @return array<string, mixed>
     */
    public function move(string $id, ?string $driverId, int $index): array
    {
        $s = $this->delivery->stop($id);
        $this->delivery->assert(Permissions::DISPATCH, $s->company_id, 'Only dispatchers give stops to drivers.');
        if ($driverId !== null && ! in_array($driverId, array_column($this->delivery->drivers($s->company_id), 'id'), true)) {
            throw DeliveryAccess::invalid('driver_id', 'Choose someone in this company.');
        }
        DB::transaction(function () use ($s, $driverId, $index): void {
            $list = Stop::query()->where('company_id', $s->company_id)->where('run_date', $s->run_date)->where('id', '!=', $s->id)
                ->when($driverId === null, fn ($q) => $q->whereNull('driver_id'), fn ($q) => $q->where('driver_id', $driverId))
                ->orderBy('sequence')->lockForUpdate()->get()->all();
            array_splice($list, max(0, min($index, count($list))), 0, [$s]);
            foreach ($list as $i => $stop) {
                $stop->forceFill(['sequence' => $i + 1] + ($stop->id === $s->id ? ['driver_id' => $driverId] : []))->save();
            }
        });
        $this->audit->record('delivery.stop.assigned', 'job', $s->job_id, $s->company_id, ['after' => ['driver_id' => $driverId]]);

        return $this->board($s->company_id, $s->run_date->toDateString());
    }

    /**
     * A simple route order for a driver's day: time windows first, stops in the
     * same area together, and a load always collected before it is delivered.
     * (Distances need a maps connection; this order needs nothing.)
     *
     * @return array<string, mixed>
     */
    public function orderRun(string $companyId, string $driverId, string $date): array
    {
        $this->delivery->assert(Permissions::DISPATCH, $companyId, 'Only dispatchers order runs.');
        $day = self::day($date);
        DB::transaction(function () use ($companyId, $driverId, $day): void {
            $stops = Stop::query()->where('company_id', $companyId)->where('run_date', $day)->where('driver_id', $driverId)->orderBy('sequence')->lockForUpdate()->get()->all();
            foreach (self::routeOrder($stops) as $i => $stop) {
                $stop->forceFill(['sequence' => $i + 1])->save();
            }
        });
        $this->audit->record('delivery.run.ordered', 'user', $driverId, $companyId, ['after' => ['date' => $day]]);

        return $this->board($companyId, $day);
    }

    /**
     * @param  array<int, Stop>  $stops
     * @return list<Stop>
     */
    public static function routeOrder(array $stops): array
    {
        $areas = [];
        foreach ($stops as $s) {
            $areas[self::area($s->address)] ??= count($areas);
        }
        usort($stops, function (Stop $a, Stop $b) use ($areas): int {
            $wa = $a->window_from?->getTimestamp() ?? PHP_INT_MAX;
            $wb = $b->window_from?->getTimestamp() ?? PHP_INT_MAX;

            return [$wa, $areas[self::area($a->address)], $a->sequence] <=> [$wb, $areas[self::area($b->address)], $b->sequence];
        });
        // A delivery never comes before its load's collection.
        $out = [];
        $waiting = [];
        $collects = [];
        foreach ($stops as $s) {
            if ($s->kind === 'collect') {
                $collects[$s->job_id] = true;
            }
        }
        $collected = [];
        foreach ($stops as $s) {
            if ($s->kind === 'deliver' && isset($collects[$s->job_id]) && ! isset($collected[$s->job_id])) {
                $waiting[$s->job_id][] = $s;

                continue;
            }
            $out[] = $s;
            if ($s->kind === 'collect') {
                $collected[$s->job_id] = true;
                foreach ($waiting[$s->job_id] ?? [] as $w) {
                    $out[] = $w;
                }
                unset($waiting[$s->job_id]);
            }
        }
        foreach ($waiting as $list) {
            foreach ($list as $w) {
                $out[] = $w;
            }
        }

        return $out;
    }

    /** The suburb or town: the address's second-last part ("12 Main Rd, Pinetown, 3610" → "pinetown"). */
    private static function area(string $address): string
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', mb_strtolower($address))), fn (string $p): bool => $p !== '' && preg_match('/^\d{4}$/', $p) !== 1));

        return $parts === [] ? '' : $parts[count($parts) - 1];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function values(string $companyId, array $d): array
    {
        $address = is_string($d['address'] ?? null) ? trim($d['address']) : '';
        if (mb_strlen($address) < 5) {
            throw DeliveryAccess::invalid('address', 'Enter the address.');
        }
        $driver = is_string($d['driver_id'] ?? null) && $d['driver_id'] !== '' ? $d['driver_id'] : null;
        if ($driver !== null && ! in_array($driver, array_column($this->delivery->drivers($companyId), 'id'), true)) {
            throw DeliveryAccess::invalid('driver_id', 'Choose someone in this company.');
        }
        $phone = is_string($d['contact_phone'] ?? null) && trim($d['contact_phone']) !== '' ? self::phone($d['contact_phone']) : null;
        $from = self::time($d['window_from'] ?? null);
        $to = self::time($d['window_to'] ?? null);
        if ($from !== null && $to !== null && $to->lte($from)) {
            throw DeliveryAccess::invalid('window_to', 'The window must end after it starts.');
        }

        return ['address' => mb_substr($address, 0, 240), 'place' => self::clean($d['place'] ?? null, 120), 'contact_name' => self::clean($d['contact_name'] ?? null, 120),
            'contact_phone' => $phone, 'window_from' => $from, 'window_to' => $to, 'run_date' => self::day(is_string($d['run_date'] ?? null) ? $d['run_date'] : null), 'driver_id' => $driver];
    }

    /**
     * @param  array<int, Stop>  $stops
     * @return list<array<string, mixed>>
     */
    public function present(array $stops, bool $dispatcher): array
    {
        $jobs = $this->jobs->findMany(array_values(array_unique(array_map(fn (Stop $s): string => $s->job_id, $stops))));
        $names = $this->delivery->names(array_values(array_filter(array_map(fn (Stop $s): ?string => $s->driver_id, $stops))));

        return array_values(array_map(fn (Stop $s): array => ['id' => $s->id, 'job_id' => $s->job_id, 'reference' => ($jobs[$s->job_id] ?? null)?->reference,
            'title' => ($jobs[$s->job_id] ?? null)?->title, 'kind' => $s->kind, 'address' => $s->address, 'place' => $s->place, 'contact_name' => $s->contact_name,
            'contact_phone' => $s->contact_phone, 'window_from' => $s->window_from?->toIso8601String(), 'window_to' => $s->window_to?->toIso8601String(),
            'run_date' => $s->run_date->toDateString(), 'driver_id' => $s->driver_id, 'driver' => $s->driver_id !== null ? ($names[$s->driver_id] ?? null) : null,
            'sequence' => $s->sequence, 'status' => $s->status, 'code' => $dispatcher ? $s->code : null,
            'proof' => $s->status === 'done' || $s->status === 'failed' ? ['photos' => array_values(array_map(fn (string $p): string => $this->delivery->photoUrl($p), $s->photos)),
                'signature' => $s->signature !== null ? self::signatureSvg($s->signature) : null, 'signed_by' => $s->signed_by, 'code_ok' => $s->code_ok,
                'note' => $s->note, 'failed_reason' => $s->failed_reason, 'at' => $s->done_at?->toIso8601String(),
                'where' => $s->lat !== null && $s->lng !== null ? ['lat' => (float) $s->lat, 'lng' => (float) $s->lng] : null] : null], $stops));
    }

    /** The receiver's signature as a small SVG image (path data is digits and M/L only, checked when saved). */
    public static function signatureSvg(string $path): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 120"><path d="'.htmlspecialchars($path, ENT_QUOTES).'" fill="none" stroke="#0f172a" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public static function day(?string $date): string
    {
        try {
            return $date !== null && $date !== '' ? Carbon::parse($date)->toDateString() : Carbon::now(self::TZ)->toDateString();
        } catch (\Throwable) {
            throw DeliveryAccess::invalid('run_date', 'Choose a day.');
        }
    }

    private static function time(mixed $v): ?Carbon
    {
        if (! is_string($v) || trim($v) === '') {
            return null;
        }
        try {
            return Carbon::parse($v, self::TZ)->utc();
        } catch (\Throwable) {
            throw DeliveryAccess::invalid('window_from', 'Enter a time such as 09:00.');
        }
    }

    private static function clean(mixed $v, int $max): ?string
    {
        return is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : null;
    }

    public static function phone(string $v): string
    {
        $digits = preg_replace('/\D+/', '', $v) ?? '';
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = '27'.substr($digits, 1);
        }
        if (strlen($digits) < 10 || strlen($digits) > 15) {
            throw DeliveryAccess::invalid('contact_phone', 'Enter a cell number such as 082 123 4567.');
        }

        return '+'.$digits;
    }
}

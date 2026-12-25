<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\Due;
use App\Modules\Bookings\Models\Page;
use App\Modules\Bookings\Models\Service;
use App\Modules\Bookings\Notifications\BookingNews;
use App\Modules\Bookings\Permissions;
use App\Modules\Calendar\Contracts\VisitTime;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Identity\Contracts\People;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Mail\DocumentEmail;
use App\Support\Modules\ModuleSwitches;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Online bookings (Sprint 43A, ADR-0121): the public page, booking a time,
 * the client's own link to move or cancel it, reminders the day before, and
 * the team's list. Each booking becomes a job for the client and an entry on
 * the staff member's calendar.
 */
final readonly class Bookings
{
    public const TZ = 'Africa/Johannesburg';

    public function __construct(
        private Availability $availability,
        private Setup $setup,
        private BookingAccess $access,
        private Jobs $jobs,
        private ClientDirectory $clients,
        private People $people,
        private VisitTime $calendar,
        private Organisations $organisations,
        private CompanyMail $mail,
        private ModuleSwitches $switches,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
    ) {}

    /**
     * The public page: the company's brand, intro and what can be booked (first names only for staff).
     *
     * @return array<string, mixed>
     */
    public function publicPage(string $companyId): array
    {
        return $this->asWorkspace(function () use ($companyId): array {
            $page = $this->openPage($companyId);
            $brand = $this->organisations->mailBrand($companyId)->toView();
            $services = Service::query()->where('company_id', $companyId)->where('active', true)->orderBy('position')->orderBy('name')->get();

            return ['company' => ['id' => $companyId, 'name' => $brand['name'], 'color' => $brand['color'], 'logo' => $brand['logo_url']],
                'intro' => $page->intro, 'phone_required' => $page->phone_required, 'choose_staff' => $page->choose_staff, 'days_ahead' => $page->days_ahead,
                'services' => array_values($services->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name, 'description' => $s->description,
                    'minutes' => $s->minutes, 'price_minor' => $s->price_minor, 'place' => $s->place,
                    'staff' => $page->choose_staff ? array_map(fn (array $p): array => ['id' => $p['id'], 'name' => self::firstName($p['name'])], $this->availability->staff($s)) : []])->all())];
        });
    }

    /** @return array{days: list<string>, slots: list<array{time: string, at: string}>} */
    public function publicSlots(string $companyId, string $serviceId, ?string $date, ?string $staffId): array
    {
        return $this->asWorkspace(function () use ($companyId, $serviceId, $date, $staffId): array {
            $page = $this->openPage($companyId);
            $s = $this->service($companyId, $serviceId);
            $staffId = $page->choose_staff ? $staffId : null;
            $days = $this->availability->openDays($page, $s, $staffId);
            $day = $date ?? ($days[0] ?? Carbon::now(self::TZ)->toDateString());

            return ['days' => $days, 'date' => $day, 'slots' => array_map(fn (array $x): array => ['time' => $x['time'], 'at' => $x['at']], $this->availability->slots($page, $s, $day, $staffId))];
        });
    }

    /**
     * Books a time from the public page. Returns what the confirmation screen needs and the client's private link.
     *
     * @param  array{service_id: string, at: string, staff_id: string|null, name: string, email: string|null, phone: string|null, address: string|null, note: string|null}  $d
     * @return array<string, mixed>
     */
    public function bookOnline(string $companyId, array $d, string $siteBase): array
    {
        return $this->asWorkspace(function () use ($companyId, $d, $siteBase): array {
            $page = $this->openPage($companyId);
            if ($page->phone_required && ($d['phone'] === null || trim($d['phone']) === '')) {
                throw self::invalid('phone', 'Add a cell number so we can reach you.');
            }
            if ($d['email'] === null && $d['phone'] === null) {
                throw self::invalid('email', 'Add an email address or a cell number.');
            }

            return $this->book($page, $d, 'online', $siteBase);
        });
    }

    /**
     * The team books a client in (on the phone or at the counter), using the same open times.
     *
     * @param  array{service_id: string, at: string, staff_id: string|null, name: string, email: string|null, phone: string|null, address: string|null, note: string|null}  $d
     * @return array<string, mixed>
     */
    public function bookForClient(string $companyId, array $d, string $siteBase): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t book clients in for this company.');

        return $this->book($this->setup->page($companyId), $d, 'staff', $siteBase);
    }

    /** @return array<string, mixed> the booking, for the client's own page */
    public function byToken(string $token): array
    {
        return $this->asWorkspace(fn (): array => $this->presentForClient($this->bookingByToken($token)));
    }

    /** @return array<string, mixed> */
    public function cancelByToken(string $token): array
    {
        return $this->asWorkspace(function () use ($token): array {
            $b = $this->bookingByToken($token);
            if ($b->status === 'booked') {
                if ($b->starts_at->lt(Carbon::now())) {
                    throw self::invalid('booking', 'This booking has already started.');
                }
                $this->cancel($b, 'client');
            }

            return $this->presentForClient($b);
        });
    }

    /** @return array<string, mixed> */
    public function moveByToken(string $token, string $at): array
    {
        return $this->asWorkspace(function () use ($token, $at): array {
            $b = $this->bookingByToken($token);
            if ($b->status !== 'booked' || $b->starts_at->lt(Carbon::now())) {
                throw self::invalid('booking', 'This booking can’t be moved any more.');
            }
            $page = $this->openPage($b->company_id);
            $s = $this->service($b->company_id, $b->service_id);
            DB::transaction(function () use ($b, $at, $page, $s): void {
                DB::selectOne('select pg_advisory_xact_lock(hashtext(?))', ['bookings:'.$b->company_id]);
                $b->fill(['starts_at' => Carbon::parse($at)->utc(), 'staff_id' => $this->freeAt($page, $s, $at, null, $b)])->save();
            });
            $this->afterChange($b, 'moved');

            return $this->presentForClient($b);
        });
    }

    /**
     * The team's list: bookings from a day onwards.
     *
     * @return list<array<string, mixed>>
     */
    public function list(string $companyId, string $from, int $days): array
    {
        $this->access->assertSee($companyId);
        $start = Carbon::parse($from, self::TZ)->startOfDay()->utc();
        $rows = Booking::query()->where('company_id', $companyId)->where('starts_at', '>=', $start)->where('starts_at', '<', $start->copy()->addDays(max(1, min($days, 62))))
            ->orderBy('starts_at')->limit(500)->get();
        $names = $this->people->names(array_values(array_unique($rows->pluck('staff_id')->all())));

        return array_values($rows->map(fn (Booking $b): array => ['id' => $b->id, 'service' => $b->service_name, 'starts_at' => $b->starts_at->toIso8601String(),
            'ends_at' => $b->endsAt()->toIso8601String(), 'minutes' => $b->minutes, 'staff_id' => $b->staff_id, 'staff' => $names[$b->staff_id] ?? 'Someone',
            'name' => $b->name, 'email' => $b->email, 'phone' => $b->phone, 'address' => $b->address, 'note' => $b->note, 'status' => $b->status,
            'cancelled_by' => $b->cancelled_by, 'via' => $b->via, 'job_id' => $b->job_id])->all());
    }

    public function cancelByStaff(string $bookingId): void
    {
        $b = Booking::query()->find($bookingId);
        if (! $b instanceof Booking) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That booking isn’t there.');
        }
        $this->access->assert(Permissions::VIEW, $b->company_id, 'You can’t change bookings for this company.');
        if ($b->status === 'booked') {
            $this->cancel($b, 'staff');
        }
    }

    /** The reminder the day before, by email (the hourly run, no manual steps). */
    public function remind(string $bookingId): bool
    {
        $b = Booking::query()->find($bookingId);
        Due::query()->where('item_id', $bookingId)->delete();
        if (! $b instanceof Booking || $b->status !== 'booked' || $b->reminded_at !== null || $b->starts_at->lt(Carbon::now()) || $b->email === null) {
            return false;
        }
        $this->emailClient($b, 'reminder', null);
        $b->forceFill(['reminded_at' => Carbon::now()])->save();

        return true;
    }

    /**
     * @param  array{service_id: string, at: string, staff_id: string|null, name: string, email: string|null, phone: string|null, address: string|null, note: string|null}  $d
     * @return array<string, mixed>
     */
    private function book(Page $page, array $d, string $via, string $siteBase): array
    {
        $s = $this->service($page->company_id, $d['service_id']);
        if ($s->place === 'theirs' && ($d['address'] === null || trim($d['address']) === '')) {
            throw self::invalid('address', 'Add the address where we should come.');
        }
        $token = Str::random(48);
        $b = DB::transaction(function () use ($page, $s, $d, $via, $token): Booking {
            // One booking at a time per company, so two people can't take the last open time.
            DB::selectOne('select pg_advisory_xact_lock(hashtext(?))', ['bookings:'.$page->company_id]);
            $staff = $this->freeAt($page, $s, $d['at'], $page->choose_staff || $via === 'staff' ? $d['staff_id'] : null, null, $via === 'staff');
            $client = $this->clients->remember(trim($d['name']), $d['email'], $d['phone'], $page->company_id);

            return Booking::query()->create(['company_id' => $page->company_id, 'service_id' => $s->id, 'service_name' => $s->name, 'staff_id' => $staff,
                'starts_at' => Carbon::parse($d['at'])->utc(), 'minutes' => $s->minutes, 'client_id' => $client->id, 'name' => mb_substr(trim($d['name']), 0, 120),
                'email' => $d['email'] !== null ? mb_strtolower(trim($d['email'])) : null, 'phone' => $d['phone'] !== null ? trim($d['phone']) : null,
                'address' => $d['address'] !== null ? mb_substr(trim($d['address']), 0, 200) : null, 'note' => $d['note'] !== null ? mb_substr(trim($d['note']), 0, 500) : null,
                'status' => 'booked', 'token_hash' => hash('sha256', $token), 'via' => $via]);
        });
        $when = $b->starts_at->copy()->setTimezone(self::TZ)->format('D j M, H:i');
        $job = $this->jobs->createJob($b->company_id, null, "{$b->service_name}: {$b->name}", "Booked {$via} for {$when}.".($b->note !== null ? "\n\n{$b->note}" : '').($b->address !== null ? "\n\nAddress: {$b->address}" : ''),
            'normal', $b->client_id, $b->staff_id, 'bookings', $b->id, "Booking {$when}", true);
        $b->forceFill(['job_id' => $job->id])->save();
        $link = rtrim($siteBase, '/').'/booking/'.$token;
        $this->afterChange($b, 'new', $link);
        $this->audit->record('bookings.booking.made', 'job', $job->id, $b->company_id, ['after' => ['service' => $b->service_name, 'via' => $via, 'starts_at' => $b->starts_at->toIso8601String()]]);

        return [...$this->presentForClient($b), 'manage_url' => $link];
    }

    /** Who's free at that exact time (the slot must still be open), or a clear "that time just went". */
    private function freeAt(Page $page, Service $s, string $at, ?string $staffId, ?Booking $moving = null, bool $staffSide = false): string
    {
        $t = Carbon::parse($at);
        foreach ($this->availability->slots($page, $s, $t->copy()->setTimezone(self::TZ)->toDateString(), $staffId, $moving, $staffSide) as $slot) {
            if (Carbon::parse($slot['at'])->eq($t)) {
                return $slot['staff'][0];
            }
        }
        throw new ProblemException(409, 'slot-taken', 'That time just went', 'Someone else took that time a moment ago. Pick another.', ['errors' => ['at' => ['Taken.']]]);
    }

    private function cancel(Booking $b, string $by): void
    {
        $b->forceFill(['status' => 'cancelled', 'cancelled_by' => $by])->save();
        Due::query()->where('item_id', $b->id)->delete();
        if ($b->calendar_event_id !== null) {
            $this->calendar->cancel($b->calendar_event_id);
        }
        if ($b->job_id !== null) {
            $this->jobs->note($b->job_id, 'bookings.cancelled', ['by' => $by]);
        }
        $this->audit->record('bookings.booking.cancelled', 'job', $b->job_id ?? $b->id, $b->company_id, ['after' => ['by' => $by]]);
        $this->tellStaff($b, 'cancelled');
        if ($by === 'staff') {
            $this->emailClient($b, 'cancelled', null);
        }
    }

    /** Calendar, reminder, the staff member and the client's confirmation, after a booking is made or moved. */
    private function afterChange(Booking $b, string $kind, ?string $link = null): void
    {
        if ($b->job_id !== null) {
            $id = $this->calendar->book($b->calendar_event_id, $b->company_id, $b->staff_id, "{$b->service_name}: {$b->name}", $b->starts_at, $b->endsAt(), $b->address, $b->job_id,
                $b->address !== null ? 'site_visit' : 'meeting');
            $b->forceFill(['calendar_event_id' => $id])->save();
        }
        $remindAt = $b->starts_at->copy()->subDay();
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        if ($remindAt->gt(Carbon::now()->addHour()) && $b->email !== null) {
            Due::query()->updateOrCreate(['item_id' => $b->id], ['group_id' => $context->groupId, 'remind_at' => $remindAt]);
            $b->forceFill(['reminded_at' => null])->save();
        } else {
            Due::query()->where('item_id', $b->id)->delete();
        }
        $this->tellStaff($b, $kind);
        $this->emailClient($b, $kind === 'new' ? 'confirmed' : 'moved', $link);
    }

    private function tellStaff(Booking $b, string $kind): void
    {
        $this->people->notify([$b->staff_id], (new BookingNews($kind, $b->service_name, $b->name, $b->starts_at->copy()->setTimezone(self::TZ)->format('D j M, H:i')))
            ->withBrand($this->organisations->mailBrand($b->company_id)));
    }

    private function emailClient(Booking $b, string $kind, ?string $link): void
    {
        if ($b->email === null) {
            return;
        }
        $brand = $this->organisations->mailBrand($b->company_id)->toView();
        $when = $b->starts_at->copy()->setTimezone(self::TZ)->format('l j F, H:i');
        [$subject, $lines] = match ($kind) {
            'reminder' => ["Reminder: {$b->service_name} tomorrow at ".$b->starts_at->copy()->setTimezone(self::TZ)->format('H:i'), ["See you {$when}."]],
            'moved' => ["Moved: {$b->service_name} on {$when}", ["Your booking is now {$when}."]],
            'cancelled' => ["Cancelled: {$b->service_name} on {$when}", ['We had to cancel this booking. We’re sorry; please book another time.']],
            default => ["Booked: {$b->service_name} on {$when}", ["You’re booked for {$when}."]],
        };
        if ($b->address !== null) {
            $lines[] = "We’ll come to {$b->address}.";
        }
        $lines[] = 'Use the button to move or cancel it, up to the start time.';
        $this->mail->mailer($b->company_id)->to($b->email)->send(new DocumentEmail('booking', $subject, (string) $brand['name'], $b->service_name, $b->name, $lines, null,
            $link !== null && $kind !== 'cancelled' ? 'Move or cancel' : null, $kind !== 'cancelled' ? $link : null, (string) $brand['color'], null, $this->mail->from($b->company_id)));
    }

    /** @return array<string, mixed> */
    private function presentForClient(Booking $b): array
    {
        $brand = $this->organisations->mailBrand($b->company_id)->toView();
        $staff = $this->people->names([$b->staff_id])[$b->staff_id] ?? null;

        return ['service' => $b->service_name, 'starts_at' => $b->starts_at->toIso8601String(), 'minutes' => $b->minutes, 'status' => $b->status,
            'with' => $staff !== null ? self::firstName($staff) : null, 'name' => $b->name, 'address' => $b->address, 'service_id' => $b->service_id,
            'company' => ['id' => $b->company_id, 'name' => $brand['name'], 'color' => $brand['color']], 'can_change' => $b->status === 'booked' && $b->starts_at->gt(Carbon::now())];
    }

    private function bookingByToken(string $token): Booking
    {
        $b = strlen($token) === 48 ? Booking::query()->where('token_hash', hash('sha256', $token))->first() : null;

        return $b instanceof Booking ? $b : throw new ProblemException(404, 'link-not-found', 'Link not found', 'This booking link isn’t valid.');
    }

    private function openPage(string $companyId): Page
    {
        $p = Page::query()->where('company_id', $companyId)->where('enabled', true)->first();
        if (! $p instanceof Page || ! $this->switches->isOn('bookings', $companyId)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'Online booking isn’t open here.');
        }

        return $p;
    }

    private function service(string $companyId, string $id): Service
    {
        $s = Service::query()->where('company_id', $companyId)->where('active', true)->find($id);

        return $s instanceof Service ? $s : throw self::invalid('service_id', 'Pick something to book.');
    }

    /**
     * Public pages run across the workspace's companies (no one is signed in); the signed-in team already has its own.
     *
     * @template T
     *
     * @param  \Closure(): T  $fn
     * @return T
     */
    private function asWorkspace(\Closure $fn): mixed
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        if ($context->companyIds !== []) {
            return $fn();
        }
        $companies = $this->tenancy->run(new TenantContext($context->groupId), fn (): array => $this->organisations->companyIds());

        return $this->tenancy->run(new TenantContext($context->groupId, $companies), $fn);
    }

    private static function firstName(string $name): string
    {
        return explode(' ', trim($name))[0] ?? $name;
    }

    private static function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}

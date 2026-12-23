<?php

declare(strict_types=1);

namespace App\Modules\Property\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Property\Models\Inspection;
use App\Modules\Property\Models\Lease;
use App\Modules\Property\Models\Unit;
use App\Modules\Property\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ingoing and outgoing inspections (Sprint 28A, ADR-0070). Done on a phone in
 * one visit, room by room, with a condition, a note and photos per item. The
 * outgoing inspection starts from the signed ingoing one and shows it beside
 * each item, so changes stand out. The agent signs, then the tenant signs on
 * the agent's phone or from a link (no app, no account); once both have signed
 * the report is locked. The Rental Housing Act lets a landlord deduct from the
 * deposit only with a signed ingoing inspection and an outgoing one compared to it.
 *
 * A phone without signal saves the whole inspection and sends it once, with
 * its own id so a resend adds it only once.
 */
final readonly class Inspections
{
    public const CONDITIONS = ['good', 'fair', 'poor', 'broken'];

    private const BASIC = ['Walls', 'Floor', 'Ceiling', 'Doors and locks', 'Windows', 'Lights and plugs'];

    /** @var array<string, list<string>> */
    private const PRESET = [
        'Entrance' => self::BASIC,
        'Lounge' => self::BASIC,
        'Kitchen' => [...self::BASIC, 'Stove and oven', 'Sink and taps', 'Cupboards'],
        'Bedroom 1' => [...self::BASIC, 'Built-in cupboards'],
        'Bathroom' => [...self::BASIC, 'Toilet', 'Basin and taps', 'Bath or shower'],
        'Outside' => ['Garden', 'Gate and remote', 'Walls and fence', 'Keys handed over'],
    ];

    public function __construct(private PropertyAccess $property, private AuditTrail $audit) {}

    /**
     * What a new inspection starts with: the usual rooms, or (outgoing) the ingoing
     * inspection's rooms with its findings beside each item.
     *
     * @return array<string, mixed>
     */
    public function template(string $leaseId, string $kind): array
    {
        $lease = $this->lease($leaseId);
        $this->property->assert(Permissions::INSPECT, $lease->company_id, 'Only people who do inspections can start one.');
        $base = $kind === 'outgoing' ? $this->ingoingOf($lease) : null;
        $rooms = $base instanceof Inspection ? self::blank($base->rooms) : self::preset();

        return ['kind' => $kind, 'lease' => ['id' => $lease->id, 'tenant_name' => $lease->tenant_name, 'tenant_phone' => $lease->tenant_phone],
            'unit' => $this->unitName($lease), 'compared_with' => $base?->id, 'ingoing_signed' => $base?->status === 'signed',
            'rooms' => $this->presentRooms($rooms, $base?->rooms), 'conditions' => self::CONDITIONS];
    }

    /** @return array<string, mixed> */
    public function start(string $leaseId, string $kind): array
    {
        $lease = $this->lease($leaseId);
        $this->property->assert(Permissions::INSPECT, $lease->company_id, 'Only people who do inspections can start one.');
        $draft = Inspection::query()->where('lease_id', $lease->id)->where('kind', $kind)->where('status', 'draft')->first();

        return $this->present($draft instanceof Inspection ? $draft : $this->create($lease, $kind, null));
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        return $this->present($this->find($id));
    }

    /**
     * Saves the rooms. Photos are paths already on this inspection, or "new:<key>"
     * for a file sent with this request under photos[<key>].
     *
     * @param  array<int|string, mixed>  $rooms
     * @param  array<string, UploadedFile>  $files
     * @return array<string, mixed>
     */
    public function save(string $id, array $rooms, array $files): array
    {
        $i = $this->find($id);
        $this->property->assert(Permissions::INSPECT, $i->company_id, 'Only people who do inspections can change one.');
        if ($i->status !== 'draft') {
            throw new ProblemException(409, 'signed', 'Already signed', 'This inspection is signed and can’t be changed.');
        }
        $i->forceFill(['rooms' => $this->cleanRooms($i, $rooms, $files)])->save();

        return $this->present($i);
    }

    /**
     * An inspection done on a phone without signal, sent in one go (and only once).
     *
     * @param  array<int|string, mixed>  $rooms
     * @param  array<string, UploadedFile>  $files
     * @return array<string, mixed>
     */
    public function offline(string $leaseId, string $clientRef, string $kind, array $rooms, array $files, bool $sign, ?string $tenantName): array
    {
        $lease = $this->lease($leaseId);
        $this->property->assert(Permissions::INSPECT, $lease->company_id, 'Only people who do inspections can save one.');
        if (! Str::isUuid($clientRef)) {
            throw PropertyAccess::invalid('client_ref', 'The phone’s id is missing.');
        }
        $existing = Inspection::query()->where('client_ref', $clientRef)->first();
        if ($existing instanceof Inspection) {
            return $this->present($existing);
        }
        $i = $this->create($lease, $kind, $clientRef);
        $i->forceFill(['rooms' => $this->cleanRooms($i, $rooms, $files)])->save();
        if ($sign) {
            $this->sign($i->id);
            if ($tenantName !== null) {
                $this->tenantSignHere($i->id, $tenantName);
            }
        }

        return $this->present($i->refresh());
    }

    /**
     * The agent signs; the tenant then signs here or from the link this returns.
     *
     * @return array<string, mixed>
     */
    public function sign(string $id): array
    {
        $i = $this->find($id);
        $this->property->assert(Permissions::INSPECT, $i->company_id, 'Only people who do inspections can sign one.');
        if ($i->status !== 'draft') {
            throw new ProblemException(409, 'signed', 'Already signed', 'You’ve already signed this inspection.');
        }
        $missing = 0;
        foreach ($i->rooms as $room) {
            foreach ($room['items'] as $item) {
                $missing += $item['condition'] === null ? 1 : 0;
            }
        }
        if ($missing > 0) {
            throw PropertyAccess::invalid('rooms', $missing === 1 ? 'One item has no condition yet.' : "{$missing} items have no condition yet.");
        }
        $token = Str::random(48);
        $i->forceFill(['status' => 'agent_signed', 'agent_id' => $this->property->me(), 'agent_name' => $this->property->myName(), 'agent_signed_at' => Carbon::now(),
            'token_hash' => hash('sha256', $token)])->save();
        $this->audit->record('property.inspection.signed', 'property_inspection', $i->id, $i->company_id, ['after' => ['by' => 'agent', 'kind' => $i->kind]]);
        $lease = Lease::query()->find($i->lease_id);
        $url = $this->property->webUrl($i->company_id, '/insp/'.$token);
        $what = $i->kind === 'ingoing' ? 'ingoing' : 'outgoing';
        $message = $this->property->brandName($i->company_id).": please check and sign the {$what} inspection of {$this->unitName($lease)}: {$url}";

        return ['url' => $url, 'message' => $message, 'whatsapp' => PropertyAccess::whatsApp($lease?->tenant_phone, $message), 'inspection' => $this->present($i)];
    }

    /**
     * The tenant signs on the agent's phone, at the inspection.
     *
     * @return array<string, mixed>
     */
    public function tenantSignHere(string $id, string $name): array
    {
        $i = $this->find($id);
        $this->property->assert(Permissions::INSPECT, $i->company_id, 'Only people who do inspections can collect signatures.');

        return $this->tenantSigns($i, $name, null, 'phone', null);
    }

    // --- the tenant's page ---

    /** @return array<string, mixed> */
    public function page(string $token): array
    {
        return $this->withToken($token, fn (Inspection $i): array => ['company' => $this->property->brand($i->company_id)] + $this->report($i));
    }

    /** @return array<string, mixed> */
    public function signFromLink(string $token, string $name, ?string $comment, ?string $ip): array
    {
        return $this->withToken($token, fn (Inspection $i): array => $this->tenantSigns($i, $name, $comment, 'link', $ip));
    }

    // --- helpers ---

    private function create(Lease $lease, string $kind, ?string $clientRef): Inspection
    {
        if (! in_array($kind, ['ingoing', 'outgoing'], true)) {
            throw PropertyAccess::invalid('kind', 'Choose ingoing or outgoing.');
        }
        $base = $kind === 'outgoing' ? $this->ingoingOf($lease) : null;
        $i = DB::transaction(fn (): Inspection => Inspection::query()->create(['company_id' => $lease->company_id, 'lease_id' => $lease->id, 'unit_id' => $lease->unit_id,
            'kind' => $kind, 'compared_with' => $base?->id, 'rooms' => $base instanceof Inspection ? self::blank($base->rooms) : self::preset(),
            'status' => 'draft', 'client_ref' => $clientRef, 'created_by' => $this->property->me()]));
        $this->audit->record('property.inspection.started', 'property_inspection', $i->id, $i->company_id, ['after' => ['kind' => $kind]]);

        return $i;
    }

    /** @return array<string, mixed> */
    private function tenantSigns(Inspection $i, string $name, ?string $comment, string $how, ?string $ip): array
    {
        $name = trim($name);
        if (mb_strlen($name) < 2) {
            throw PropertyAccess::invalid('name', 'Type your full name.');
        }
        if ($i->status !== 'agent_signed') {
            throw new ProblemException(409, $i->status === 'signed' ? 'signed' : 'not-ready', $i->status === 'signed' ? 'Already signed' : 'Not ready',
                $i->status === 'signed' ? 'This inspection has already been signed. Thank you.' : 'The agent signs first.');
        }
        $i->forceFill(['status' => 'signed', 'tenant_name' => mb_substr($name, 0, 120), 'tenant_signed_how' => $how, 'tenant_comment' => PropertyAccess::clean($comment, 500),
            'tenant_signed_at' => Carbon::now()])->save();
        $this->audit->record('property.inspection.signed', 'property_inspection', $i->id, $i->company_id, ['after' => ['by' => 'tenant', 'how' => $how, 'ip' => $ip]]);

        return ['status' => $i->status, 'inspection' => $this->report($i)];
    }

    /** @return array<string, mixed> */
    private function present(Inspection $i): array
    {
        return ['id' => $i->id, 'lease_id' => $i->lease_id, 'unit_id' => $i->unit_id, 'can_inspect' => $this->property->can(Permissions::INSPECT, $i->company_id),
            'tenant_phone' => Lease::query()->find($i->lease_id)?->tenant_phone] + $this->report($i);
    }

    /**
     * What both people see and sign: the rooms, the ingoing findings beside them, and what changed.
     *
     * @return array<string, mixed>
     */
    private function report(Inspection $i): array
    {
        $base = $i->compared_with !== null ? Inspection::query()->find($i->compared_with) : null;
        $lease = Lease::query()->find($i->lease_id);
        $done = 0;
        $total = 0;
        foreach ($i->rooms as $room) {
            foreach ($room['items'] as $item) {
                $total++;
                $done += $item['condition'] !== null ? 1 : 0;
            }
        }

        return ['kind' => $i->kind, 'status' => $i->status, 'unit' => $this->unitName($lease), 'tenant_name' => $lease?->tenant_name,
            'compared_with' => $base?->id, 'ingoing_signed' => $base?->status === 'signed', 'rooms' => $this->presentRooms($i->rooms, $base?->rooms),
            'changes' => $base instanceof Inspection ? self::changes($i->rooms, $base->rooms) : [], 'done' => $done, 'total' => $total,
            'agent_name' => $i->agent_name, 'agent_signed_at' => $i->agent_signed_at?->toIso8601String(),
            'tenant_signed_name' => $i->tenant_name, 'tenant_signed_how' => $i->tenant_signed_how, 'tenant_comment' => $i->tenant_comment,
            'tenant_signed_at' => $i->tenant_signed_at?->toIso8601String(), 'conditions' => self::CONDITIONS];
    }

    /**
     * @param  list<array{name: string, items: list<array{name: string, condition: string|null, note: string|null, photos: list<string>}>}>  $rooms
     * @param  list<array{name: string, items: list<array{name: string, condition: string|null, note: string|null, photos: list<string>}>}>|null  $was
     * @return list<array<string, mixed>>
     */
    private function presentRooms(array $rooms, ?array $was): array
    {
        $before = self::index($was ?? []);

        return array_values(array_map(fn (array $room): array => ['name' => $room['name'], 'items' => array_values(array_map(function (array $item) use ($room, $before): array {
            $w = $before[$room['name']."\0".$item['name']] ?? null;

            return ['name' => $item['name'], 'condition' => $item['condition'], 'note' => $item['note'],
                'photos' => array_values(array_map(fn (string $p): array => ['path' => $p, 'url' => $this->property->photoUrl($p)], $item['photos'])),
                'was' => $w !== null ? ['condition' => $w['condition'], 'note' => $w['note'], 'photos' => $this->property->photoUrls($w['photos'])] : null];
        }, $room['items']))], $rooms));
    }

    /**
     * Items that are worse than at the ingoing inspection.
     *
     * @param  list<array{name: string, items: list<array{name: string, condition: string|null, note: string|null, photos: list<string>}>}>  $now
     * @param  list<array{name: string, items: list<array{name: string, condition: string|null, note: string|null, photos: list<string>}>}>  $was
     * @return list<array{room: string, item: string, was: string|null, now: string, note: string|null}>
     */
    public static function changes(array $now, array $was): array
    {
        $rank = array_flip(self::CONDITIONS);
        $before = self::index($was);
        $out = [];
        foreach ($now as $room) {
            foreach ($room['items'] as $item) {
                $w = $before[$room['name']."\0".$item['name']] ?? null;
                if ($item['condition'] !== null && ($w === null || $w['condition'] === null || $rank[$item['condition']] > $rank[$w['condition']])) {
                    if ($w === null && $item['condition'] === 'good') {
                        continue;
                    }
                    $out[] = ['room' => $room['name'], 'item' => $item['name'], 'was' => $w['condition'] ?? null, 'now' => $item['condition'], 'note' => $item['note']];
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<array{name: string, items: list<array{name: string, condition: string|null, note: string|null, photos: list<string>}>}>  $rooms
     * @return array<string, array{name: string, condition: string|null, note: string|null, photos: list<string>}>
     */
    private static function index(array $rooms): array
    {
        $out = [];
        foreach ($rooms as $room) {
            foreach ($room['items'] as $item) {
                $out[$room['name']."\0".$item['name']] = $item;
            }
        }

        return $out;
    }

    /**
     * @param  array<int|string, mixed>  $rooms
     * @param  array<string, UploadedFile>  $files
     * @return list<array{name: string, items: list<array{name: string, condition: string|null, note: string|null, photos: list<string>}>}>
     */
    private function cleanRooms(Inspection $i, array $rooms, array $files): array
    {
        $known = [];
        foreach ($i->rooms as $room) {
            foreach ($room['items'] as $item) {
                foreach ($item['photos'] as $p) {
                    $known[$p] = true;
                }
            }
        }
        $out = [];
        foreach (array_slice(array_values($rooms), 0, 30) as $room) {
            $name = is_array($room) ? PropertyAccess::clean($room['name'] ?? null, 60) : null;
            if ($name === null) {
                continue;
            }
            $items = [];
            foreach (array_slice(array_values(is_array($room['items'] ?? null) ? $room['items'] : []), 0, 40) as $item) {
                $itemName = is_array($item) ? PropertyAccess::clean($item['name'] ?? null, 60) : null;
                if ($itemName === null) {
                    continue;
                }
                $condition = is_string($item['condition'] ?? null) && in_array($item['condition'], self::CONDITIONS, true) ? $item['condition'] : null;
                $photos = [];
                foreach (array_slice(array_values(is_array($item['photos'] ?? null) ? $item['photos'] : []), 0, 8) as $p) {
                    if (is_string($p) && str_starts_with($p, 'new:') && isset($files[substr($p, 4)])) {
                        $photos[] = $this->property->storePhoto($files[substr($p, 4)], $i->company_id, 'inspections/'.$i->id);
                    } elseif (is_string($p) && isset($known[$p])) {
                        $photos[] = $p;
                    }
                }
                $items[] = ['name' => $itemName, 'condition' => $condition, 'note' => PropertyAccess::clean($item['note'] ?? null, 300), 'photos' => $photos];
            }
            $out[] = ['name' => $name, 'items' => $items];
        }
        if ($out === []) {
            throw PropertyAccess::invalid('rooms', 'Add at least one room.');
        }

        return $out;
    }

    /** @return list<array{name: string, items: list<array{name: string, condition: null, note: null, photos: list<string>}>}> */
    private static function preset(): array
    {
        $out = [];
        foreach (self::PRESET as $room => $items) {
            $out[] = ['name' => $room, 'items' => array_values(array_map(fn (string $n): array => ['name' => $n, 'condition' => null, 'note' => null, 'photos' => []], $items))];
        }

        return $out;
    }

    /**
     * The same rooms and items, not yet filled in.
     *
     * @param  list<array{name: string, items: list<array{name: string, condition: string|null, note: string|null, photos: list<string>}>}>  $rooms
     * @return list<array{name: string, items: list<array{name: string, condition: null, note: null, photos: list<string>}>}>
     */
    private static function blank(array $rooms): array
    {
        return array_values(array_map(fn (array $r): array => ['name' => $r['name'], 'items' => array_values(array_map(fn (array $it): array => ['name' => $it['name'], 'condition' => null, 'note' => null, 'photos' => []], $r['items']))], $rooms));
    }

    private function ingoingOf(Lease $lease): ?Inspection
    {
        return Inspection::query()->where('lease_id', $lease->id)->where('kind', 'ingoing')->orderByRaw("status = 'signed' desc")->orderByDesc('created_at')->first();
    }

    private function unitName(?Lease $lease): ?string
    {
        $u = $lease !== null ? Unit::query()->find($lease->unit_id) : null;

        return $u instanceof Unit ? Units::name($u) : null;
    }

    private function lease(string $id): Lease
    {
        $l = Lease::query()->whereIn('company_id', $this->property->companies())->find($id);

        return $l instanceof Lease ? $l : throw new ProblemException(404, 'not-found', 'Not found', 'This lease doesn’t exist or you can’t see it.');
    }

    private function find(string $id): Inspection
    {
        $i = Inspection::query()->whereIn('company_id', $this->property->companies())->find($id);

        return $i instanceof Inspection ? $i : throw new ProblemException(404, 'not-found', 'Not found', 'This inspection doesn’t exist or you can’t see it.');
    }

    /**
     * @template T
     *
     * @param  \Closure(Inspection): T  $work
     * @return T
     */
    private function withToken(string $token, \Closure $work): mixed
    {
        return $this->property->acrossCompanies(function () use ($token, $work): mixed {
            $i = strlen($token) === 48 ? Inspection::query()->where('token_hash', hash('sha256', $token))->first() : null;

            return $i instanceof Inspection ? $work($i) : throw new ProblemException(404, 'link-not-found', 'Link not found', 'This link isn’t valid any more. Ask the agent for a new one.');
        });
    }
}

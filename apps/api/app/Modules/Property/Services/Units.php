<?php

declare(strict_types=1);

namespace App\Modules\Property\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Property\Models\Inspection;
use App\Modules\Property\Models\Lease;
use App\Modules\Property\Models\Repair;
use App\Modules\Property\Models\Unit;
use App\Modules\Property\Permissions;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;

/** Units and their owners, grouped by building (Sprint 28A). */
final readonly class Units
{
    public function __construct(private PropertyAccess $property, private Leases $leases, private Jobs $jobs, private AuditTrail $audit) {}

    /** @return array<string, mixed> */
    public function list(?string $companyId, ?string $q): array
    {
        $companies = $this->property->companies();
        if ($companyId !== null) {
            $companies = in_array($companyId, $companies, true) ? [$companyId] : [];
        }
        $rows = Unit::query()->whereIn('company_id', $companies)->whereNull('archived_at')
            ->when($q !== null && trim($q) !== '', function ($w) use ($q): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower(trim((string) $q))).'%';
                $w->where(fn ($x) => $x->whereRaw('lower(label) like ?', [$like])->orWhereRaw('lower(coalesce(building, \'\')) like ?', [$like])
                    ->orWhereRaw('lower(coalesce(owner_name, \'\')) like ?', [$like])
                    ->orWhereIn('id', Lease::query()->where('status', 'active')->whereRaw('lower(tenant_name) like ?', [$like])->select('unit_id')));
            })
            ->orderByRaw('building nulls last')->orderBy('label')->limit(500)->get();
        $ids = $rows->pluck('id')->all();
        $leases = Lease::query()->whereIn('unit_id', $ids)->where('status', 'active')->get()->keyBy('unit_id');
        $open = Repair::query()->whereIn('unit_id', $ids)->whereNotIn('status', ['fixed', 'declined'])->selectRaw('unit_id, count(*) as n')->groupBy('unit_id')->pluck('n', 'unit_id');
        $soon = Leases::today()->addDays(90);

        return [
            'can_manage' => array_values(array_filter($companies, fn (string $c): bool => $this->property->can(Permissions::MANAGE, $c))),
            'units' => array_values($rows->map(function (Unit $u) use ($leases, $open, $soon): array {
                $l = $leases->get($u->id);

                return $this->present($u) + ['lease' => $l instanceof Lease ? $this->leases->summary($l) : null,
                    'open_repairs' => (int) ($open[$u->id] ?? 0), 'ending_soon' => $l instanceof Lease && $l->ends_on->lte($soon)];
            })->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(string $id): array
    {
        $u = $this->find($id);
        $leases = Lease::query()->where('unit_id', $u->id)->orderByDesc('starts_on')->get();
        $repairs = Repair::query()->where('unit_id', $u->id)->orderByDesc('created_at')->limit(50)->get();
        $jobs = $this->jobs->findMany(array_values($repairs->pluck('job_id')->all()));
        $inspections = Inspection::query()->where('unit_id', $u->id)->orderByDesc('created_at')->get();

        return $this->present($u) + [
            'can_manage' => $this->property->can(Permissions::MANAGE, $u->company_id),
            'can_inspect' => $this->property->can(Permissions::INSPECT, $u->company_id),
            'leases' => array_values($leases->map(fn (Lease $l): array => $this->leases->present($l))->all()),
            'repairs' => array_values($repairs->map(fn (Repair $r): array => ['id' => $r->id, 'job_id' => $r->job_id, 'status' => $r->status,
                'reference' => ($jobs[$r->job_id] ?? null)?->reference, 'title' => ($jobs[$r->job_id] ?? null)?->title,
                'quote_minor' => $r->quote_minor, 'contractor' => $r->contractor_name, 'fixed_at' => $r->fixed_at?->toIso8601String(), 'created_at' => $r->created_at?->toIso8601String()])->all()),
            'inspections' => array_values($inspections->map(fn (Inspection $i): array => ['id' => $i->id, 'lease_id' => $i->lease_id, 'kind' => $i->kind, 'status' => $i->status,
                'agent_signed_at' => $i->agent_signed_at?->toIso8601String(), 'tenant_signed_at' => $i->tenant_signed_at?->toIso8601String(), 'created_at' => $i->created_at?->toIso8601String()])->all()),
        ];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function save(?string $id, array $d): array
    {
        $u = $id !== null ? $this->find($id) : null;
        $companyId = $u !== null ? $u->company_id : (is_string($d['company_id'] ?? null) ? $d['company_id'] : '');
        $this->property->assert(Permissions::MANAGE, $companyId, 'Only owners, admins and property managers change units.');
        $label = PropertyAccess::clean($d['label'] ?? ($u?->label), 60);
        if ($label === null) {
            throw PropertyAccess::invalid('label', 'Give the unit a name, such as “Unit 4”.');
        }
        $email = PropertyAccess::clean($d['owner_email'] ?? null, 190);
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw PropertyAccess::invalid('owner_email', 'Enter the owner’s email address, or leave it empty.');
        }
        $limit = (int) ($d['approval_limit_minor'] ?? ($u !== null ? $u->approval_limit_minor : 200000));
        $values = ['building' => PropertyAccess::clean($d['building'] ?? null, 120), 'label' => $label, 'address' => PropertyAccess::clean($d['address'] ?? null, 240),
            'owner_name' => PropertyAccess::clean($d['owner_name'] ?? null, 120), 'owner_phone' => PropertyAccess::phone($d['owner_phone'] ?? null),
            'owner_email' => $email, 'approval_limit_minor' => max(0, min(100_000_000, $limit))];
        $u = $u ?? new Unit(['company_id' => $companyId]);
        $u->fill($values)->save();
        $this->audit->record('property.unit.saved', 'property_unit', $u->id, $u->company_id, ['after' => ['label' => $u->label]]);

        return $this->detail($u->id);
    }

    public function archive(string $id): void
    {
        $u = $this->find($id);
        $this->property->assert(Permissions::MANAGE, $u->company_id, 'Only owners, admins and property managers change units.');
        if (Lease::query()->where('unit_id', $u->id)->where('status', 'active')->exists()) {
            throw new ProblemException(409, 'has-lease', 'Lease still running', 'End the lease before you remove this unit.');
        }
        $u->forceFill(['archived_at' => now()])->save();
    }

    public function find(string $id): Unit
    {
        $u = Unit::query()->whereIn('company_id', $this->property->companies())->find($id);

        return $u instanceof Unit ? $u : throw new ProblemException(404, 'not-found', 'Not found', 'This unit doesn’t exist or you can’t see it.');
    }

    /** @return array<string, mixed> */
    public function present(Unit $u): array
    {
        return ['id' => $u->id, 'company_id' => $u->company_id, 'building' => $u->building, 'label' => $u->label, 'name' => self::name($u), 'address' => $u->address,
            'owner_name' => $u->owner_name, 'owner_phone' => $u->owner_phone, 'owner_email' => $u->owner_email, 'approval_limit_minor' => $u->approval_limit_minor];
    }

    public static function name(Unit $u): string
    {
        return $u->building !== null ? "{$u->label}, {$u->building}" : $u->label;
    }
}

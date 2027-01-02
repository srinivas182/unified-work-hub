<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Models\AiUsage;
use App\Modules\Organisation\Permissions;
use App\Modules\Staff\Contracts\StaffDirectory;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Who used AI credits, and for what (R2, ADR-0168), open to each person at
 * their level: the group owner sees every company, then its departments, then
 * each person, then what they used credits for; a company owner or admin sees
 * their company; a department lead sees their department; everyone sees their own.
 */
final readonly class AiUsageReport
{
    public const NO_DEPARTMENT = '(none)';

    public function __construct(private Organisations $organisations, private People $people, private StaffDirectory $staff) {}

    /**
     * @param  array{month?: string|null, company_id?: string|null, department?: string|null, user_id?: string|null}  $f
     * @return array<string, mixed>
     */
    public function show(array $f): array
    {
        $month = isset($f['month']) && preg_match('/^\d{4}-\d{2}$/', (string) $f['month']) === 1 ? (string) $f['month'] : Carbon::now(AiCredits::TZ)->format('Y-m');
        $start = Carbon::parse($month.'-01', AiCredits::TZ)->startOfMonth();
        $base = fn (): Builder => AiUsage::query()->where('created_at', '>=', $start->copy()->utc())->where('created_at', '<', $start->copy()->addMonth()->utc());
        $me = (string) Auth::id();
        $group = Gate::allows(Permissions::GROUP_MANAGE);
        $names = $this->organisations->companyNames();
        $adminOf = $group ? array_keys($names) : array_values(array_filter(array_keys($names), fn (string $c): bool => Gate::allows(Permissions::COMPANY_MANAGE, $c)));
        $leads = $this->staff->departmentsLedBy($me);
        $company = $f['company_id'] ?? null;
        $department = $f['department'] ?? null;
        $user = $f['user_id'] ?? null;

        // Where to start when nothing is chosen: the widest view this person has.
        if ($company === null && $department === null && $user === null) {
            if (! $group) {
                if ($adminOf !== []) {
                    $company = $adminOf[0];
                } elseif ($leads !== []) {
                    [$company, $department] = [$leads[0]['company_id'], $leads[0]['department']];
                } else {
                    $user = $me;
                }
            }
        }
        $mayCompany = fn (?string $c): bool => $group || ($c !== null && in_array($c, $adminOf, true));
        $mayDepartment = fn (?string $c, string $d): bool => $mayCompany($c) || in_array(['company_id' => $c, 'department' => $d], $leads, true);
        $out = ['month' => $month, 'scope' => $group ? 'group' : ($adminOf !== [] ? 'company' : ($leads !== [] ? 'department' : 'self')), 'purposes' => AiCredits::PURPOSES];

        if ($user !== null) {
            if ($user !== $me) {
                $row = $base()->where('user_id', $user)->latest('created_at')->first(['company_id', 'department']);
                $c = $company ?? $row?->company_id;
                if (! ($mayCompany($c) || ($row !== null && $row->department !== null && $mayDepartment($c, $row->department)))) {
                    throw new ProblemException(404, 'not-found', 'Not found', 'We could not find what you were looking for.');
                }
            }
            $q = $base()->where('user_id', $user)->when($company !== null, fn (Builder $w) => $w->where('company_id', $company));
            $rows = (clone $q)->toBase()->selectRaw('purpose as key, sum(credits) as credits, count(*) as uses')->groupBy('purpose')->orderByDesc('credits')->get();

            return $out + ['level' => 'purposes', 'path' => $this->path($company, $department, $user, $names),
                'total' => (int) $rows->sum('credits'),
                'rows' => $rows->map(fn ($r): array => ['key' => (string) $r->key, 'name' => AiCredits::PURPOSES[(string) $r->key] ?? 'Other', 'credits' => (int) $r->credits, 'uses' => (int) $r->uses])->values()->all(),
                'recent' => (clone $q)->latest('created_at')->limit(30)->get()->map(fn (AiUsage $u): array => ['purpose' => AiCredits::PURPOSES[$u->purpose] ?? 'Other',
                    'at' => $u->created_at->toIso8601String(), 'company' => $u->company_id !== null ? ($names[$u->company_id] ?? null) : null])->values()->all()];
        }
        if ($department !== null) {
            if (! $mayDepartment($company, $department)) {
                throw new ProblemException(404, 'not-found', 'We could not find what you were looking for.', 'We could not find what you were looking for.');
            }
            $rows = $base()->where('company_id', $company)->where(fn (Builder $w) => $department === self::NO_DEPARTMENT ? $w->whereNull('department') : $w->where('department', $department))
                ->whereNotNull('user_id')->toBase()->selectRaw('user_id as key, sum(credits) as credits, count(*) as uses')->groupBy('user_id')->orderByDesc('credits')->get();
            $people = $this->people->names(array_values($rows->pluck('key')->map(fn (mixed $k): string => (string) $k)->all()));

            return $out + ['level' => 'people', 'path' => $this->path($company, $department, null, $names), 'total' => (int) $rows->sum('credits'),
                'rows' => $rows->map(fn ($r): array => ['key' => (string) $r->key, 'name' => $people[(string) $r->key] ?? 'Someone who has left', 'credits' => (int) $r->credits, 'uses' => (int) $r->uses])->values()->all()];
        }
        if ($company !== null) {
            if (! $mayCompany($company)) {
                throw new ProblemException(404, 'not-found', 'Not found', 'We could not find what you were looking for.');
            }
            $rows = $base()->where('company_id', $company)->toBase()->selectRaw("coalesce(department, '".self::NO_DEPARTMENT."') as key, sum(credits) as credits, count(*) as uses, count(distinct user_id) as people")
                ->groupByRaw("coalesce(department, '".self::NO_DEPARTMENT."')")->orderByDesc('credits')->get();

            return $out + ['level' => 'departments', 'path' => $this->path($company, null, null, $names), 'total' => (int) $rows->sum('credits'),
                'rows' => $rows->map(fn ($r): array => ['key' => (string) $r->key, 'name' => (string) $r->key === self::NO_DEPARTMENT ? 'No department set' : (string) $r->key,
                    'credits' => (int) $r->credits, 'uses' => (int) $r->uses, 'people' => (int) $r->people])->values()->all()];
        }
        // The group: every company, the one using most first.
        $rows = $base()->toBase()->selectRaw('company_id as key, sum(credits) as credits, count(*) as uses, count(distinct user_id) as people')->groupBy('company_id')->orderByDesc('credits')->get();

        return $out + ['level' => 'companies', 'path' => [], 'total' => (int) $rows->sum('credits'),
            'rows' => $rows->map(fn ($r): array => ['key' => $r->key !== null ? (string) $r->key : null, 'name' => $r->key !== null ? ($names[(string) $r->key] ?? 'A company') : 'The whole group',
                'credits' => (int) $r->credits, 'uses' => (int) $r->uses, 'people' => (int) $r->people])->values()->all()];
    }

    /**
     * The steps back up, for the breadcrumb: Group › Company › Department › Person.
     *
     * @param  array<string, string>  $names
     * @return list<array{level: string, name: string, company_id: string|null, department: string|null, user_id: string|null}>
     */
    private function path(?string $company, ?string $department, ?string $user, array $names): array
    {
        $path = [];
        if ($company !== null) {
            $path[] = ['level' => 'company', 'name' => $names[$company] ?? 'Company', 'company_id' => $company, 'department' => null, 'user_id' => null];
        }
        if ($department !== null) {
            $path[] = ['level' => 'department', 'name' => $department === self::NO_DEPARTMENT ? 'No department set' : $department, 'company_id' => $company, 'department' => $department, 'user_id' => null];
        }
        if ($user !== null) {
            $path[] = ['level' => 'person', 'name' => $this->people->names([$user])[$user] ?? 'You', 'company_id' => $company, 'department' => $department, 'user_id' => $user];
        }

        return $path;
    }
}

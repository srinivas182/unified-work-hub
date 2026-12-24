<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Organisation\Contracts\Entitlements;
use App\Modules\Organisation\Models\Entitlement;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleRegistry;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;

/**
 * The workspace's package in this cell (Sprint 29A, ADR-0074). HQ sends it on
 * every subscription change; it applies at once, with no deploy. A module the
 * package doesn't include is locked: hidden and blocked, its data kept, and
 * the owner can try it free for the package's trial days.
 */
final class PackageEntitlements implements Entitlements
{
    /** @var array<string, Entitlement|false> group id => row (false: none), for this request */
    private array $rows = [];

    public function __construct(private readonly TenantContextManager $tenancy, private readonly ModuleRegistry $modules) {}

    public function current(): ?Entitlement
    {
        $group = $this->tenancy->current()?->groupId;
        if ($group === null) {
            return null;
        }
        if (! array_key_exists($group, $this->rows)) {
            $this->rows[$group] = Entitlement::query()->find($group) ?? false;
        }
        $row = $this->rows[$group];

        return $row === false ? null : $row;
    }

    public function allows(string $moduleKey): bool
    {
        $e = $this->current();
        if ($e === null || in_array($moduleKey, $e->modules, true)) {
            return true;
        }
        $until = $e->module_trials[$moduleKey] ?? null;

        return $until !== null && $until >= Carbon::now('Africa/Johannesburg')->toDateString();
    }

    public function assertWithin(string $limit, int $wanted): void
    {
        $e = $this->current();
        $max = $e?->limits[$limit] ?? null;
        if ($e === null || $max === null || $wanted <= $max) {
            return;
        }
        $what = match ($limit) {
            'companies' => $max === 1 ? '1 company' : "{$max} companies",
            default => $max === 1 ? '1 person' : "{$max} people",
        };
        throw new ProblemException(403, 'package-limit', 'Your package is full', "The {$e->package_name} package includes {$what}. Move to a bigger package to add more; nothing you have now changes.");
    }

    public function locked(): array
    {
        $e = $this->current();
        if ($e === null) {
            return [];
        }
        $out = [];
        foreach ($this->modules->all() as $m) {
            if (! $m->canSwitchOff() || $this->allows($m->key)) {
                continue;
            }
            $offer = null;
            foreach ($e->offers as $o) {
                if (in_array($m->key, $o['modules'], true)) {
                    $offer = $o['name'];
                    break;
                }
            }
            $out[$m->key] = ['package' => $offer, 'trial_days' => $e->trial_days, 'can_try' => $offer !== null && $e->trial_days > 0 && ! isset($e->module_trials[$m->key])];
        }

        return $out;
    }

    public function status(): ?string
    {
        return $this->current()?->status;
    }

    public function trial(): ?array
    {
        $e = $this->current();
        if ($e === null || $e->status !== 'trial' || $e->trial_ends_on === null) {
            return null;
        }
        $today = Carbon::parse(Carbon::now('Africa/Johannesburg')->toDateString());
        $ends = Carbon::parse($e->trial_ends_on->toDateString());
        if ($ends->lt($today)) {
            return null;
        }

        return ['package' => $e->package_name, 'ends_on' => $ends->toDateString(), 'days_left' => (int) $today->diffInDays($ends)];
    }

    /** The owner tries a module the package doesn't include; returns the last day. */
    public function startTrial(string $moduleKey): string
    {
        $e = $this->current();
        $locked = $this->locked()[$moduleKey] ?? null;
        if ($e === null || $locked === null) {
            throw new ProblemException(409, 'not-locked', 'Already yours', 'Your package already includes this.');
        }
        if (! $locked['can_try']) {
            throw new ProblemException(409, 'no-trial', 'Trial used', 'You’ve already tried this. Move to '.($locked['package'] ?? 'a bigger package').' to keep using it.');
        }
        $until = Carbon::now('Africa/Johannesburg')->addDays($e->trial_days)->toDateString();
        $e->forceFill(['module_trials' => [...$e->module_trials, $moduleKey => $until]])->save();

        return $until;
    }

    /**
     * Saves what HQ sent (signed call from the control plane).
     *
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): void
    {
        $e = $this->current() ?? new Entitlement(['module_trials' => []]);
        $e->fill(['package_key' => (string) $data['package_key'], 'package_name' => (string) $data['package_name'], 'modules' => $data['modules'], 'limits' => $data['limits'],
            'status' => (string) $data['status'], 'trial_ends_on' => $data['trial_ends_on'], 'trial_days' => (int) $data['trial_days'], 'offers' => $data['offers']])->save();
        $this->rows = [];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\ControlPlane\Contracts\Cells;
use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\PlatformSetting;
use App\Modules\Hq\Models\Subscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Self sign-up and the free trial (Sprint 29B, ADR-0075), set on HQ's
 * Sign-ups page: no server files, no commands. When it's on, every new
 * workspace starts on the trial package with no card, and moves to the
 * after-trial package when the trial ends (its data kept; modules outside
 * that package locked until the owner chooses).
 */
final readonly class SignUpSettings
{
    public const TZ = 'Africa/Johannesburg';

    public function __construct(private Cells $cells, private PlatformSettings $platform, private CustomerAccount $accounts, private Customers $customers, private HqAudit $audit) {}

    /** @return array{trial: bool, trial_package: string|null, after_trial_package: string|null, packages: list<array{key: string, name: string, trial_days: int}>, trials_running: int} */
    public function show(): array
    {
        $packages = array_values(Package::query()->where('status', Package::STATUS_PUBLISHED)->orderBy('price_per_seat_minor')->get()
            ->map(fn (Package $p): array => ['key' => $p->key, 'name' => $p->name, 'trial_days' => $p->trial_days])->all());

        return [
            'trial' => $this->value('trial') === 'on',
            'trial_package' => $this->value('trial_package'),
            'after_trial_package' => $this->value('after_trial_package'),
            'packages' => $packages,
            'trials_running' => Subscription::query()->where('status', 'trial')->count(),
        ];
    }

    /** @return array{reached: int, failed: list<string>} */
    public function save(HqStaff $staff, bool $trial, ?string $trialKey, ?string $afterKey): array
    {
        $trialPackage = $trialKey !== null ? $this->published($trialKey) : null;
        $afterPackage = $afterKey !== null ? $this->published($afterKey) : null;
        $problems = [];
        if ($trialKey !== null && $trialPackage === null) {
            $problems['trial_package'] = 'Choose a package that is on sale.';
        }
        if ($afterKey !== null && $afterPackage === null) {
            $problems['after_trial_package'] = 'Choose a package that is on sale.';
        }
        if ($trial && $trialPackage === null && ! isset($problems['trial_package'])) {
            $problems['trial_package'] = 'Choose the package new sign-ups try.';
        }
        if ($trial && $afterPackage === null && ! isset($problems['after_trial_package'])) {
            $problems['after_trial_package'] = 'Choose where trials go when they end, so nobody is left without a package.';
        }
        if ($trialPackage !== null && $trialPackage->trial_days < 1) {
            $problems['trial_package'] = 'This package has no trial days. Set them on the Packages page first.';
        }
        if ($trialPackage !== null && $afterPackage !== null && $trialPackage->key === $afterPackage->key) {
            $problems['after_trial_package'] = 'Choose a different package from the one they try.';
        }
        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }

        DB::transaction(function () use ($staff, $trial, $trialPackage, $afterPackage): void {
            $values = [
                'signup.trial' => $trial ? 'on' : 'off',
                'signup.trial_package' => $trialPackage?->key,
                'signup.after_trial_package' => $afterPackage?->key,
                'signup.trial_days' => $trialPackage !== null ? (string) $trialPackage->trial_days : null,
            ];
            foreach ($values as $key => $value) {
                if ($value === null) {
                    PlatformSetting::query()->whereKey($key)->delete();
                } else {
                    PlatformSetting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $staff->id]);
                }
            }
            $this->audit->record('hq.sign_ups.saved', 'platform_keys', 'signup', ['after' => $values], $staff);
        });

        return $this->cells->putToAll('platform/settings', ['settings' => $this->platform->feed()]);
    }

    /** A new workspace starts its free trial, when sign-up trials are on and it has no package yet. */
    public function startTrial(string $groupId): void
    {
        $package = $this->value('trial') === 'on' ? $this->published((string) $this->value('trial_package')) : null;
        if ($package === null || $package->trial_days < 1 || Subscription::query()->where('group_id', $groupId)->exists() || $this->customers->find($groupId) === null) {
            return;
        }
        $this->accounts->subscribe($groupId, $package->id, $package->min_seats, 'trial',
            Carbon::parse(Carbon::now(self::TZ)->toDateString())->addDays($package->trial_days));
    }

    /** Trials from sign-up that ended before today move to the after-trial package. Returns how many moved. */
    public function endTrials(): int
    {
        $trialKey = $this->value('trial_package');
        $after = $this->published((string) $this->value('after_trial_package'));
        if ($trialKey === null || $after === null) {
            return 0;
        }
        $today = Carbon::now(self::TZ)->toDateString();
        $ended = Subscription::query()->with('package')->where('status', 'trial')->whereNotNull('trial_ends_on')
            ->where('trial_ends_on', '<', $today)->get()
            ->filter(fn (Subscription $s): bool => $s->package?->key === $trialKey);
        foreach ($ended as $s) {
            $this->accounts->subscribe($s->group_id, $after->id, max($s->seats, $after->min_seats), 'active', null);
        }

        return $ended->count();
    }

    /** Where trials (and paid packages that end) land, if HQ has chosen one. */
    public function afterTrialPackage(): ?Package
    {
        $key = $this->value('after_trial_package');

        return $key !== null ? $this->published($key) : null;
    }

    private function value(string $field): ?string
    {
        return PlatformSetting::query()->find("signup.{$field}")?->value;
    }

    /** The newest version of a package on sale. */
    private function published(string $key): ?Package
    {
        return Package::query()->where('key', $key)->where('status', Package::STATUS_PUBLISHED)->orderByDesc('version')->first();
    }
}

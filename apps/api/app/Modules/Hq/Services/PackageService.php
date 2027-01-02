<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Package;
use App\Support\Features\FeatureFlags;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Packages (ADR-0021): drafted in HQ, then published. A published version is
 * never edited, so every customer's terms stay exactly as sold; changes go
 * into a new version. Core modules are always included.
 */
final readonly class PackageService
{
    public function __construct(private ModuleRegistry $modules, private HqAudit $audit) {}

    /**
     * @param  array{key: string, name: string, description: string|null, modules: list<string>, features: list<string>, price_per_seat_minor: int, currency: string, min_seats: int, limits?: array{companies: int|null, people: int|null, ai_credits_per_person?: int|null}, trial_days?: int}  $data
     */
    public function create(HqStaff $staff, array $data): Package
    {
        $this->validateContents($data['modules'], $data['features']);
        if (Package::query()->where('key', $data['key'])->exists()) {
            throw self::invalid('key', 'There’s already a package with this key. Make a new version of it instead.');
        }

        return DB::transaction(function () use ($staff, $data): Package {
            $package = Package::create([...$data, 'modules' => $this->withCore($data['modules']), 'version' => 1,
                'status' => Package::STATUS_DRAFT, 'guests_free' => true, 'created_by' => $staff->id]);
            $this->audit->record('hq.package.created', 'package', $package->id, ['after' => $package->only(['key', 'name', 'price_per_seat_minor', 'modules', 'features'])]);

            return $package;
        });
    }

    /**
     * @param  array{name: string, description: string|null, modules: list<string>, features: list<string>, price_per_seat_minor: int, currency: string, min_seats: int, limits?: array{companies: int|null, people: int|null, ai_credits_per_person?: int|null}, trial_days?: int}  $data
     */
    public function update(Package $package, array $data): Package
    {
        if ($package->status !== Package::STATUS_DRAFT) {
            throw new ProblemException(409, 'package-published', 'This version is published',
                'Published versions never change, so customers keep what they bought. Make a new version instead.');
        }
        $this->validateContents($data['modules'], $data['features']);

        return DB::transaction(function () use ($package, $data): Package {
            $before = $package->only(['name', 'price_per_seat_minor', 'modules', 'features', 'min_seats']);
            $package->fill([...$data, 'modules' => $this->withCore($data['modules'])])->save();
            $this->audit->record('hq.package.updated', 'package', $package->id, ['before' => $before, 'after' => $package->only(array_keys($before))]);

            return $package;
        });
    }

    /** Publishes a draft. The previous published version stays for existing customers but is no longer offered. */
    public function publish(Package $package): Package
    {
        if ($package->status !== Package::STATUS_DRAFT) {
            throw new ProblemException(409, 'not-draft', 'Only drafts can be published', 'This version has already been published.');
        }

        return DB::transaction(function () use ($package): Package {
            Package::query()->where('key', $package->key)->where('status', Package::STATUS_PUBLISHED)
                ->update(['status' => Package::STATUS_SUPERSEDED]);
            $package->forceFill(['status' => Package::STATUS_PUBLISHED, 'published_at' => now()])->save();
            $this->audit->record('hq.package.published', 'package', $package->id, ['after' => ['key' => $package->key, 'version' => $package->version]]);

            return $package;
        });
    }

    /** Starts a new draft version from any version. */
    public function newVersion(HqStaff $staff, Package $from): Package
    {
        if (Package::query()->where('key', $from->key)->where('status', Package::STATUS_DRAFT)->exists()) {
            throw new ProblemException(409, 'draft-exists', 'A draft already exists', 'Finish or delete the existing draft of this package first.');
        }

        return DB::transaction(function () use ($staff, $from): Package {
            $next = (int) Package::query()->where('key', $from->key)->max('version') + 1;
            $draft = $from->replicate(['status', 'published_at', 'version', 'created_by']);
            $draft->forceFill(['version' => $next, 'status' => Package::STATUS_DRAFT, 'created_by' => $staff->id])->save();
            $this->audit->record('hq.package.versioned', 'package', $draft->id, ['after' => ['key' => $draft->key, 'version' => $next]]);

            return $draft;
        });
    }

    /** Stops offering a package. Customers who have it keep it. */
    public function retire(Package $package): Package
    {
        $package->forceFill(['status' => Package::STATUS_RETIRED])->save();
        $this->audit->record('hq.package.retired', 'package', $package->id);

        return $package;
    }

    /**
     * @param  list<string>  $modules
     * @param  list<string>  $features
     */
    private function validateContents(array $modules, array $features): void
    {
        $unknownModules = array_values(array_filter($modules, fn (string $m): bool => ! $this->modules->has($m)));
        if ($unknownModules !== []) {
            throw self::invalid('modules', 'Unknown modules: '.implode(', ', $unknownModules).'.');
        }
        $unknownFeatures = array_values(array_diff($features, FeatureFlags::ALL));
        if ($unknownFeatures !== []) {
            throw self::invalid('features', 'Unknown features: '.implode(', ', $unknownFeatures).'.');
        }
    }

    /**
     * @param  list<string>  $modules
     * @return list<string>
     */
    private function withCore(array $modules): array
    {
        $core = array_keys(array_filter($this->modules->forRole('cell'), static fn ($m): bool => $m->core));
        $all = array_values(array_unique([...$core, ...$modules]));
        sort($all);

        return $all;
    }

    private static function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}

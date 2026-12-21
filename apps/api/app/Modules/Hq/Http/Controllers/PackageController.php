<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Http\Presenters\HqPresenter;
use App\Modules\Hq\Http\Requests\PackageInput;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\Subscription;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\PackageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

final readonly class PackageController
{
    public function __construct(private PackageService $packages, private HqPresenter $presenter) {}

    /**
     * Packages.
     *
     * Every version of every package, newest first, with how many customers
     * have each version.
     *
     * @response array{data: list<array<string, mixed>>}
     */
    public function index(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);
        $counts = Subscription::query()->selectRaw('package_id, count(*) as n')->groupBy('package_id')->pluck('n', 'package_id');

        return response()->json(['data' => Package::query()->orderBy('key')->orderByDesc('version')->get()
            ->map(fn (Package $p): array => $this->presenter->package($p, (int) ($counts[$p->id] ?? 0)))->values()->all()]);
    }

    /**
     * Draft a new package.
     *
     * Prices are whole cents per paid seat per month. Guests are always free.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function store(PackageInput $request): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::PACKAGES_MANAGE);
        $package = $this->packages->create(self::staff(), ['key' => $request->string('key')->value(), ...$request->contents()]);

        return response()->json(['data' => $this->presenter->package($package)], 201);
    }

    /** Change a draft. */
    public function update(PackageInput $request, string $package): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::PACKAGES_MANAGE);

        return response()->json(['data' => $this->presenter->package($this->packages->update(Package::query()->findOrFail($package), $request->contents()))]);
    }

    /** Publish a draft. It then never changes. */
    public function publish(string $package): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::PACKAGES_MANAGE);

        return response()->json(['data' => $this->presenter->package($this->packages->publish(Package::query()->findOrFail($package)))]);
    }

    /** Start a new draft version from this one. */
    public function newVersion(string $package): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::PACKAGES_MANAGE);

        return response()->json(['data' => $this->presenter->package($this->packages->newVersion(self::staff(), Package::query()->findOrFail($package)))], 201);
    }

    /** Stop offering this version. Customers who have it keep it. */
    public function retire(string $package): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::PACKAGES_MANAGE);

        return response()->json(['data' => $this->presenter->package($this->packages->retire(Package::query()->findOrFail($package)))]);
    }

    private static function staff(): HqStaff
    {
        /** @var HqStaff $staff */
        $staff = Auth::guard('hq')->user();

        return $staff;
    }
}

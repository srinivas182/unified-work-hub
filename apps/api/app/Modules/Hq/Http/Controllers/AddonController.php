<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\Addon;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\SubscriptionAddon;
use App\Modules\Hq\Services\AddonService;
use App\Modules\Hq\Services\HqAccess;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** HQ → Packages → Add-ons (Sprint 57H): what HQ sells on top of a package. */
final readonly class AddonController
{
    public function __construct(private AddonService $addons) {}

    /** @response array{data: list<array<string, mixed>>} */
    public function index(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);
        $counts = SubscriptionAddon::query()->selectRaw('addon_id, count(*) as n')->whereNull('ends_on')->groupBy('addon_id')->pluck('n', 'addon_id');

        return response()->json(['data' => Addon::query()->orderBy('status')->orderBy('name')->get()
            ->map(fn (Addon $a): array => self::present($a, (int) ($counts[$a->id] ?? 0)))->values()->all()]);
    }

    /** @response 201 array{data: array<string, mixed>} */
    public function store(Request $request): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PACKAGES_MANAGE);
        $data = $request->validate(['key' => ['required', 'string', 'regex:/^[a-z][a-z0-9-]{1,39}$/']] + self::rules());

        return response()->json(['data' => self::present($this->addons->create($staff, ['key' => (string) $data['key']] + self::contents($data)))], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function update(Request $request, string $addon): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PACKAGES_MANAGE);
        $data = $request->validate(self::rules());

        return response()->json(['data' => self::present($this->addons->update($staff, self::find($addon), self::contents($data)))]);
    }

    /** Put on sale, or stop selling (customers who have it keep it). @response array{data: array<string, mixed>} */
    public function status(Request $request, string $addon): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PACKAGES_MANAGE);
        $data = $request->validate(['status' => ['required', 'in:published,retired']]);

        return response()->json(['data' => self::present($this->addons->setStatus($staff, self::find($addon), (string) $data['status']))]);
    }

    /** @return array<string, list<string>> */
    private static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'description' => ['nullable', 'string', 'max:300'],
            'pricing' => ['required', 'in:per_person,flat'],
            'price_minor' => ['required', 'integer', 'min:0', 'max:100000000'],
            'module' => ['nullable', 'string', 'max:60', 'regex:/^[a-z][a-z0-9-]*$/'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, description: string|null, pricing: string, price_minor: int, module: string|null}
     */
    private static function contents(array $data): array
    {
        $description = isset($data['description']) && is_string($data['description']) ? trim(strip_tags($data['description'])) : '';
        $module = isset($data['module']) && is_string($data['module']) && $data['module'] !== '' ? $data['module'] : null;

        return ['name' => trim(strip_tags((string) $data['name'])), 'description' => $description !== '' ? $description : null,
            'pricing' => (string) $data['pricing'], 'price_minor' => (int) $data['price_minor'], 'module' => $module];
    }

    /** @return array<string, mixed> */
    private static function present(Addon $a, int $customers = 0): array
    {
        return ['id' => $a->id, 'key' => $a->key, 'name' => $a->name, 'description' => $a->description, 'pricing' => $a->pricing,
            'price_minor' => $a->price_minor, 'currency' => $a->currency, 'module' => $a->module, 'status' => $a->status, 'customers' => $customers];
    }

    private static function find(string $id): Addon
    {
        return Addon::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'No add-on with this id.');
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Sign in to HQ.');
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\Hq\Models\Addon;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\SubscriptionAddon;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * HQ's add-ons (Sprint 57H, ADR-0165): draft, put on sale, change the price, stop selling.
 * A new price applies from each customer's next charge; customers who have a retired add-on keep it.
 */
final readonly class AddonService
{
    public function __construct(private HqAudit $audit, private ModuleRegistry $modules) {}

    /** @param array{key: string, name: string, description: string|null, pricing: string, price_minor: int, module: string|null} $in */
    public function create(HqStaff $staff, array $in): Addon
    {
        $this->checkModule($in['module']);
        if (Addon::query()->where('key', $in['key'])->exists()) {
            throw new ProblemException(409, 'key-taken', 'Already used', 'Another add-on already uses this key.');
        }

        return DB::transaction(function () use ($staff, $in): Addon {
            $addon = Addon::create([...$in, 'currency' => 'ZAR', 'status' => Addon::STATUS_DRAFT, 'created_by' => $staff->id]);
            $this->audit->record('hq.addon.created', 'addon', $addon->id, ['after' => $addon->only(['key', 'name', 'pricing', 'price_minor', 'module'])], $staff);

            return $addon;
        });
    }

    /** @param array{name: string, description: string|null, pricing: string, price_minor: int, module: string|null} $in */
    public function update(HqStaff $staff, Addon $addon, array $in): Addon
    {
        if ($addon->status === Addon::STATUS_RETIRED) {
            throw new ProblemException(409, 'retired', 'Not on sale', 'This add-on isn’t sold any more.');
        }
        $this->checkModule($in['module']);
        $before = $addon->only(['name', 'pricing', 'price_minor', 'module']);
        if ($addon->status === Addon::STATUS_PUBLISHED && ($in['pricing'] !== $addon->pricing || $in['module'] !== $addon->module)
            && SubscriptionAddon::query()->where('addon_id', $addon->id)->exists()) {
            throw new ProblemException(409, 'in-use', 'Customers have it', 'Customers have this add-on, so only its name, words and price can change. Make a new add-on instead.');
        }
        $addon->fill($in)->save();
        $this->audit->record('hq.addon.updated', 'addon', $addon->id, ['before' => $before, 'after' => $addon->only(array_keys($before))], $staff);

        return $addon;
    }

    private function checkModule(?string $module): void
    {
        if ($module !== null && ! $this->modules->has($module)) {
            throw ValidationException::withMessages(['module' => 'That isn’t a part of the hub.']);
        }
    }

    public function setStatus(HqStaff $staff, Addon $addon, string $status): Addon
    {
        $addon->forceFill(['status' => $status])->save();
        $this->audit->record('hq.addon.'.$status, 'addon', $addon->id, [], $staff);

        return $addon;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Models\Item;
use App\Modules\Billing\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;

/** Saved products and services with prices, per company (Sprint 22A). Most used first. */
final readonly class Items
{
    public function __construct(private BillingAccess $access, private AuditTrail $audit) {}

    /** @return list<array<string, mixed>> */
    public function search(string $companyId, ?string $q, int $limit = 20): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t see this company’s items.');
        $q = $q !== null ? trim($q) : '';

        return array_values(Item::query()->where('company_id', $companyId)->where('archived', false)
            ->when($q !== '', fn ($query) => $query->where('name', 'ilike', '%'.addcslashes($q, '%_\\').'%'))
            ->orderByDesc('used_count')->orderBy('name')->limit($limit)->get()
            ->map(fn (Item $i): array => self::present($i))->all());
    }

    /** @return list<Item> all a company's items, for the AI line writer */
    public function all(string $companyId): array
    {
        return array_values(Item::query()->where('company_id', $companyId)->where('archived', false)->orderByDesc('used_count')->limit(300)->get()->all());
    }

    /**
     * @param  array{name: string, unit: string|null, unit_price_minor: int, vat_code: string}  $data
     * @return array<string, mixed>
     */
    public function create(string $companyId, array $data): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t add items for this company.');
        $existing = Item::query()->where('company_id', $companyId)->where('archived', false)->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['name']))])->first();
        if ($existing instanceof Item) {
            throw new ProblemException(409, 'conflict', 'Already saved', 'There’s already an item with this name. Change its price instead.');
        }
        $item = Item::query()->create(['company_id' => $companyId, 'name' => trim($data['name']), 'unit' => $data['unit'], 'unit_price_minor' => $data['unit_price_minor'],
            'vat_code' => $data['vat_code'], 'created_by' => $this->access->userId()]);
        $this->audit->record('billing.item.saved', 'billing_item', $item->id, $companyId, ['after' => ['name' => $item->name, 'unit_price_minor' => $item->unit_price_minor]]);

        return self::present($item);
    }

    /**
     * @param  array{name?: string, unit?: string|null, unit_price_minor?: int, vat_code?: string, archived?: bool}  $data
     * @return array<string, mixed>
     */
    public function update(string $id, array $data): array
    {
        $item = Item::query()->whereIn('company_id', $this->access->companies(Permissions::VIEW))->findOrFail($id);
        $this->access->assert(Permissions::MANAGE, $item->company_id, 'You can’t change this company’s items.');
        $before = $item->only(array_keys($data));
        $item->fill($data)->save();
        $this->audit->record('billing.item.saved', 'billing_item', $item->id, $item->company_id, ['before' => $before, 'after' => $item->only(array_keys($data))]);

        return self::present($item);
    }

    /** @param list<string> $ids */
    public function markUsed(array $ids): void
    {
        if ($ids !== []) {
            Item::query()->whereIn('id', $ids)->increment('used_count', 1, ['last_used_at' => Carbon::now()]);
        }
    }

    /** @return array<string, mixed> */
    public static function present(Item $i): array
    {
        return ['id' => $i->id, 'company_id' => $i->company_id, 'name' => $i->name, 'unit' => $i->unit, 'unit_price_minor' => $i->unit_price_minor,
            'vat_code' => $i->vat_code, 'archived' => $i->archived, 'used_count' => $i->used_count];
    }
}

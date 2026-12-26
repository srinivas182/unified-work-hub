<?php

declare(strict_types=1);

namespace App\Modules\Stock\Insights;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\Movement;
use App\Modules\Stock\Services\StockAccess;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Stock: items, items to reorder, what the stock is worth, and moves (Sprint 53B, ADR-0146). */
final readonly class StockInsight implements ModuleInsight
{
    public function __construct(private StockAccess $stock, private Access $access) {}

    public function module(): string
    {
        return 'stock';
    }

    public function switchKey(): string
    {
        return 'stock';
    }

    public function insights(?string $companyId): array
    {
        $member = array_values(array_unique([...$this->access->companiesWhere('stock.item.view'), ...$this->access->companiesWhere('stock.part.use'), ...$this->access->companiesWhere('stock.movement.record'), ...$this->access->companiesWhere('stock.item.manage')]));
        $companies = Insight::companies(array_values(array_filter($member, fn (string $c): bool => $this->stock->canSee($c))), $companyId, 'You can’t see stock here.');
        $items = fn (): Builder => Item::query()->whereIn('company_id', $companies)->where('archived', false);
        $totals = Item::query()->whereIn('stock_items.company_id', $companies)->where('stock_items.archived', false)
            ->leftJoin('stock_levels', 'stock_levels.item_id', '=', 'stock_items.id')
            ->toBase()->selectRaw('stock_items.id, stock_items.category, stock_items.cost_minor, stock_items.reorder_level_milli, coalesce(sum(stock_levels.on_hand_milli), 0) as on_hand')
            ->groupBy('stock_items.id', 'stock_items.category', 'stock_items.cost_minor', 'stock_items.reorder_level_milli')->get();
        $value = 0;
        $low = 0;
        $byCat = [];
        foreach ($totals as $t) {
            $v = (int) round((int) $t->on_hand / 1000 * (int) $t->cost_minor);
            $value += $v;
            $cat = is_string($t->category) && $t->category !== '' ? $t->category : 'No category';
            $byCat[$cat] = ($byCat[$cat] ?? 0) + $v;
            if ($t->reorder_level_milli !== null && (int) $t->on_hand <= (int) $t->reorder_level_milli) {
                $low++;
            }
        }
        arsort($byCat);
        $moves = fn (): Builder => Movement::query()->whereIn('company_id', $companies);

        return [
            'kpis' => [
                Insight::kpi('items', 'Items', $items()->count(), link: '/stock'),
                Insight::kpi('low', 'At or below reorder level', $low, tone: Insight::zeroIsGood($low)),
                Insight::kpi('value', 'Stock value at cost', $value, 'rands'),
                Insight::kpi('moves_week', 'Moves this week', $moves()->where('created_at', '>=', Insight::startOfWeek())->count()),
            ],
            'series' => ['kpi' => 'moves_week', 'title' => 'Stock moves each week', 'unit' => 'moves', 'points' => Insight::weekly($moves(), 'created_at')],
            'breakdown' => $value > 0 ? ['title' => 'Value by category', 'format' => 'rands', 'items' => array_map(fn (string $k, int $v): array => ['label' => $k, 'value' => (int) round($v / 100)], array_slice(array_keys($byCat), 0, 6), array_slice(array_values($byCat), 0, 6))] : null,
        ];
    }
}

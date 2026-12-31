<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Billing;

use App\Modules\Hq\Models\Addon;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\SubscriptionAddon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** A customer's add-ons in money (Sprint 57H): what they cost a month and their invoice lines. */
final class Addons
{
    /**
     * Add-ons that count on a day: not removed, or removed but not ended yet.
     *
     * @return Collection<int, SubscriptionAddon>
     */
    public function active(string $groupId, ?Carbon $on = null): Collection
    {
        $day = ($on ?? now('Africa/Johannesburg'))->toDateString();

        return SubscriptionAddon::query()->with('addon')->where('group_id', $groupId)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>', $day))
            ->orderBy('created_at')->get()->filter(fn (SubscriptionAddon $s): bool => $s->addon !== null)->values();
    }

    public function monthly(string $groupId, int $seats, ?Carbon $on = null): int
    {
        return (int) $this->active($groupId, $on)->sum(fn (SubscriptionAddon $s): int => $s->addon?->monthly($seats, $s->quantity) ?? 0);
    }

    /** @return list<array{description: string, quantity: int, unit_minor: int, amount_minor: int}> */
    public function lines(string $groupId, int $seats, Carbon $start, Carbon $end): array
    {
        return array_values($this->active($groupId, $start)->map(fn (SubscriptionAddon $s): array => self::line($s->addon ?? throw new \LogicException('add-on'), $seats, $s->quantity, $start, $end))->all());
    }

    /** @return array{description: string, quantity: int, unit_minor: int, amount_minor: int} */
    public static function line(Addon $addon, int $seats, int $quantity, Carbon $start, Carbon $end): array
    {
        $qty = $addon->pricing === Addon::PER_PERSON ? max(1, $seats) : max(1, $quantity);
        $what = $addon->pricing === Addon::PER_PERSON ? sprintf('%s for %d people', $addon->name, $qty) : ($qty > 1 ? sprintf('%s × %d', $addon->name, $qty) : $addon->name);

        return ['description' => sprintf('Add-on: %s, %s to %s', $what, $start->format('j M'), $end->format('j M Y')),
            'quantity' => $qty, 'unit_minor' => $addon->price_minor, 'amount_minor' => $addon->monthly($seats, $quantity)];
    }

    /**
     * Published add-ons for the Plan page, with what this customer has.
     *
     * @return list<array<string, mixed>>
     */
    public function offers(string $groupId, ?Package $package, int $seats): array
    {
        $mine = SubscriptionAddon::query()->where('group_id', $groupId)->get()->keyBy('addon_id');
        $included = $package->modules ?? [];

        return array_values(Addon::query()->where(fn ($q) => $q->where('status', Addon::STATUS_PUBLISHED)->orWhereIn('id', $mine->keys()))
            ->orderBy('price_minor')->get()
            ->map(function (Addon $a) use ($mine, $included, $seats): array {
                $has = $mine->get($a->id);

                return ['key' => $a->key, 'name' => $a->name, 'description' => $a->description, 'pricing' => $a->pricing, 'price' => $a->price_minor,
                    'module' => $a->module, 'included' => $a->module !== null && in_array($a->module, $included, true),
                    'active' => $has !== null, 'quantity' => $has->quantity ?? 1, 'ends_on' => $has?->ends_on?->toDateString(),
                    'monthly' => $a->monthly($seats, $has->quantity ?? 1), 'on_sale' => $a->status === Addon::STATUS_PUBLISHED];
            })->all());
    }
}

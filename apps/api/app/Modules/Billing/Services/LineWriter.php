<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Item;
use App\Modules\Billing\Permissions;
use App\Support\Ai\LanguageModel;

/**
 * "Write the lines for me" (Sprint 22A): turns a description of the work into
 * suggested quote lines, priced from the company's saved items. A suggestion
 * only; the person checks it and adds the lines (ADR-0011).
 *
 * Prices never come from the AI's imagination: a line takes its saved item's
 * price, or an amount written in the description, or none ("needs a price").
 */
final readonly class LineWriter
{
    public function __construct(private BillingAccess $access, private Items $items, private LanguageModel $ai) {}

    /**
     * @return array{lines: list<array{description: string, quantity_milli: int, unit: string|null, unit_price_minor: int, vat_code: string, item_id: string|null, needs_price: bool}>, from_ai: bool}
     */
    public function suggest(string $companyId, string $text): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t write quotes for this company.');
        $text = trim($text);
        $items = $this->items->all($companyId);
        $fallback = ['lines' => $this->guess($text, $items), 'from_ai' => false];
        if (! $this->ai->available()) {
            return $fallback;
        }
        try {
            $list = implode("\n", array_map(fn (Item $i): string => '- '.$i->name.($i->unit !== null ? ' (per '.$i->unit.')' : ''), array_slice($items, 0, 150)));
            $answer = $this->ai->complete(
                'You turn a description of work into quote lines for a South African business. Use the saved items below where they fit, using their exact names. '
                .'Keep every quantity the description gives, invent no work and no prices. '
                .'Reply with JSON only: {"lines": [{"description": "short line text", "quantity": number, "item": "exact saved item name or null", "amount": "a price in rand only if the description states one for this line, else null"}]}.'
                ."\n\nSaved items:\n".($list !== '' ? $list : '(none)'),
                [['role' => 'user', 'content' => mb_substr($text, 0, 3000)]],
                1200,
            );
            $json = json_decode((string) preg_replace('/^[^{]*|[^}]*$/', '', $answer), true);
            if (! is_array($json) || ! is_array($json['lines'] ?? null) || $json['lines'] === []) {
                return $fallback;
            }
            $byName = [];
            foreach ($items as $i) {
                $byName[mb_strtolower($i->name)] = $i;
            }
            $lines = [];
            foreach (array_slice($json['lines'], 0, 40) as $l) {
                if (! is_array($l) || ! is_string($l['description'] ?? null) || trim($l['description']) === '') {
                    continue;
                }
                $item = is_string($l['item'] ?? null) ? ($byName[mb_strtolower(trim($l['item']))] ?? null) : null;
                $qty = is_numeric($l['quantity'] ?? null) ? max(1, min(100_000_000, (int) round((float) $l['quantity'] * 1000))) : 1000;
                $stated = is_string($l['amount'] ?? null) || is_numeric($l['amount'] ?? null) ? self::amountIfInText((string) $l['amount'], $text) : null;
                $lines[] = self::line(mb_substr(trim($l['description']), 0, 2000), $qty, $item, $stated);
            }

            return $lines === [] ? $fallback : ['lines' => $lines, 'from_ai' => true];
        } catch (\Throwable) {
            return $fallback;
        }
    }

    /**
     * Without AI: one line per line or comma of the description, with a
     * leading number as the quantity, matched to a saved item by name.
     *
     * @param  list<Item>  $items
     * @return list<array{description: string, quantity_milli: int, unit: string|null, unit_price_minor: int, vat_code: string, item_id: string|null, needs_price: bool}>
     */
    private function guess(string $text, array $items): array
    {
        $lines = [];
        foreach (preg_split('/[\r\n;]+|,(?!\d)/', $text) ?: [] as $part) {
            $part = trim($part, " \t-•*");
            if ($part === '') {
                continue;
            }
            $qty = 1000;
            if (preg_match('/^(\d+(?:[.,]\d+)?)\s*(?:x\s+)?(.+)$/iu', $part, $m) === 1) {
                $qty = max(1, min(100_000_000, (int) round((float) str_replace(',', '.', $m[1]) * 1000)));
                $part = trim($m[2]);
            }
            $match = null;
            foreach ($items as $i) {
                if (str_contains(mb_strtolower($part), mb_strtolower($i->name)) || str_contains(mb_strtolower($i->name), mb_strtolower($part))) {
                    $match = $i;
                    break;
                }
            }
            $lines[] = self::line(mb_substr($part, 0, 2000), $qty, $match, null);
            if (count($lines) >= 40) {
                break;
            }
        }

        return $lines;
    }

    /** @return array{description: string, quantity_milli: int, unit: string|null, unit_price_minor: int, vat_code: string, item_id: string|null, needs_price: bool} */
    private static function line(string $description, int $qty, ?Item $item, ?int $stated): array
    {
        $price = $item->unit_price_minor ?? $stated;

        return [
            'description' => $item !== null && mb_strlen($description) < 3 ? $item->name : $description,
            'quantity_milli' => $qty,
            'unit' => $item?->unit,
            'unit_price_minor' => $price ?? 0,
            'vat_code' => $item->vat_code ?? 'standard',
            'item_id' => $item?->id,
            'needs_price' => $price === null,
        ];
    }

    /** An amount the AI quoted, only if those digits really are in the description (in cents). */
    private static function amountIfInText(string $amount, string $text): ?int
    {
        $digits = preg_replace('/[^\d.]/', '', str_replace([' ', ','], '', $amount)) ?? '';
        if ($digits === '' || ! is_numeric($digits)) {
            return null;
        }
        $whole = (string) (int) floor((float) $digits);
        $plain = preg_replace('/(?<=\d)[ ,](?=\d{3}\b)/', '', $text) ?? $text;
        if ($whole === '0' || preg_match('/(?<![\d.])'.preg_quote($whole, '/').'(?![\d])/', $plain) !== 1) {
            return null;
        }

        return (int) round((float) $digits * 100);
    }
}

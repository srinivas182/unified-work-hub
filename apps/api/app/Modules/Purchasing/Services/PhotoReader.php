<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Support\Ai\DocumentReader;
use App\Support\Http\ProblemException;

/**
 * Reads a photo of what's needed, a shelf price or a supplier's quote, and
 * suggests the request: what it is, the supplier and the lines. The person
 * checks and changes it before asking (ADR-0011). Only the photo is sent.
 */
final readonly class PhotoReader
{
    private const SYSTEM = 'You read photos for a South African business buying things: a product, a shelf price, a till slip, or a supplier\'s quote. '
        .'Answer only with JSON: {"title": short plain words for what is being bought, "supplier": the shop or supplier name if printed, else null, '
        .'"prices_include_vat": true if prices shown include VAT (shop prices usually do), '
        .'"lines": [{"description": string, "quantity": number, "price_each": number in rand as printed, or null if no price is visible}]}. '
        .'Never guess a price that isn\'t in the photo. Leave out personal details such as names, phone numbers or ID numbers.';

    public function __construct(private Photos $photos, private DocumentReader $reader) {}

    /**
     * @return array{title: string|null, supplier_name: string|null, prices_include_vat: bool, lines: list<array{description: string, quantity_milli: int, unit_price_minor: int|null}>}
     */
    public function suggest(string $photoId): array
    {
        $photo = $this->photos->mine($photoId);
        if (! in_array($photo->mime, DocumentReader::TYPES, true)) {
            throw new ProblemException(422, 'cant-read', 'Can’t read this one', 'This kind of photo can’t be read. Type what you need instead.');
        }
        $answer = $this->reader->read(self::SYSTEM, 'What is being bought in this photo?', $photo->mime, $this->photos->bytes($photo), 1500);

        return self::parse($answer);
    }

    /** @return array{title: string|null, supplier_name: string|null, prices_include_vat: bool, lines: list<array{description: string, quantity_milli: int, unit_price_minor: int|null}>} */
    public static function parse(string $answer): array
    {
        $start = strpos($answer, '{');
        $end = strrpos($answer, '}');
        $data = $start !== false && $end !== false ? json_decode(substr($answer, $start, $end - $start + 1), true) : null;
        if (! is_array($data)) {
            throw new ProblemException(422, 'cant-read', 'Couldn’t read the photo', 'The photo couldn’t be read. Try a clearer photo, or type what you need.');
        }
        $text = static fn (mixed $v, int $max): ?string => is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : null;
        $lines = [];
        foreach (array_slice(is_array($data['lines'] ?? null) ? $data['lines'] : [], 0, 30) as $l) {
            if (! is_array($l) || ($description = $text($l['description'] ?? null, 500)) === null) {
                continue;
            }
            $qty = is_numeric($l['quantity'] ?? null) && (float) $l['quantity'] > 0 ? (int) round((float) $l['quantity'] * 1000) : 1000;
            $price = is_numeric($l['price_each'] ?? null) && (float) $l['price_each'] >= 0 ? (int) round((float) $l['price_each'] * 100) : null;
            $lines[] = ['description' => $description, 'quantity_milli' => min($qty, 100_000_000), 'unit_price_minor' => $price === null ? null : min($price, 10_000_000_000)];
        }

        return ['title' => $text($data['title'] ?? null, 160), 'supplier_name' => $text($data['supplier'] ?? null, 160),
            'prices_include_vat' => ($data['prices_include_vat'] ?? true) !== false, 'lines' => $lines];
    }
}

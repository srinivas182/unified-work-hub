<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Services;

use App\Modules\Expenses\Categories;
use App\Support\Ai\DocumentReader;

/**
 * Reads a till slip or tax invoice and suggests the claim: where, when, the
 * total, the VAT and a category. The person checks it before sending
 * (ADR-0011). Only the photo is sent, and nothing is kept by the AI provider
 * for training.
 */
final readonly class ReceiptReader
{
    private const SYSTEM = 'You read South African till slips and tax invoices for an expense claim. Answer only with JSON: '
        .'{"merchant": the shop or supplier name as printed, or null, "date": the date on the slip as YYYY-MM-DD, or null, '
        .'"total": the amount paid in rand as a number, or null, "vat": the VAT amount in rand if printed, else null, '
        .'"category": one of fuel, tolls_parking, travel, accommodation, meals, phone, software, stationery, materials, other}. '
        .'Never guess an amount that isn\'t printed. Leave out card numbers, names, phone numbers and ID numbers.';

    public function __construct(private DocumentReader $reader) {}

    public function available(): bool
    {
        return $this->reader->available();
    }

    /** @return array{merchant: string|null, spent_on: string|null, amount_minor: int|null, vat_minor: int|null, category: string|null} */
    public function suggest(string $mime, string $bytes): array
    {
        return self::parse($this->reader->read(self::SYSTEM, 'What does this receipt say?', $mime, $bytes, 600));
    }

    /** @return array{merchant: string|null, spent_on: string|null, amount_minor: int|null, vat_minor: int|null, category: string|null} */
    public static function parse(string $answer): array
    {
        $start = strpos($answer, '{');
        $end = strrpos($answer, '}');
        $data = $start !== false && $end !== false ? json_decode(substr($answer, $start, $end - $start + 1), true) : null;
        $data = is_array($data) ? $data : [];
        $money = static fn (mixed $v): ?int => is_numeric($v) && (float) $v >= 0 && (float) $v < 100_000_000 ? (int) round((float) $v * 100) : null;
        $date = is_string($data['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['date']) === 1 && strtotime($data['date']) !== false ? $data['date'] : null;
        $category = is_string($data['category'] ?? null) && isset(Categories::ALL[$data['category']]) && $data['category'] !== 'km' ? $data['category'] : null;
        $merchant = is_string($data['merchant'] ?? null) && trim($data['merchant']) !== '' ? mb_substr(trim($data['merchant']), 0, 120) : null;
        $total = $money($data['total'] ?? null);
        $vat = $money($data['vat'] ?? null);

        return ['merchant' => $merchant, 'spent_on' => $date, 'amount_minor' => $total, 'vat_minor' => $vat !== null && $total !== null && $vat <= $total ? $vat : null, 'category' => $category];
    }
}

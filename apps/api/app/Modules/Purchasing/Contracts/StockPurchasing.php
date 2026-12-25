<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Contracts;

/**
 * Buying stock (published interface, Sprint 40B, ADR-0113): the Stock module
 * asks to buy what's running low, and reads what arrived for its items.
 */
interface StockPurchasing
{
    /**
     * A purchase request for stock items, as the signed-in person, through the
     * usual approval rules. Prices are excluding VAT. With `send` it goes for
     * approval straight away (or is approved at once under the company's limit).
     *
     * @param  list<array{stock_item_id: string, description: string, quantity_milli: int, unit: string|null, unit_price_minor: int}>  $lines
     * @return array{id: string, number: string, status: string, total_minor: int}
     */
    public function askToBuy(string $companyId, ?string $supplierId, string $title, string $reason, array $lines, bool $send): array;

    /**
     * What arrived on a delivery for stock items: quantity and the cost each
     * excluding VAT, from the order line's price.
     *
     * @return list<array{stock_item_id: string, quantity_milli: int, unit_cost_minor: int}>
     */
    public function receivedStock(string $receiptId): array;

    /**
     * Suppliers' names, for showing a stock item's preferred supplier.
     *
     * @param  list<string>  $supplierIds
     * @return array<string, string>
     */
    public function supplierNames(array $supplierIds): array;
}

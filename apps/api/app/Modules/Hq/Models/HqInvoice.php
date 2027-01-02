<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A VAT invoice we send a customer for their package (Sprint 29C).
 *
 * @property string $id
 * @property string $number
 * @property string $group_id
 * @property string $kind first|renewal|change
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property list<array{description: string, quantity: int, unit_minor: int, amount_minor: int}> $lines
 * @property array{package_id: string, seats: int, new_period: bool}|null $change
 * @property array<string, int>|null $credit WhatsApp credit to add, by wallet (company id or "group"), in cents before VAT
 * @property int $subtotal_minor
 * @property int $vat_minor
 * @property int $total_minor
 * @property string $currency
 * @property string $status open|paid|failed|void
 * @property string|null $method
 * @property int $attempts
 * @property Carbon|null $next_attempt_on
 * @property string|null $failure
 * @property string|null $provider_ref
 * @property string|null $pending_ref
 * @property int $refunded_minor
 * @property Carbon|null $disputed_at
 * @property Carbon|null $paid_at
 * @property Carbon $created_at
 */
final class HqInvoice extends Model
{
    use HasUuids;

    protected $table = 'hq_invoices';

    protected $fillable = ['number', 'group_id', 'kind', 'period_start', 'period_end', 'lines', 'change', 'credit', 'subtotal_minor', 'vat_minor', 'total_minor', 'currency', 'status', 'method', 'attempts', 'next_attempt_on', 'failure', 'provider_ref', 'paid_at', 'pending_ref', 'refunded_minor', 'disputed_at'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'lines' => 'array', 'change' => 'array', 'credit' => 'array', 'subtotal_minor' => 'integer', 'vat_minor' => 'integer',
            'total_minor' => 'integer', 'attempts' => 'integer', 'next_attempt_on' => 'date', 'paid_at' => 'datetime', 'refunded_minor' => 'integer', 'disputed_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}

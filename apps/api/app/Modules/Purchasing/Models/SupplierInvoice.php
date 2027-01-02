<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A supplier's invoice that arrived by email, the portal or an upload; company empty until it is routed (Sprint 23C).
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $reference
 * @property string $status
 * @property string $source
 * @property string|null $from_email
 * @property string|null $from_name
 * @property string|null $subject
 * @property string|null $supplier_id
 * @property string|null $order_id
 * @property string|null $supplier_name
 * @property string|null $supplier_vat_number
 * @property string|null $invoice_number
 * @property Carbon|null $invoice_date
 * @property Carbon|null $due_date
 * @property string|null $order_number_seen
 * @property bool $vat_charged
 * @property int $subtotal_minor
 * @property int $vat_minor
 * @property int $total_minor
 * @property string|null $routed_by
 * @property array<string, mixed> $read
 * @property string $file_path
 * @property string $file_name
 * @property string $file_mime
 * @property int $file_size
 * @property string|null $message_id
 * @property string|null $confirmed_by
 * @property Carbon|null $confirmed_at
 * @property string|null $rejected_reason
 * @property string|null $file_hash
 * @property string|null $number_key
 * @property list<array{check: string, reason: string, by: string, at: string}> $overrides
 * @property string|null $pay_status null (not started), waiting, ready, in_batch, paid (Sprint R3)
 * @property int $paid_minor
 * @property Carbon|null $paid_on
 * @property string|null $pay_approval_id
 * @property string|null $ready_by
 * @property Carbon|null $ready_at
 * @property string|null $pay_note
 * @property string|null $duplicate_of a copy confirmed before confirming twice was blocked (Sprint R3)
 * @property int $lock_version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class SupplierInvoice extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'purchasing_supplier_invoices';

    protected $fillable = ['company_id', 'reference', 'status', 'source', 'from_email', 'from_name', 'subject', 'supplier_id', 'order_id', 'supplier_name', 'supplier_vat_number', 'invoice_number', 'invoice_date', 'due_date', 'order_number_seen', 'vat_charged', 'subtotal_minor', 'vat_minor', 'total_minor', 'routed_by', 'read', 'file_path', 'file_name', 'file_mime', 'file_size', 'message_id', 'confirmed_by', 'confirmed_at', 'rejected_reason', 'file_hash', 'number_key', 'overrides', 'lock_version',
        'pay_status', 'paid_minor', 'paid_on', 'pay_approval_id', 'ready_by', 'ready_at', 'pay_note', 'duplicate_of'];

    public const READING = 'reading';

    public const TO_CHECK = 'to_check';

    public const CONFIRMED = 'confirmed';

    public const REJECTED = 'rejected';

    /** Paying (Sprint R3): waiting for someone to approve paying it. */
    public const PAY_WAITING = 'waiting';

    public const PAY_READY = 'ready';

    public const PAY_IN_BATCH = 'in_batch';

    public const PAY_PAID = 'paid';

    /** Group-wide rows (no company yet) stay visible to the whole group. */
    protected bool $groupWideRows = true;

    protected function casts(): array
    {
        return ['invoice_date' => 'date', 'due_date' => 'date', 'vat_charged' => 'boolean', 'subtotal_minor' => 'integer', 'vat_minor' => 'integer', 'total_minor' => 'integer', 'read' => 'array', 'file_size' => 'integer', 'confirmed_at' => 'datetime', 'overrides' => 'array', 'lock_version' => 'integer',
            'paid_minor' => 'integer', 'paid_on' => 'date', 'ready_at' => 'datetime'];
    }
}

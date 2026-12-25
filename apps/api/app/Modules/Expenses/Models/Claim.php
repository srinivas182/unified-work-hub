<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An expense claim (Sprint 43C).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $claimant_id
 * @property string $kind
 * @property Carbon $spent_on
 * @property string|null $merchant
 * @property string $category
 * @property string|null $description
 * @property int $amount_minor
 * @property int $vat_minor
 * @property int|null $km_tenths
 * @property int|null $rate_minor
 * @property string|null $job_id
 * @property string|null $receipt_path
 * @property string|null $receipt_name
 * @property string|null $no_receipt_reason
 * @property string $status
 * @property string|null $approval_request_id
 * @property Carbon|null $decided_at
 * @property Carbon|null $paid_on
 * @property string|null $paid_by
 * @property string|null $paid_ref
 * @property Carbon $created_at
 */
final class Claim extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'expense_claims';

    /** @var array<string, mixed> */
    protected $attributes = ['kind' => 'spend', 'vat_minor' => 0, 'status' => 'submitted'];

    protected $fillable = ['company_id', 'claimant_id', 'kind', 'spent_on', 'merchant', 'category', 'description', 'amount_minor', 'vat_minor', 'km_tenths', 'rate_minor', 'job_id',
        'receipt_path', 'receipt_name', 'no_receipt_reason', 'status', 'approval_request_id', 'decided_at', 'paid_on', 'paid_by', 'paid_ref'];

    protected function casts(): array
    {
        return ['spent_on' => 'date', 'paid_on' => 'date', 'decided_at' => 'datetime', 'amount_minor' => 'integer', 'vat_minor' => 'integer', 'km_tenths' => 'integer', 'rate_minor' => 'integer'];
    }
}

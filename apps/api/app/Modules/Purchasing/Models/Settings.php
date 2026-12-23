<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A company's purchasing settings (Sprint 23A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $request_prefix
 * @property string $order_prefix
 * @property string $receipt_prefix
 * @property string|null $deliver_to
 * @property string|null $order_terms
 * @property int|null $approve_below_minor
 * @property int $match_tolerance_minor
 * @property string|null $updated_by
 */
final class Settings extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'purchasing_settings';

    protected $fillable = ['company_id', 'request_prefix', 'order_prefix', 'receipt_prefix', 'deliver_to', 'order_terms', 'approve_below_minor', 'match_tolerance_minor', 'updated_by'];

    protected function casts(): array
    {
        return ['approve_below_minor' => 'integer', 'match_tolerance_minor' => 'integer'];
    }
}

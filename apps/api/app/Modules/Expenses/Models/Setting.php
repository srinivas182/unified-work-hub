<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A company's expense settings (Sprint 43C).
 *
 * @property string $id
 * @property string $company_id
 * @property int $km_rate_minor
 * @property int $receipt_over_minor
 */
final class Setting extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'expense_settings';

    /** @var array<string, mixed> */
    protected $attributes = ['km_rate_minor' => 495, 'receipt_over_minor' => 0];

    protected $fillable = ['company_id', 'km_rate_minor', 'receipt_over_minor'];

    protected function casts(): array
    {
        return ['km_rate_minor' => 'integer', 'receipt_over_minor' => 'integer'];
    }
}

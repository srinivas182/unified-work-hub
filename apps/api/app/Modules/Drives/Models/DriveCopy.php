<?php

declare(strict_types=1);

namespace App\Modules\Drives\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An invoice PDF saved (or being saved) to the company folder (Sprint 45C).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $invoice_id
 * @property string $name
 * @property string $status
 * @property string|null $web_url
 * @property string|null $last_error
 * @property int $attempts
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class DriveCopy extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'drive_copies';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending', 'attempts' => 0];

    protected $fillable = ['company_id', 'invoice_id', 'name', 'status', 'web_url', 'last_error', 'attempts'];

    protected function casts(): array
    {
        return ['attempts' => 'integer'];
    }
}

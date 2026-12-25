<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A partner (IT reseller) in the partner programme (Sprint 46A, ADR-0131).
 *
 * @property string $id
 * @property string $name
 * @property string $code
 * @property string $email
 * @property int $commission_percent
 * @property int $commission_months
 * @property string $status
 * @property string|null $payout_details
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class Partner extends Model
{
    use HasUuids;

    protected $table = 'hq_partners';

    /** @var array<string, mixed> */
    protected $attributes = ['commission_percent' => 20, 'commission_months' => 12, 'status' => 'active'];

    protected $fillable = ['name', 'code', 'email', 'commission_percent', 'commission_months', 'status', 'payout_details', 'created_by'];

    protected function casts(): array
    {
        return ['commission_percent' => 'integer', 'commission_months' => 'integer'];
    }
}

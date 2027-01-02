<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An online payment still waiting for the provider's answer (ids and times
 * only, no row-level security), so the scheduler knows which workspaces to
 * wake and ask the provider again (R1, ADR-0167).
 *
 * @property string $attempt_id
 * @property string $group_id
 * @property Carbon $check_at
 * @property int $tries
 */
final class PaymentCheck extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'attempt_id';

    protected $table = 'billing_payment_checks';

    protected $fillable = ['attempt_id', 'group_id', 'check_at', 'tries'];

    protected function casts(): array
    {
        return ['check_at' => 'datetime', 'tries' => 'integer'];
    }
}

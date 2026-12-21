<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Per-company job numbers (EKA-1, EKA-2…), handed out under a row lock.
 *
 * @property string $company_id
 * @property string $prefix
 * @property int $next_number
 */
final class Counter extends Model
{
    use BelongsToTenant;

    protected bool $companyScoped = true;

    protected $table = 'work_counters';

    protected $primaryKey = 'company_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['company_id', 'prefix', 'next_number'];

    protected function casts(): array
    {
        return ['next_number' => 'integer'];
    }
}

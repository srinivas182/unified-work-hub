<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A budget for one financial year (Sprint 35B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property Carbon $year_from
 * @property string $name
 * @property string|null $created_by
 */
final class Budget extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'acc_budgets';

    protected $fillable = ['company_id', 'year_from', 'name', 'created_by'];

    protected function casts(): array
    {
        return ['year_from' => 'date'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}

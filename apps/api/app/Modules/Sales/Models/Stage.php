<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A stage on a company's sales board (Sprint 21C).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $name
 * @property int $position
 * @property string $kind open | won | lost
 * @property int $probability percent
 * @property int|null $stuck_after_days
 * @property int|null $remind_after_days
 */
final class Stage extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'sales_stages';

    protected $fillable = ['company_id', 'name', 'position', 'kind', 'probability', 'stuck_after_days', 'remind_after_days'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'probability' => 'integer', 'stuck_after_days' => 'integer', 'remind_after_days' => 'integer'];
    }
}

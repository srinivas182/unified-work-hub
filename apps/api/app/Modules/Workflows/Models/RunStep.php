<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $company_id
 * @property string $run_id
 * @property string $step_id
 * @property string $type
 * @property string $outcome
 * @property string $summary
 * @property Carbon $at
 */
final class RunStep extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'wf_run_steps';

    protected $fillable = ['company_id', 'run_id', 'step_id', 'type', 'outcome', 'summary', 'at'];

    protected function casts(): array
    {
        return ['at' => 'datetime'];
    }
}

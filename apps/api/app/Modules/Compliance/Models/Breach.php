<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A security compromise: personal information accessed or taken without permission (Sprint 44B).
 *
 * @property string $id
 * @property string $company_id
 * @property Carbon $found_at
 * @property string $what_happened
 * @property list<string> $kinds
 * @property int|null $people_affected
 * @property string|null $contained
 * @property Carbon|null $regulator_at
 * @property string|null $regulator_ref
 * @property Carbon|null $people_told_at
 * @property string|null $people_told_how
 * @property string|null $job_id
 * @property string|null $created_by
 */
final class Breach extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'popia_breaches';

    /** @var array<string, mixed> */
    protected $attributes = ['kinds' => '[]'];

    protected $fillable = ['company_id', 'found_at', 'what_happened', 'kinds', 'people_affected', 'contained', 'regulator_at', 'regulator_ref', 'people_told_at', 'people_told_how', 'job_id', 'created_by'];

    protected function casts(): array
    {
        return ['found_at' => 'datetime', 'regulator_at' => 'datetime', 'people_told_at' => 'datetime', 'kinds' => 'array', 'people_affected' => 'integer'];
    }
}

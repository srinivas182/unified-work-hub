<?php

declare(strict_types=1);

namespace App\Modules\Setup\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A company's starting point (the owner's answers) or a measurement from the app (Sprint 48B, ADR-0140).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $kind
 * @property array<string, mixed> $values
 * @property string|null $taken_by
 * @property Carbon $taken_at
 */
final class Baseline extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'setup_baselines';

    protected $fillable = ['company_id', 'kind', 'values', 'taken_by', 'taken_at'];

    protected function casts(): array
    {
        return ['values' => 'array', 'taken_at' => 'datetime'];
    }
}

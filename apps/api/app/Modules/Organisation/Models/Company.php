<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A business inside a group.
 *
 * @property string $id
 * @property string $group_id
 * @property string $name
 * @property string|null $legal_name
 * @property string|null $brand_color
 * @property string|null $logo_path
 * @property array<string, string> $wording
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 */
final class Company extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $fillable = ['name', 'legal_name', 'brand_color', 'logo_path', 'wording'];

    protected $attributes = ['wording' => '{}'];

    protected function casts(): array
    {
        return ['wording' => 'array', 'archived_at' => 'datetime'];
    }

    /** @param Builder<Company> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Site\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A safety checklist a company uses for inspections (Sprint 27B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $name
 * @property list<string> $items
 * @property bool $active
 */
final class Checklist extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'site_checklists';

    protected $fillable = ['company_id', 'name', 'items', 'active'];

    protected function casts(): array
    {
        return ['items' => 'array', 'active' => 'boolean'];
    }
}

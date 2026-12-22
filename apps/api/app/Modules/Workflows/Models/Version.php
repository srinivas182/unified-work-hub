<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One version of a workflow. The draft has no number; published ones are frozen.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $workflow_id
 * @property int|null $number
 * @property array<string, mixed> $definition
 * @property string|null $notes
 * @property string|null $edited_by
 * @property string|null $published_by
 * @property Carbon|null $published_at
 * @property Carbon|null $updated_at
 */
final class Version extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'wf_versions';

    protected $fillable = ['company_id', 'workflow_id', 'number', 'definition', 'notes', 'edited_by', 'published_by', 'published_at'];

    protected function casts(): array
    {
        return ['definition' => 'array', 'number' => 'integer', 'published_at' => 'datetime'];
    }
}

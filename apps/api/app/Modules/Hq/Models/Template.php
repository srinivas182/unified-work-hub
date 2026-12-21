<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An entry in the template registry (skeleton, ADR-0021): industry packs,
 * workflows, forms and reports. Their content arrives in later sprints.
 *
 * @property string $id
 * @property string $key
 * @property string $name
 * @property string $kind
 * @property string|null $industry
 * @property string|null $description
 * @property string $status
 * @property int $version
 * @property list<string> $requires_modules
 */
final class Template extends Model
{
    use HasUuids;

    public const KINDS = ['industry-pack', 'workflow', 'form', 'report'];

    protected $table = 'hq_templates';

    protected $fillable = ['key', 'name', 'kind', 'industry', 'description', 'status', 'version', 'requires_modules'];

    protected function casts(): array
    {
        return ['requires_modules' => 'array', 'version' => 'integer'];
    }
}

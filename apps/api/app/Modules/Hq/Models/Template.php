<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An entry in the template registry (ADR-0021): industry packs, workflows,
 * forms and reports. Industry packs carry their content (template studio v1, ADR-0032).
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
 * @property array<string, mixed>|null $content
 * @property Carbon|null $published_at
 */
final class Template extends Model
{
    use HasUuids;

    public const KINDS = ['industry-pack', 'workflow', 'form', 'report'];

    protected $table = 'hq_templates';

    protected $fillable = ['key', 'name', 'kind', 'industry', 'description', 'status', 'version', 'requires_modules', 'content', 'published_at'];

    protected function casts(): array
    {
        return ['requires_modules' => 'array', 'version' => 'integer', 'content' => 'array', 'published_at' => 'datetime'];
    }
}

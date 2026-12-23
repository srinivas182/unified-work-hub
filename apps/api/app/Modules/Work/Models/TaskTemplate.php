<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A checklist a company reuses on jobs (Sprint 20G).
 *
 * @property string $id
 * @property string $company_id
 * @property string $name
 * @property list<array{title: string, due_days: int|null, who?: string|null}> $tasks
 * @property string|null $created_by
 */
final class TaskTemplate extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'work_task_templates';

    protected $fillable = ['company_id', 'name', 'tasks', 'created_by'];

    protected function casts(): array
    {
        return ['tasks' => 'array'];
    }
}

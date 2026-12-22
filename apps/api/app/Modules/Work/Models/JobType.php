<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A kind of job (ticket, project, site visit…) and its statuses, as data.
 * Group-wide when company_id is null.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $key
 * @property string $name
 * @property list<array{key: string, name: string, category: string}> $statuses
 * @property string $default_status
 * @property bool $is_default
 * @property list<array{key: string, label: string, type: string, required: bool, options?: list<string>, help?: string}> $fields
 * @property Carbon|null $archived_at
 */
final class JobType extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const CATEGORIES = ['open', 'active', 'done', 'cancelled'];

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'work_job_types';

    protected $fillable = ['company_id', 'key', 'name', 'statuses', 'default_status', 'is_default', 'fields'];

    protected function casts(): array
    {
        return ['fields' => 'array', 'statuses' => 'array', 'is_default' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** @return array{key: string, name: string, category: string}|null */
    public function status(string $key): ?array
    {
        foreach ($this->statuses as $status) {
            if ($status['key'] === $key) {
                return $status;
            }
        }

        return null;
    }
}

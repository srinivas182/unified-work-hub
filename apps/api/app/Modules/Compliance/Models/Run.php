<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One time a check was done, or missed (Sprint 44A).
 *
 * @property string $id
 * @property string $company_id
 * @property string $checklist_id
 * @property string $checklist_name
 * @property Carbon $due_on
 * @property string $status
 * @property list<array<string, mixed>> $results
 * @property int $failed
 * @property list<string> $job_ids
 * @property string|null $done_by
 * @property Carbon|null $done_at
 * @property string|null $client_ref
 */
final class Run extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'compliance_runs';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'done', 'results' => '[]', 'job_ids' => '[]', 'failed' => 0];

    protected $fillable = ['company_id', 'checklist_id', 'checklist_name', 'due_on', 'status', 'results', 'failed', 'job_ids', 'done_by', 'done_at', 'client_ref'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_at' => 'datetime', 'results' => 'array', 'job_ids' => 'array', 'failed' => 'integer'];
    }
}

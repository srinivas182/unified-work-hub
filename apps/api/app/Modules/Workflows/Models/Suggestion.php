<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $company_id
 * @property string $workflow_id
 * @property array<string, mixed> $definition
 * @property string $note
 * @property string $suggested_by
 * @property string $status
 * @property string|null $decided_by
 * @property string|null $reply
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 */
final class Suggestion extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'wf_suggestions';

    protected $fillable = ['company_id', 'workflow_id', 'definition', 'note', 'suggested_by', 'status', 'decided_by', 'reply', 'decided_at'];

    protected function casts(): array
    {
        return ['definition' => 'array', 'decided_at' => 'datetime'];
    }
}

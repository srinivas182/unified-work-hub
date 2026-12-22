<?php

declare(strict_types=1);

namespace App\Modules\Routing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened to one new request in the group's inbox, and why.
 *
 * @property string $id
 * @property string $group_id
 * @property string $conversation_id
 * @property string $status
 * @property string $reason
 * @property list<string> $suggested
 * @property list<string> $company_ids
 * @property list<string> $job_ids
 * @property Carbon|null $due_at
 * @property Carbon|null $escalated_at
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $created_at
 */
final class RoutedRequest extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const ROUTED = 'routed';

    public const SPLIT = 'split';

    public const TRIAGE = 'triage';

    public const SORTED = 'sorted';

    public const DISMISSED = 'dismissed';

    protected $table = 'routing_requests';

    protected $fillable = ['conversation_id', 'status', 'reason', 'suggested', 'company_ids', 'job_ids', 'due_at', 'escalated_at', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['suggested' => 'array', 'company_ids' => 'array', 'job_ids' => 'array', 'due_at' => 'datetime', 'escalated_at' => 'datetime', 'decided_at' => 'datetime'];
    }
}

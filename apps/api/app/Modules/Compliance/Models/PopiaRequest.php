<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A request from a person about their information, or for records under PAIA (Sprint 44B).
 *
 * @property string $id
 * @property string $company_id
 * @property string $kind
 * @property string $requester
 * @property string|null $contact
 * @property string|null $details
 * @property Carbon $received_on
 * @property Carbon $due_on
 * @property string|null $extended_reason
 * @property string $status
 * @property string|null $outcome
 * @property string|null $job_id
 * @property list<string> $alerts_done
 * @property string|null $closed_by
 * @property Carbon|null $closed_at
 * @property string|null $created_by
 */
final class PopiaRequest extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'popia_requests';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'open', 'alerts_done' => '[]'];

    protected $fillable = ['company_id', 'kind', 'requester', 'contact', 'details', 'received_on', 'due_on', 'extended_reason', 'status', 'outcome', 'job_id', 'alerts_done', 'closed_by', 'closed_at', 'created_by'];

    protected function casts(): array
    {
        return ['received_on' => 'date', 'due_on' => 'date', 'alerts_done' => 'array', 'closed_at' => 'datetime'];
    }
}

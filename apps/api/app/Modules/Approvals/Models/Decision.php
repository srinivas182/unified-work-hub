<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One approver's answer at one step.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $request_id
 * @property int $step
 * @property string $approver_id
 * @property string $status
 * @property bool $escalated_to
 * @property string|null $token_hash
 * @property Carbon|null $token_expires_at
 * @property string|null $channel
 * @property string|null $comment
 * @property string|null $ip
 * @property Carbon|null $reminded_at
 * @property Carbon|null $escalated_at
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property string|null $covering_for the away approver this decision stands in for (ADR-0171)
 * @property-read ApprovalRequest|null $request
 */
final class Decision extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'approval_decisions';

    protected $fillable = ['company_id', 'request_id', 'step', 'approver_id', 'status', 'escalated_to', 'token_hash', 'token_expires_at', 'channel', 'comment', 'ip', 'reminded_at', 'escalated_at', 'decided_at', 'covering_for'];

    protected $hidden = ['token_hash'];

    /** @return BelongsTo<ApprovalRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class, 'request_id');
    }

    protected function casts(): array
    {
        return ['step' => 'integer', 'escalated_to' => 'boolean', 'token_expires_at' => 'datetime', 'reminded_at' => 'datetime', 'escalated_at' => 'datetime', 'decided_at' => 'datetime'];
    }
}

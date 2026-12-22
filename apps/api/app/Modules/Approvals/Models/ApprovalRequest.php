<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string|null $rule_id
 * @property string $subject_type
 * @property string $title
 * @property string|null $details
 * @property int|null $amount
 * @property string $currency
 * @property string|null $job_id
 * @property string|null $source_module
 * @property string|null $source_id
 * @property string $requested_by
 * @property string $status
 * @property int $current_step
 * @property list<array{name: string, approvers: list<array<string, string>>, mode: string, remind_after_minutes: int, escalate_after_minutes: int, escalate_to: list<array<string, string>>}> $steps
 * @property int|null $quick_approve_limit
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 */
final class ApprovalRequest extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'approval_requests';

    protected $fillable = ['company_id', 'rule_id', 'subject_type', 'title', 'details', 'amount', 'currency', 'job_id', 'source_module', 'source_id', 'requested_by', 'status', 'current_step', 'steps', 'quick_approve_limit', 'decided_at'];

    /** @return HasMany<Decision, $this> */
    public function decisions(): HasMany
    {
        return $this->hasMany(Decision::class, 'request_id');
    }

    /** May this be approved from an email link or WhatsApp, without signing in? */
    public function quickAllowed(): bool
    {
        return $this->quick_approve_limit === null || ($this->amount ?? 0) <= $this->quick_approve_limit;
    }

    protected function casts(): array
    {
        return ['steps' => 'array', 'amount' => 'integer', 'current_step' => 'integer', 'quick_approve_limit' => 'integer', 'decided_at' => 'datetime'];
    }
}

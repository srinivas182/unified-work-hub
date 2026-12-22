<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $name
 * @property string|null $subject_type
 * @property int|null $min_amount
 * @property string $currency
 * @property list<array{name: string, approvers: list<array<string, string>>, mode: string, remind_after_minutes: int, escalate_after_minutes: int, escalate_to: list<array<string, string>>}> $steps
 * @property int|null $quick_approve_limit
 * @property bool $active
 */
final class ApprovalRule extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'approval_rules';

    protected $fillable = ['company_id', 'name', 'subject_type', 'min_amount', 'currency', 'steps', 'quick_approve_limit', 'active'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'min_amount' => 'integer', 'quick_approve_limit' => 'integer', 'active' => 'boolean'];
    }
}

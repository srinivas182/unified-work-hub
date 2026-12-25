<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A security finding reported to the bug bounty (Sprint 46B, ADR-0132).
 *
 * @property string $id
 * @property string $reference
 * @property string $reporter_name
 * @property string $reporter_email
 * @property string $title
 * @property string $details
 * @property string|null $affected
 * @property string $status
 * @property string|null $severity
 * @property int|null $reward_minor
 * @property Carbon|null $paid_at
 * @property string|null $credit_name
 * @property string|null $note
 * @property string|null $handled_by
 * @property Carbon|null $fixed_at
 * @property Carbon $created_at
 */
final class HqSecurityReport extends Model
{
    use HasUuids;

    public const STATUSES = ['new', 'triaging', 'valid', 'invalid', 'duplicate', 'fixed'];

    public const SEVERITIES = ['low', 'medium', 'high', 'critical'];

    protected $table = 'hq_security_reports';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'new'];

    protected $fillable = ['reference', 'reporter_name', 'reporter_email', 'title', 'details', 'affected', 'status', 'severity', 'reward_minor', 'paid_at', 'credit_name', 'note', 'handled_by', 'fixed_at'];

    protected function casts(): array
    {
        return ['reward_minor' => 'integer', 'paid_at' => 'datetime', 'fixed_at' => 'datetime'];
    }
}

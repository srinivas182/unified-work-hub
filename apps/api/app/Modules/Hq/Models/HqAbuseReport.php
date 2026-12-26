<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A report about an email a workspace sent (Sprint 54B). Platform data, no tenant.
 *
 * @property string $id
 * @property string|null $group_id
 * @property string $kind
 * @property string|null $details
 * @property string|null $reporter_email
 * @property string $ip_hash
 * @property string $status
 * @property string|null $handled_by
 * @property Carbon|null $handled_at
 * @property Carbon $created_at
 */
final class HqAbuseReport extends Model
{
    use HasUuids;

    public const KINDS = ['phishing', 'spam', 'scam', 'other'];

    protected $table = 'hq_abuse_reports';

    protected $fillable = ['group_id', 'kind', 'details', 'reporter_email', 'ip_hash', 'status', 'handled_by', 'handled_at'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }
}

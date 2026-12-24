<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Something the sync couldn't settle by itself (Sprint 36A).
 *
 * @property string $id
 * @property string $company_id
 * @property string $provider
 * @property string $kind
 * @property string $key
 * @property string $label
 * @property string $message
 * @property Carbon|null $resolved_at
 * @property Carbon $created_at
 */
final class SyncIssue extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'acc_sync_issues';

    protected $fillable = ['company_id', 'provider', 'kind', 'key', 'label', 'message', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}

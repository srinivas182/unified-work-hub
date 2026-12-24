<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One record that exists both here and in the other system (Sprint 36A).
 *
 * @property string $id
 * @property string $company_id
 * @property string $provider
 * @property string $kind contact|invoice|credit_note|payment
 * @property string $local_id
 * @property string $remote_id
 * @property string $origin here|there|both
 * @property string|null $label
 * @property int|null $amount_minor
 * @property Carbon $synced_at
 */
final class SyncLink extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'acc_sync_links';

    protected $fillable = ['company_id', 'provider', 'kind', 'local_id', 'remote_id', 'origin', 'label', 'amount_minor', 'synced_at'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'synced_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}

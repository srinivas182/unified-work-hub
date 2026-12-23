<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A private link to the supplier portal (only its hash is kept).
 *
 * @property string $id
 * @property string $group_id
 * @property string $supplier_id
 * @property string $token_hash
 * @property string|null $sent_to
 * @property Carbon $expires_at
 * @property Carbon|null $last_used_at
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class SupplierLink extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'purchasing_supplier_links';

    protected $fillable = ['supplier_id', 'token_hash', 'sent_to', 'expires_at', 'last_used_at', 'created_by', 'created_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'last_used_at' => 'datetime', 'created_at' => 'datetime'];
    }
}

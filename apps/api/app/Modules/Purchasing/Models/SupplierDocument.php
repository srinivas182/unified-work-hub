<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A supplier's document: B-BBEE certificate, tax clearance, registration, with when it runs out.
 *
 * @property string $id
 * @property string $group_id
 * @property string $supplier_id
 * @property string $kind
 * @property string $name
 * @property string $mime
 * @property int $size
 * @property string $path
 * @property Carbon|null $expires_on
 * @property string $from
 * @property string|null $uploaded_by
 * @property Carbon $created_at
 */
final class SupplierDocument extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'purchasing_supplier_documents';

    protected $fillable = ['supplier_id', 'kind', 'name', 'mime', 'size', 'path', 'expires_on', 'from', 'uploaded_by', 'created_at'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'expires_on' => 'date', 'created_at' => 'datetime'];
    }
}

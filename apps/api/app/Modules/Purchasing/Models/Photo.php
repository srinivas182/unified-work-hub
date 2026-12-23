<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A photo or PDF on a purchase request or a delivery (stored privately, opened through short signed links).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $owner_type
 * @property string|null $owner_id
 * @property string $name
 * @property string $mime
 * @property int $size
 * @property string $path
 * @property string $uploaded_by
 * @property Carbon $created_at
 */
final class Photo extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'purchasing_photos';

    protected $fillable = ['company_id', 'owner_type', 'owner_id', 'name', 'mime', 'size', 'path', 'uploaded_by', 'created_at'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'created_at' => 'datetime'];
    }
}

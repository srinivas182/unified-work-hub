<?php

declare(strict_types=1);

namespace App\Modules\Drives\Models;

use App\Support\Security\TenantEncrypted;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A person's own OneDrive or Google Drive (Sprint 45C). Only they can use it.
 *
 * @property string $id
 * @property string $group_id
 * @property string $user_id
 * @property string $provider
 * @property string $address
 * @property array<string, mixed>|null $credentials
 * @property string $status
 * @property string|null $last_error
 */
final class DriveConnection extends Model
{
    use BelongsToTenant;
    use HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'active'];

    protected $fillable = ['user_id', 'provider', 'address', 'credentials', 'status', 'last_error'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['credentials' => TenantEncrypted::class.':array'];
    }
}

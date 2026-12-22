<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A person at a client (Sprint 21B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $client_id
 * @property string $name
 * @property string|null $role
 * @property string|null $email
 * @property string|null $phone
 * @property bool $is_primary
 * @property string|null $created_by
 * @property Carbon|null $created_at
 */
final class ClientContact extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'client_contacts';

    protected $fillable = ['client_id', 'name', 'role', 'email', 'phone', 'is_primary', 'created_by'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }
}

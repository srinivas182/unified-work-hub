<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $group_id
 * @property string $name
 * @property list<string> $emails
 * @property list<string> $phones
 * @property string|null $home_company_id
 * @property list<string> $company_ids
 * @property string|null $created_by
 * @property bool $shared
 * @property Carbon|null $last_contact_at
 * @property Carbon|null $archived_at hidden from lists; restore to bring back
 * @property string|null $archived_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Client extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'clients';

    protected $fillable = ['name', 'emails', 'phones', 'home_company_id', 'company_ids', 'created_by', 'shared', 'last_contact_at'];

    protected function casts(): array
    {
        return ['emails' => 'array', 'phones' => 'array', 'company_ids' => 'array', 'shared' => 'boolean', 'last_contact_at' => 'datetime', 'archived_at' => 'datetime'];
    }
}

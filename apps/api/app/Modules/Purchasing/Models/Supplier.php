<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A supplier, shared by every company in the group (Sprint 23B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $contact_name
 * @property string|null $vat_number
 * @property string|null $registration_number
 * @property string|null $address
 * @property int|null $bbbee_level
 * @property string|null $notes
 * @property list<string> $company_ids
 * @property bool $archived
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Supplier extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'purchasing_suppliers';

    protected $fillable = ['name', 'email', 'phone', 'contact_name', 'vat_number', 'registration_number', 'address', 'bbbee_level', 'notes', 'company_ids', 'archived', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['bbbee_level' => 'integer', 'company_ids' => 'array', 'archived' => 'boolean'];
    }
}

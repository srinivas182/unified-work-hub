<?php

declare(strict_types=1);

namespace App\Modules\Field\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A job card: the questions a technician answers on site (Sprint 42B).
 *
 * @property string $id
 * @property string $company_id
 * @property string $name
 * @property string|null $job_type_key
 * @property list<array{key: string, label: string, type: string, required: bool, options?: list<string>}> $fields
 * @property string $signature
 */
final class CardTemplate extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'field_card_templates';

    protected $fillable = ['company_id', 'name', 'job_type_key', 'fields', 'signature'];

    protected function casts(): array
    {
        return ['fields' => 'array'];
    }
}

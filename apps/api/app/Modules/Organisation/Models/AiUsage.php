<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One use of AI credits (R2, ADR-0168): who, in which company and department, and what for.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string|null $user_id
 * @property string|null $department
 * @property string $purpose
 * @property int $credits
 * @property Carbon $created_at
 */
final class AiUsage extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'organisation_ai_usage';

    protected $fillable = ['company_id', 'user_id', 'department', 'purpose', 'credits'];

    protected function casts(): array
    {
        return ['credits' => 'integer', 'created_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}

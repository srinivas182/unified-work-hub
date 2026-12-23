<?php

declare(strict_types=1);

namespace App\Modules\Property\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A repair on a work order: contractor quote, approval and the fix (Sprint 28A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_id
 * @property string $unit_id
 * @property string|null $contractor_name
 * @property string|null $contractor_phone
 * @property string $status
 * @property string|null $token_hash
 * @property int|null $quote_minor
 * @property string|null $quote_note
 * @property list<string> $quote_photos
 * @property Carbon|null $quoted_at
 * @property string|null $owner_token_hash
 * @property string|null $approved_by
 * @property string|null $decided_by_name
 * @property string|null $decision_note
 * @property Carbon|null $decided_at
 * @property string|null $fixed_note
 * @property list<string> $fixed_photos
 * @property Carbon|null $fixed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Repair extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'property_repairs';

    protected $fillable = ['company_id', 'job_id', 'unit_id', 'contractor_name', 'contractor_phone', 'status', 'token_hash', 'quote_minor', 'quote_note', 'quote_photos', 'quoted_at', 'owner_token_hash', 'approved_by', 'decided_by_name', 'decision_note', 'decided_at', 'fixed_note', 'fixed_photos', 'fixed_at'];

    protected function casts(): array
    {
        return ['quote_minor' => 'integer', 'quote_photos' => 'array', 'quoted_at' => 'datetime', 'decided_at' => 'datetime', 'fixed_photos' => 'array', 'fixed_at' => 'datetime'];
    }
}

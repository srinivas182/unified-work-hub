<?php

declare(strict_types=1);

namespace App\Modules\Site\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A change to the agreed work, priced and approved by the client (Sprint 27B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_id
 * @property int $number
 * @property string $title
 * @property string|null $description
 * @property int $amount_minor
 * @property int $extra_days
 * @property string $status
 * @property list<string> $photos
 * @property string|null $token_hash
 * @property Carbon|null $sent_at
 * @property Carbon|null $decided_at
 * @property string|null $decided_by_name
 * @property string|null $decision_note
 * @property string|null $invoice_id
 * @property string $created_by
 */
final class Variation extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'site_variations';

    protected $fillable = ['company_id', 'job_id', 'number', 'title', 'description', 'amount_minor', 'extra_days', 'status', 'photos', 'token_hash', 'sent_at', 'decided_at', 'decided_by_name', 'decision_note', 'invoice_id', 'created_by'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'amount_minor' => 'integer', 'extra_days' => 'integer', 'photos' => 'array', 'sent_at' => 'datetime', 'decided_at' => 'datetime'];
    }
}

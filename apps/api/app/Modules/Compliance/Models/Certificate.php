<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A certificate or licence the business must keep current (Sprint 44A).
 *
 * @property string $id
 * @property string $company_id
 * @property string $name
 * @property string $kind
 * @property string|null $reference
 * @property string|null $issued_by
 * @property Carbon|null $issued_on
 * @property Carbon|null $expires_on
 * @property int $alert_days
 * @property string|null $owner_id
 * @property string|null $file_path
 * @property string|null $file_name
 * @property string|null $job_id
 * @property list<string> $alerts_done
 * @property string|null $created_by
 */
final class Certificate extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'compliance_certificates';

    /** @var array<string, mixed> */
    protected $attributes = ['kind' => 'other', 'alert_days' => 60, 'alerts_done' => '[]'];

    protected $fillable = ['company_id', 'name', 'kind', 'reference', 'issued_by', 'issued_on', 'expires_on', 'alert_days', 'owner_id', 'file_path', 'file_name', 'job_id', 'alerts_done', 'created_by'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'expires_on' => 'date', 'alerts_done' => 'array', 'alert_days' => 'integer'];
    }
}

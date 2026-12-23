<?php

declare(strict_types=1);

namespace App\Modules\Site\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The client's sign-off of a job's snag list (Sprint 27B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_id
 * @property string $token_hash
 * @property string|null $signed_name
 * @property Carbon|null $signed_at
 * @property string|null $ip
 * @property array<mixed>|null $snapshot
 * @property string $created_by
 */
final class Signoff extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'site_signoffs';

    protected $fillable = ['company_id', 'job_id', 'token_hash', 'signed_name', 'signed_at', 'ip', 'snapshot', 'created_by'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime', 'snapshot' => 'array'];
    }
}

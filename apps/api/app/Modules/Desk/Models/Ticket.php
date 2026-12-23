<?php

declare(strict_types=1);

namespace App\Modules\Desk\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What only a ticket has, beside its job: who asked, how, and the job it became.
 *
 * @property string $id
 * @property string $company_id
 * @property string $job_id
 * @property string $channel
 * @property string|null $requester_name
 * @property string|null $requester_email
 * @property string|null $requester_phone
 * @property string|null $work_job_id
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class Ticket extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const CHANNELS = ['phone', 'email', 'portal', 'whatsapp', 'staff'];

    protected bool $companyScoped = true;

    protected $table = 'desk_tickets';

    protected $fillable = ['company_id', 'job_id', 'channel', 'requester_name', 'requester_email', 'requester_phone', 'work_job_id', 'created_by'];
}

<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * A job shared with someone whose guest invitation is still open. When they
 * accept, the job is shared with them (InvitationAccepted listener).
 *
 * @property int $id
 * @property string $company_id
 * @property string $job_id
 * @property string $invitation_id
 */
final class GuestInvitation extends Model
{
    use BelongsToTenant;

    protected bool $companyScoped = true;

    protected $table = 'work_job_guest_invitations';

    protected $fillable = ['company_id', 'job_id', 'invitation_id'];
}

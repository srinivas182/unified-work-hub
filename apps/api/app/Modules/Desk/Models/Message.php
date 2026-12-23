<?php

declare(strict_types=1);

namespace App\Modules\Desk\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One message on a ticket between the company and the client.
 *
 * @property string $id
 * @property string $company_id
 * @property string $ticket_id
 * @property string $from
 * @property string $author_name
 * @property string|null $user_id
 * @property string $body
 * @property string|null $sent_via
 * @property Carbon $created_at
 */
final class Message extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'desk_messages';

    protected $fillable = ['company_id', 'ticket_id', 'from', 'author_name', 'user_id', 'body', 'sent_via', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}

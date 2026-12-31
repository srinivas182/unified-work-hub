<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One email thread in a shared inbox. Open until someone closes it; a new
 * email from the customer opens it again.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $mailbox_id
 * @property string $subject
 * @property string $status
 * @property string|null $assignee_id
 * @property string|null $thread_key
 * @property string|null $contact_email
 * @property string|null $contact_name
 * @property string $channel
 * @property string|null $contact_phone
 * @property Carbon|null $window_closes_at
 * @property string|null $job_id
 * @property string|null $job_company_id
 * @property int $message_count
 * @property string|null $deal_id
 * @property Carbon|null $last_message_at
 * @property Carbon|null $created_at
 * @property-read Mailbox|null $mailbox
 */
final class Conversation extends Model
{
    use BelongsToTenant;
    use HasUuids;

    /** `spam` is Possible spam (Sprint 57G): kept, but out of the normal lists, with no alerts. */
    public const STATUSES = ['open', 'waiting', 'closed', 'spam'];

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'inbox_conversations';

    protected $fillable = ['company_id', 'mailbox_id', 'subject', 'status', 'assignee_id', 'thread_key', 'contact_email', 'contact_name', 'channel', 'contact_phone', 'window_closes_at', 'job_id', 'job_company_id', 'message_count', 'last_message_at', 'deal_id'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'window_closes_at' => 'datetime', 'message_count' => 'integer'];
    }

    /** @return BelongsTo<Mailbox, $this> */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }
}

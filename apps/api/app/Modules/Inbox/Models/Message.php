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
 * One email in a conversation, received ("in") or sent from the hub ("out").
 * html_body is stored already cleaned (no scripts, styles or remote images).
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $conversation_id
 * @property-read Conversation|null $conversation
 * @property string $mailbox_id
 * @property string $direction
 * @property string|null $message_id
 * @property string|null $in_reply_to
 * @property string|null $references
 * @property string|null $external_id
 * @property string|null $from_email
 * @property string|null $from_phone
 * @property string $kind
 * @property string|null $from_name
 * @property list<array{email: string, name?: string|null}> $to
 * @property list<array{email: string, name?: string|null}> $cc
 * @property string $subject
 * @property string|null $text_body
 * @property string|null $html_body
 * @property string|null $snippet
 * @property string|null $sent_by
 * @property string $delivery
 * @property Carbon $sent_at
 * @property list<array{kind: string, text: string}>|null $safety
 * @property Carbon|null $reported_at
 * @property string|null $reported_by
 */
final class Message extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'inbox_messages';

    protected $fillable = [
        'company_id', 'conversation_id', 'mailbox_id', 'direction', 'message_id', 'in_reply_to', 'references', 'external_id',
        'from_email', 'from_phone', 'kind', 'from_name', 'to', 'cc', 'subject', 'text_body', 'html_body', 'snippet', 'sent_by', 'delivery', 'sent_at', 'safety',
    ];

    protected function casts(): array
    {
        return ['to' => 'array', 'cc' => 'array', 'sent_at' => 'datetime', 'safety' => 'array', 'reported_at' => 'datetime'];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }
}

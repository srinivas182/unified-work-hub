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
 * @property string|null $inbox_message_id
 * @property list<string>|null $attachment_ids
 * @property Carbon $created_at
 */
final class Message extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'desk_messages';

    protected $fillable = ['company_id', 'ticket_id', 'from', 'author_name', 'user_id', 'body', 'sent_via', 'inbox_message_id', 'attachment_ids', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'attachment_ids' => 'array'];
    }

    /**
     * A ticket's thread for showing, with photo links (Sprint 26-0).
     *
     * @param  list<self>  $messages
     * @param  \Closure(list<string>): array<string, array{name: string, url: string, image: bool}>  $links
     * @return list<array<string, mixed>>
     */
    public static function present(array $messages, \Closure $links, bool $staff): array
    {
        $ids = array_values(array_unique(array_merge(...array_map(fn (self $m): array => $m->attachment_ids ?? [], $messages))));
        $found = $ids === [] ? [] : $links($ids);

        return array_map(fn (self $m): array => ['from' => $m->from, 'author' => $m->author_name, 'body' => $m->body, 'at' => $m->created_at->toIso8601String(),
            'photos' => array_values(array_filter(array_map(fn (string $id): ?array => isset($found[$id]) ? ['id' => $id] + $found[$id] : null, $m->attachment_ids ?? [])))]
            + ($staff ? ['via' => $m->sent_via] : []), $messages);
    }
}

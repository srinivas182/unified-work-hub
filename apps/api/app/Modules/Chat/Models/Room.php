<?php

declare(strict_types=1);

namespace App\Modules\Chat\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A chat: direct (two people) or a group chat. Visible only to its members,
 * enforced by row-level security.
 *
 * @property string $id
 * @property string $group_id
 * @property string $kind
 * @property string|null $name
 * @property string|null $direct_key
 * @property string $created_by
 * @property list<string> $members
 * @property list<string> $muted
 * @property Carbon|null $last_message_at
 * @property Carbon|null $created_at
 */
final class Room extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const MAX_MEMBERS = 250;

    protected $table = 'chat_rooms';

    protected $fillable = ['kind', 'name', 'direct_key', 'created_by', 'members', 'muted', 'last_message_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    /**
     * Postgres uuid[] <-> list of ids.
     *
     * @return Attribute<list<string>, list<string>>
     */
    protected function members(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes): array => self::parseArray((string) ($attributes['member_ids'] ?? '{}')),
            set: fn (array $ids): array => ['member_ids' => '{'.implode(',', array_values(array_unique($ids))).'}'],
        );
    }

    /**
     * People who muted this chat (they still get mentions).
     *
     * @return Attribute<list<string>, list<string>>
     */
    protected function muted(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes): array => self::parseArray((string) ($attributes['muted_ids'] ?? '{}')),
            set: fn (array $ids): array => ['muted_ids' => '{'.implode(',', array_values(array_unique($ids))).'}'],
        );
    }

    /** @return HasMany<ChatMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'room_id');
    }

    public function hasMember(string $userId): bool
    {
        return in_array($userId, $this->members, true);
    }

    /** @return list<string> */
    private static function parseArray(string $value): array
    {
        $inner = trim($value, '{}');

        return $inner === '' ? [] : array_values(array_map(static fn (string $v): string => trim($v, '"'), explode(',', $inner)));
    }
}

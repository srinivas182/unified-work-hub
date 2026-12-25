<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One "what's new" entry, shown in every workspace (Sprint 30C).
 *
 * @property string $id
 * @property string $title
 * @property string $body
 * @property Carbon $published_on
 * @property string|null $created_by
 * @property list<string> $feedback_ids
 * @property list<string> $thanks
 */
final class HqChangelog extends Model
{
    use HasUuids;

    protected $table = 'hq_changelog';

    /** @var array<string, mixed> */
    protected $attributes = ['feedback_ids' => '[]', 'thanks' => '[]'];

    protected $fillable = ['title', 'body', 'published_on', 'created_by', 'feedback_ids', 'thanks'];

    protected function casts(): array
    {
        return ['published_on' => 'date', 'feedback_ids' => 'array', 'thanks' => 'array'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return list<array{id: string, title: string, body: string, published_on: string}> */
    public static function recent(int $limit): array
    {
        return array_values(self::query()->orderByDesc('published_on')->orderByDesc('created_at')->limit($limit)->get()
            ->map(fn (self $c): array => ['id' => $c->id, 'title' => $c->title, 'body' => $c->body, 'published_on' => $c->published_on->toDateString(), 'thanks' => $c->thanks])->all());
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Something the website bot may say (Sprint 30E).
 *
 * @property string $id
 * @property string $question
 * @property string $answer
 */
final class HqWebsiteAnswer extends Model
{
    use HasUuids;

    protected $table = 'hq_website_answers';

    protected $fillable = ['question', 'answer'];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return list<array{id: string, question: string, answer: string}> */
    public static function feed(): array
    {
        return array_values(self::query()->orderBy('created_at')->limit(200)->get()
            ->map(fn (self $a): array => ['id' => substr($a->id, -8), 'question' => $a->question, 'answer' => $a->answer])->all());
    }
}

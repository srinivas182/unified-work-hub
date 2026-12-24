<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A question the website bot couldn't answer, emails and numbers taken out (Sprint 30E).
 *
 * @property string $id
 * @property string $fingerprint
 * @property string $question
 * @property int $times
 * @property Carbon $last_asked_at
 * @property string $status open|answered|ignored
 */
final class HqWebsiteQuestion extends Model
{
    use HasUuids;

    protected $table = 'hq_website_questions';

    protected $fillable = ['fingerprint', 'question', 'times', 'last_asked_at', 'status'];

    protected function casts(): array
    {
        return ['times' => 'integer', 'last_asked_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}

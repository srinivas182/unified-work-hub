<?php

declare(strict_types=1);

namespace App\Modules\Buddy\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The assistant's name, picture, tone and language for a group (company_id null) or one company (Sprint 47B).
 *
 * @property string $id
 * @property string|null $company_id
 * @property string $name
 * @property string $avatar
 * @property string $tone
 * @property string $language
 * @property bool $whatsapp
 */
final class BuddySetting extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const AVATARS = ['sparkles', 'bot', 'smile', 'sun', 'star', 'leaf', 'heart', 'rocket'];

    public const TONES = ['friendly', 'warm', 'brief', 'formal'];

    /** Languages it answers in. It always understands English. */
    public const LANGUAGES = ['en' => 'English', 'zu' => 'isiZulu', 'xh' => 'isiXhosa', 'af' => 'Afrikaans', 'st' => 'Sesotho', 'tn' => 'Setswana', 'nso' => 'Sepedi'];

    protected $table = 'buddy_settings';

    /** @var array<string, mixed> */
    protected $attributes = ['name' => 'Buddy', 'avatar' => 'sparkles', 'tone' => 'friendly', 'language' => 'en', 'whatsapp' => false];

    protected $fillable = ['company_id', 'name', 'avatar', 'tone', 'language', 'whatsapp'];

    protected function casts(): array
    {
        return ['whatsapp' => 'boolean'];
    }
}

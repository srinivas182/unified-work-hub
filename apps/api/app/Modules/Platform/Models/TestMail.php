<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An email the workspace would have sent to a made-up address (test servers only).
 *
 * @property string $id
 * @property string $group_id
 * @property list<string> $recipients
 * @property string $subject
 * @property string $body
 * @property Carbon|null $created_at
 */
final class TestMail extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'platform_test_mail';

    protected $fillable = ['recipients', 'subject', 'body'];

    protected function casts(): array
    {
        return ['recipients' => 'array'];
    }
}

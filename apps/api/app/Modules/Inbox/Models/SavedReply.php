<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A saved reply, shared in one company or (company_id null) the whole group.
 *
 * @property string $id
 * @property string|null $company_id
 * @property string $shortcut
 * @property string $title
 * @property string $body
 * @property int $times_used
 * @property string $created_by
 */
final class SavedReply extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inbox_saved_replies';

    protected $fillable = ['company_id', 'shortcut', 'title', 'body', 'times_used', 'created_by'];

    protected function casts(): array
    {
        return ['times_used' => 'integer'];
    }
}

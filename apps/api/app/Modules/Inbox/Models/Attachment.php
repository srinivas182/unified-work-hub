<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A file that came with an email. Stored privately; opened through a
 * short-lived signed link.
 *
 * @property string $id
 * @property string|null $company_id
 * @property string $message_id
 * @property string $name
 * @property string $mime
 * @property int $size
 * @property string $path
 * @property string|null $scan_status clean, infected, pending; null from before Sprint 54C
 * @property string|null $threat
 */
final class Attachment extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'inbox_attachments';

    protected $fillable = ['company_id', 'message_id', 'name', 'mime', 'size', 'path', 'scan_status', 'threat'];
}

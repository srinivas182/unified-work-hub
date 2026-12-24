<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Something that couldn't post to the books by itself (Sprint 32C).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $source_type invoice|payment|supplier_invoice
 * @property string $source_id
 * @property string $label
 * @property string $problem
 * @property int $tries
 * @property Carbon|null $resolved_at
 * @property Carbon $created_at
 */
final class PostingIssue extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'acc_posting_issues';

    protected $fillable = ['company_id', 'source_type', 'source_id', 'label', 'problem', 'tries', 'resolved_at'];

    protected function casts(): array
    {
        return ['tries' => 'integer', 'resolved_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}

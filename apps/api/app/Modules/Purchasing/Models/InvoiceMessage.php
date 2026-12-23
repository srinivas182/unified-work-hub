<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A message about a supplier invoice, between the company and the supplier.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $invoice_id
 * @property string $from
 * @property string $author_name
 * @property string|null $user_id
 * @property string $body
 * @property string|null $message_id
 * @property Carbon $created_at
 */
final class InvoiceMessage extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'purchasing_invoice_messages';

    protected bool $groupWideRows = true;

    protected $fillable = ['company_id', 'invoice_id', 'from', 'author_name', 'user_id', 'body', 'message_id', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}

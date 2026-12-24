<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A company's books (Sprint 32A).
 *
 * @property string|null $vat_category A|B|C (SARS VAT submission category)
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $template
 * @property int $year_end_month
 * @property string $currency
 * @property Carbon $starts_on
 * @property Carbon|null $lock_date
 * @property string $created_by
 * @property Carbon $created_at
 */
final class Book extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'acc_books';

    protected $fillable = ['company_id', 'template', 'year_end_month', 'currency', 'starts_on', 'lock_date', 'created_by', 'vat_category'];

    protected function casts(): array
    {
        return ['year_end_month' => 'integer', 'starts_on' => 'date', 'lock_date' => 'date'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}

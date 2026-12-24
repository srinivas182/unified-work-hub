<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One account in a company's chart (Sprint 32A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $code
 * @property string $name
 * @property string $type asset|liability|equity|income|expense
 * @property string $subtype
 * @property string|null $system_key
 * @property string|null $description
 * @property bool $intercompany
 * @property Carbon|null $archived_at
 */
final class Account extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const TYPES = ['asset', 'liability', 'equity', 'income', 'expense'];

    /** Subtypes by type: they decide where an account sits in the statements. */
    public const SUBTYPES = [
        'asset' => ['bank', 'receivable', 'current_asset', 'vat', 'stock', 'fixed_asset', 'non_current_asset'],
        'liability' => ['payable', 'current_liability', 'vat', 'payroll', 'non_current_liability'],
        'equity' => ['equity', 'retained_earnings'],
        'income' => ['sales', 'other_income'],
        'expense' => ['cost_of_sales', 'expense', 'other_expense'],
    ];

    protected $table = 'acc_accounts';

    protected $fillable = ['company_id', 'code', 'name', 'type', 'subtype', 'system_key', 'description', 'intercompany', 'archived_at'];

    protected function casts(): array
    {
        return ['intercompany' => 'boolean', 'archived_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** Assets and expenses grow with debits; the rest with credits. */
    public function debitNormal(): bool
    {
        return in_array($this->type, ['asset', 'expense'], true);
    }
}

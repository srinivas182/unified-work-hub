<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * How a customer pays us (Sprint 29C). Tokens are the provider's, encrypted;
 * we never hold a card or bank account number.
 *
 * @property string $group_id
 * @property string $method none|card|debit_order
 * @property string|null $provider
 * @property string|null $card_token
 * @property string|null $card_label
 * @property string|null $mandate_token
 * @property string|null $mandate_status
 * @property string|null $mandate_label
 * @property string $email
 * @property string $billing_name
 * @property string|null $vat_number
 * @property string|null $address
 */
final class BillingAccount extends Model
{
    public $incrementing = false;

    protected $table = 'hq_billing_accounts';

    protected $primaryKey = 'group_id';

    protected $keyType = 'string';

    protected $fillable = ['group_id', 'method', 'provider', 'card_token', 'card_label', 'mandate_token', 'mandate_status', 'mandate_label', 'email', 'billing_name', 'vat_number', 'address'];

    protected $hidden = ['card_token', 'mandate_token'];

    protected function casts(): array
    {
        return ['card_token' => 'encrypted', 'mandate_token' => 'encrypted'];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/** Netcash Pay Now: cards, instant EFT and retail payments (Sprint 56B). */
final class Netcash extends KeyProvider
{
    public function key(): string
    {
        return 'netcash';
    }

    public function category(): string
    {
        return 'payments';
    }

    public function definition(): array
    {
        return [
            'name' => 'Netcash',
            'summary' => 'Cards, instant EFT, Scan to Pay and retail payments through Netcash Pay Now.',
            'best_for' => 'Businesses that already bank with Netcash for debit orders or salaries',
            'mark' => ['initials' => 'NC', 'color' => '#0F72C5'],
            'steps' => [
                'Sign in to Netcash and open Account profile → NetConnector → Pay Now.',
                'Activate Pay Now and copy the Pay Now service key.',
                'Set the Notify URL to the address shown on this card after you connect (it confirms each payment to us), and the Accept and Decline URLs to your website.',
                'Paste the service key here.',
            ],
            'dashboard_url' => 'https://merchant.netcash.co.za',
            'fields' => [
                self::secret('service_key', 'Pay Now service key', 'Looks like 1a2b3c4d-1234-….', '^[0-9a-fA-F-]{36}$', 'The service key looks like 1a2b3c4d-1234-5678-9abc-123456789abc.'),
            ],
            'tip' => 'New Netcash Pay Now services start with a R100 card limit. Ask Netcash to raise it before sending larger invoices.',
        ];
    }

    public function check(array $values): CheckResult
    {
        // Netcash has no read-only key check for Pay Now; the format is checked and the first payment confirms it.
        return preg_match('/^[0-9a-fA-F-]{36}$/', $values['service_key'] ?? '') === 1
            ? CheckResult::ok('Saved. Netcash confirms the key with the first payment; set the Notify URL shown on this card in Netcash.')
            : CheckResult::failed('That doesn’t look like a Netcash service key.');
    }
}

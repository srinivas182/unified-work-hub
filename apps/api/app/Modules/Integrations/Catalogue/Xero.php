<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/**
 * Xero (Sprint 36A): the group's Xero app keys. With them connected here, each
 * company links its own Xero organisation in Accounting → Set-up → Sync, and
 * invoices and payments stay in step both ways.
 */
final class Xero extends KeyProvider
{
    public const TOKEN_URL = 'https://identity.xero.com/connect/token';

    public function key(): string
    {
        return 'xero';
    }

    public function category(): string
    {
        return 'accounting';
    }

    public function mode(array $values): string
    {
        return 'live';
    }

    public function definition(): array
    {
        return [
            'name' => 'Xero',
            'summary' => 'Invoices and payments kept in step with Xero, both ways, without capturing anything twice.',
            'best_for' => 'Companies that keep their books in Xero',
            'mark' => ['initials' => 'X', 'color' => '#13B5EA'],
            'steps' => [
                'Sign in at developer.xero.com and choose “New app” (web app).',
                'Add this redirect URI: your workspace address followed by /accounting/sync-return.',
                'Copy the client ID and generate a client secret, and paste them here.',
                'Then, in Accounting → Set-up → Sync, each company connects its own Xero organisation.',
            ],
            'dashboard_url' => 'https://developer.xero.com/app/manage',
            'fields' => [
                self::text('client_id', 'Client ID', '32 letters and numbers.', '^[A-Za-z0-9]{16,64}$', 'A client ID is letters and numbers.'),
                self::secret('client_secret', 'Client secret'),
            ],
            'tip' => 'Each company signs in to its own Xero organisation once. You can disconnect at any time; nothing already synced is lost.',
        ];
    }

    public function check(array $values): CheckResult
    {
        return $this->attempt(function () use ($values): CheckResult {
            // A web app can't use client credentials, so Xero answers "unauthorized_client" for good keys and "invalid_client" for wrong ones.
            $response = $this->http()->asForm()->withBasicAuth($values['client_id'], $values['client_secret'])->post(self::TOKEN_URL, ['grant_type' => 'client_credentials']);
            if ($response->json('error') === 'invalid_client' || $response->status() === 401) {
                return CheckResult::failed('Xero didn’t accept that client ID and secret. Copy them again from your Xero app.');
            }

            return $response->status() < 500
                ? CheckResult::ok('Xero accepted the keys. Now connect each company in Accounting → Set-up → Sync.')
                : CheckResult::failed('Xero answered with an error ('.$response->status().'). Try again shortly.');
        });
    }
}

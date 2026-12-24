<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/**
 * QuickBooks Online (Sprint 36B): the group's Intuit app keys. Each company
 * then signs in to its own QuickBooks company in Accounting → Set-up → Sync.
 */
final class QuickBooks extends KeyProvider
{
    public const TOKEN_URL = 'https://oauth.platform.intuit.com/oauth2/v1/tokens/bearer';

    public function key(): string
    {
        return 'quickbooks';
    }

    public function category(): string
    {
        return 'accounting';
    }

    public function definition(): array
    {
        return [
            'name' => 'QuickBooks Online',
            'summary' => 'Invoices and payments kept in step with QuickBooks, both ways, without capturing anything twice.',
            'best_for' => 'Companies that keep their books in QuickBooks',
            'mark' => ['initials' => 'QB', 'color' => '#2CA01C'],
            'steps' => [
                'Sign in at developer.intuit.com and create an app with the Accounting scope.',
                'Under Keys and credentials (production), add this redirect URI: your workspace address followed by /accounting/sync-return.',
                'Copy the client ID and client secret, and paste them here.',
                'Then, in Accounting → Set-up → Sync, each company connects its own QuickBooks company.',
            ],
            'dashboard_url' => 'https://developer.intuit.com/app/developer/dashboard',
            'fields' => [
                self::text('client_id', 'Client ID', 'Starts with AB.', '^[A-Za-z0-9]{20,80}$', 'A client ID is letters and numbers.'),
                self::secret('client_secret', 'Client secret'),
            ],
            'tip' => 'Each company signs in to its own QuickBooks company once. You can disconnect at any time; nothing already synced is lost.',
        ];
    }

    public function check(array $values): CheckResult
    {
        return $this->attempt(function () use ($values): CheckResult {
            // A refresh with a made-up token: Intuit says "invalid_client" for wrong keys and "invalid_grant" for good ones.
            $response = $this->http()->asForm()->acceptJson()->withBasicAuth($values['client_id'], $values['client_secret'])->post(self::TOKEN_URL, ['grant_type' => 'refresh_token', 'refresh_token' => 'check']);
            if ($response->json('error') === 'invalid_client' || $response->status() === 401) {
                return CheckResult::failed('QuickBooks didn’t accept that client ID and secret. Copy them again from your Intuit app.');
            }

            return $response->status() < 500
                ? CheckResult::ok('QuickBooks accepted the keys. Now connect each company in Accounting → Set-up → Sync.')
                : CheckResult::failed('QuickBooks answered with an error ('.$response->status().'). Try again shortly.');
        });
    }
}

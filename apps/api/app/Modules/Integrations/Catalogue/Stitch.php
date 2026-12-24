<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/**
 * Stitch (Sprint 33C): South African open banking. With the group's Stitch
 * keys connected here, each bank account in Accounting can be linked once
 * (the owner signs in to their bank through Stitch) and its transactions
 * come in by themselves.
 */
final class Stitch extends KeyProvider
{
    public const TOKEN_URL = 'https://secure.stitch.money/connect/token';

    public const AUTHORIZE_URL = 'https://secure.stitch.money/connect/authorize';

    public const GRAPHQL_URL = 'https://api.stitch.money/graphql';

    public function key(): string
    {
        return 'stitch';
    }

    public function category(): string
    {
        return 'banking';
    }

    public function definition(): array
    {
        return [
            'name' => 'Stitch',
            'summary' => 'Bank transactions come in by themselves from FNB, Absa, Standard Bank, Nedbank, Capitec and more. No more downloading statements.',
            'best_for' => 'Bank feeds into Accounting',
            'mark' => ['initials' => 'ST', 'color' => '#111827'],
            'steps' => [
                'Sign in to your Stitch dashboard (Stitch sets up your account first).',
                'Open your client’s settings and add this address as a redirect URL: your workspace address followed by /accounting/bank-feed.',
                'Copy the client ID and client secret, and paste them here.',
                'Then, in Accounting → Bank, choose “Connect a bank feed” on each account.',
            ],
            'dashboard_url' => 'https://dashboard.stitch.money',
            'fields' => [
                self::text('client_id', 'Client ID', 'Starts with test- or a long id.', '^[A-Za-z0-9._:-]{8,120}$', 'A client ID is letters, numbers and dashes.'),
                self::secret('client_secret', 'Client secret'),
                self::testOrLive(),
            ],
            'tip' => 'Each company signs in to its own bank once. Stitch only shares account details and transactions, and you can disconnect at any time.',
        ];
    }

    public function check(array $values): CheckResult
    {
        return $this->attempt(function () use ($values): CheckResult {
            $response = $this->http()->asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'client_credentials', 'client_id' => $values['client_id'], 'client_secret' => $values['client_secret'],
                'audience' => self::TOKEN_URL, 'scope' => 'client_paymentrequest',
            ]);
            if (in_array($response->status(), [400, 401, 403], true)) {
                return CheckResult::failed('Stitch didn’t accept that client ID and secret. Copy them again from your Stitch dashboard.');
            }

            return $response->successful() && is_string($response->json('access_token'))
                ? CheckResult::ok('Connected to Stitch. Now connect a bank feed on each bank account in Accounting.')
                : CheckResult::failed('Stitch answered with an error ('.$response->status().'). Try again shortly.');
        });
    }
}

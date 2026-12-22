<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/** Ozow: instant EFT straight from the client's bank app; the cheapest way to be paid. */
final class Ozow extends KeyProvider
{
    public function key(): string
    {
        return 'ozow';
    }

    public function category(): string
    {
        return 'payments';
    }

    public function definition(): array
    {
        return [
            'name' => 'Ozow',
            'summary' => 'Clients pay straight from their bank app. No card needed, and it costs you less.',
            'best_for' => 'Bank payments (instant EFT) next to a card option',
            'mark' => ['initials' => 'OZ', 'color' => '#1C3F94'],
            'steps' => [
                'Sign in to your Ozow merchant dashboard.',
                'Open your site’s settings.',
                'Copy the site code, API key and private key, and paste them here.',
            ],
            'dashboard_url' => 'https://dash.ozow.com',
            'fields' => [
                self::text('site_code', 'Site code', 'Letters and numbers, like ABC-ABC-001.', '^[A-Za-z0-9-]{4,30}$', 'Your site code is letters, numbers and dashes.'),
                self::secret('api_key', 'API key'),
                self::secret('private_key', 'Private key', 'Used to sign each payment.'),
                self::testOrLive(),
            ],
        ];
    }

    public function check(array $values): CheckResult
    {
        return $this->attempt(function () use ($values): CheckResult {
            $response = $this->http()->withHeaders(['ApiKey' => $values['api_key']])
                ->get('https://api.ozow.com/GetBanks', ['siteCode' => $values['site_code']]);
            if (in_array($response->status(), [401, 403], true)) {
                return CheckResult::failed('Ozow didn’t accept that site code and API key. Copy them again from your site’s settings.');
            }

            return $response->successful()
                ? CheckResult::ok('Connected to Ozow. Your private key is checked with the first payment.')
                : CheckResult::failed('Ozow answered with an error ('.$response->status().'). Try again shortly.');
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/** Peach Payments: cards, EFT, Apple Pay and more; strong for subscriptions. */
final class Peach extends KeyProvider
{
    public function key(): string
    {
        return 'peach';
    }

    public function category(): string
    {
        return 'payments';
    }

    public function definition(): array
    {
        return [
            'name' => 'Peach Payments',
            'summary' => 'Cards, instant EFT, Apple Pay and more, with daily payouts.',
            'best_for' => 'Growing businesses and monthly billing',
            'mark' => ['initials' => 'PP', 'color' => '#F15A29'],
            'steps' => [
                'Sign in to the Peach Payments dashboard.',
                'Open Checkout.',
                'Copy the entity ID, client ID, client secret and merchant ID, and paste them here.',
            ],
            'dashboard_url' => 'https://dashboard.peachpayments.com',
            'fields' => [
                self::text('entity_id', 'Entity ID', '32 letters and numbers.', '^[a-f0-9]{32}$', 'Your entity ID is 32 letters and numbers.'),
                self::text('client_id', 'Client ID', '', '^[A-Za-z0-9]{10,64}$', 'Your client ID is letters and numbers.'),
                self::secret('client_secret', 'Client secret'),
                self::text('merchant_id', 'Merchant ID', '', '^[A-Za-z0-9]{10,64}$', 'Your merchant ID is letters and numbers.'),
                self::choice('mode', 'Mode', [
                    ['value' => 'test', 'label' => 'Sandbox (no real money)'],
                    ['value' => 'live', 'label' => 'Live'],
                ], 'live'),
            ],
        ];
    }

    public function check(array $values): CheckResult
    {
        return $this->attempt(function () use ($values): CheckResult {
            $base = $this->mode($values) === 'test' ? 'https://sandbox-dashboard.peachpayments.com' : 'https://dashboard.peachpayments.com';
            $response = $this->http()->post($base.'/api/oauth/token', [
                'clientId' => $values['client_id'],
                'clientSecret' => $values['client_secret'],
                'merchantId' => $values['merchant_id'],
            ]);
            if (in_array($response->status(), [400, 401, 403], true) || ($response->successful() && ! is_string($response->json('access_token')))) {
                return CheckResult::failed('Peach Payments didn’t accept those details. Check them, and that sandbox or live matches.');
            }

            return $response->successful()
                ? CheckResult::ok('Connected to Peach Payments'.($this->mode($values) === 'test' ? ' sandbox.' : '.'))
                : CheckResult::failed('Peach Payments answered with an error ('.$response->status().'). Try again shortly.');
        });
    }
}

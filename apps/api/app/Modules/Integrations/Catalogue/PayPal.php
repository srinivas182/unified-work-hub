<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/** PayPal: for clients abroad who prefer PayPal (Sprint 56B). PayPal doesn't take rand, so it shows on invoices in currencies it supports. */
final class PayPal extends KeyProvider
{
    /** Currencies PayPal takes payments in (it does not take ZAR). */
    public const CURRENCIES = ['AUD', 'BRL', 'CAD', 'CNY', 'CZK', 'DKK', 'EUR', 'HKD', 'HUF', 'ILS', 'JPY', 'MYR', 'MXN', 'TWD', 'NZD', 'NOK', 'PHP', 'PLN', 'GBP', 'SGD', 'SEK', 'CHF', 'THB', 'USD'];

    public function key(): string
    {
        return 'paypal';
    }

    public function category(): string
    {
        return 'payments';
    }

    public function definition(): array
    {
        return [
            'name' => 'PayPal',
            'summary' => 'For clients abroad who pay with PayPal. Shows on invoices in dollars, euros, pounds and other currencies PayPal takes.',
            'best_for' => 'Businesses that invoice overseas clients in foreign currency',
            'mark' => ['initials' => 'PP', 'color' => '#003087'],
            'steps' => [
                'Sign in at developer.paypal.com with your PayPal business account.',
                'Open Apps & Credentials, choose Sandbox (to try it) or Live, and create an app.',
                'Copy the Client ID and Secret into the boxes below, and choose the same mode.',
            ],
            'dashboard_url' => 'https://developer.paypal.com/dashboard/applications',
            'fields' => [
                self::text('client_id', 'Client ID', '', '^[A-Za-z0-9_-]{20,}$', 'The Client ID is a long string of letters and numbers.'),
                self::secret('client_secret', 'Secret'),
                self::choice('mode', 'Mode', [
                    ['value' => 'test', 'label' => 'Sandbox (no real money)'],
                    ['value' => 'live', 'label' => 'Live'],
                ], 'live', 'Sandbox keys only work in sandbox mode.'),
            ],
            'tip' => 'PayPal doesn’t take rand. For rand invoices, connect Paystack, Payfast, Yoco or Ozow as well.',
        ];
    }

    public static function base(string $mode): string
    {
        return $mode === 'test' ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
    }

    public function check(array $values): CheckResult
    {
        return $this->attempt(function () use ($values): CheckResult {
            $response = $this->http()->asForm()->withBasicAuth($values['client_id'], $values['client_secret'])
                ->post(self::base($this->mode($values)).'/v1/oauth2/token', ['grant_type' => 'client_credentials']);
            if (in_array($response->status(), [400, 401, 403], true) || ($response->successful() && ! is_string($response->json('access_token')))) {
                return CheckResult::failed('PayPal didn’t accept that Client ID and Secret. Check them, and that sandbox or live matches.');
            }

            return $response->successful()
                ? CheckResult::ok('Connected to PayPal'.($this->mode($values) === 'test' ? ' sandbox.' : '.'))
                : CheckResult::failed('PayPal answered with an error ('.$response->status().'). Try again shortly.');
        });
    }
}

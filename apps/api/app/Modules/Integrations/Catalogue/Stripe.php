<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/** Stripe: cards, Apple Pay and Google Pay, for clients anywhere (Sprint 56B). */
final class Stripe extends KeyProvider
{
    public function key(): string
    {
        return 'stripe';
    }

    public function category(): string
    {
        return 'payments';
    }

    public function definition(): array
    {
        return [
            'name' => 'Stripe',
            'summary' => 'Cards, Apple Pay and Google Pay, for clients in South Africa and abroad.',
            'best_for' => 'Businesses with clients overseas, or that already have a Stripe account',
            'mark' => ['initials' => 'ST', 'color' => '#635BFF'],
            'steps' => [
                'Sign in to your Stripe dashboard. Switch on Test mode if you want to try it first.',
                'Open Developers, then API keys, and copy the secret key (or create a restricted key that can write Checkout Sessions).',
                'Paste it here. Stripe checks each payment when the client comes back, so there is nothing else to set up.',
                'Optional: under Developers → Webhooks, add the address shown after you connect and paste its signing secret, so late payments are confirmed too.',
            ],
            'dashboard_url' => 'https://dashboard.stripe.com/apikeys',
            'fields' => [
                self::secret('secret_key', 'Secret key', 'Starts with sk_live_ or rk_live_ (sk_test_ or rk_test_ in test mode).', '^(sk|rk)_(live|test)_[A-Za-z0-9]{10,}$', 'A Stripe key starts with sk_live_, rk_live_, sk_test_ or rk_test_.', 'sk_live_…'),
                ['key' => 'webhook_secret', 'label' => 'Webhook signing secret (optional)', 'kind' => 'secret', 'required' => false, 'help' => 'Starts with whsec_.', 'pattern' => '^whsec_[A-Za-z0-9]{10,}$', 'pattern_hint' => 'A Stripe signing secret starts with whsec_.'],
            ],
            'tip' => 'Stripe can take rand and other currencies. Check that your Stripe account can pay out to your South African bank.',
        ];
    }

    public function mode(array $values): string
    {
        return str_contains($values['secret_key'] ?? '', '_test_') ? 'test' : 'live';
    }

    public function check(array $values): CheckResult
    {
        return $this->attempt(function () use ($values): CheckResult {
            $response = $this->http()->withToken($values['secret_key'])->get('https://api.stripe.com/v1/checkout/sessions', ['limit' => 1]);
            if (in_array($response->status(), [401, 403], true)) {
                return CheckResult::failed('Stripe didn’t accept that key, or it can’t read Checkout Sessions. Copy the secret key again.');
            }

            return $response->successful()
                ? CheckResult::ok('Connected to Stripe'.($this->mode($values) === 'test' ? ' in test mode.' : '.'))
                : CheckResult::failed('Stripe answered with an error ('.$response->status().'). Try again shortly.');
        });
    }
}

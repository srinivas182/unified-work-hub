<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/** Paystack: cards, pay-by-bank and more; also Nigeria, Ghana and Kenya. */
final class Paystack extends KeyProvider
{
    public function key(): string
    {
        return 'paystack';
    }

    public function category(): string
    {
        return 'payments';
    }

    public function definition(): array
    {
        return [
            'name' => 'Paystack',
            'summary' => 'Cards, pay-by-bank and more. Money lands in your bank automatically.',
            'best_for' => 'Most businesses, and groups growing into the rest of Africa',
            'mark' => ['initials' => 'PS', 'color' => '#0BA4DB'],
            'steps' => [
                'Sign in to your Paystack dashboard.',
                'Open Settings, then API Keys & Webhooks.',
                'Copy the secret key and the public key, and paste them here.',
            ],
            'dashboard_url' => 'https://dashboard.paystack.com/#/settings/developers',
            'fields' => [
                self::secret('secret_key', 'Secret key', 'Starts with sk_live_ (or sk_test_ for trying it out).', '^sk_(live|test)_[A-Za-z0-9]{10,}$', 'A Paystack secret key starts with sk_live_ or sk_test_.', 'sk_live_…'),
                self::text('public_key', 'Public key', 'Starts with pk_live_ (or pk_test_).', '^pk_(live|test)_[A-Za-z0-9]{10,}$', 'A Paystack public key starts with pk_live_ or pk_test_.', 'pk_live_…'),
            ],
        ];
    }

    public function mode(array $values): string
    {
        return str_starts_with($values['secret_key'] ?? '', 'sk_test_') ? 'test' : 'live';
    }

    public function problems(array $values): array
    {
        $problems = parent::problems($values);
        $secret = $values['secret_key'] ?? '';
        $public = $values['public_key'] ?? '';
        if ($problems === [] && str_contains($secret, '_test_') !== str_contains($public, '_test_')) {
            $problems['public_key'] = 'Use both test keys or both live keys.';
        }

        return $problems;
    }

    public function check(array $values): CheckResult
    {
        return $this->attempt(function () use ($values): CheckResult {
            $response = $this->http()->withToken($values['secret_key'])->get('https://api.paystack.co/balance');
            if ($response->status() === 401) {
                return CheckResult::failed('Paystack didn’t accept that secret key. Copy it again from API Keys & Webhooks.');
            }

            return $response->successful()
                ? CheckResult::ok('Connected to Paystack'.($this->mode($values) === 'test' ? ' in test mode.' : '.'))
                : CheckResult::failed('Paystack answered with an error ('.$response->status().'). Try again shortly.');
        });
    }
}

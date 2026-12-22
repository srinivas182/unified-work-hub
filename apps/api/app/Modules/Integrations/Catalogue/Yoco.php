<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/** Yoco: card payments online, for businesses that also use a Yoco card machine. */
final class Yoco extends KeyProvider
{
    public function key(): string
    {
        return 'yoco';
    }

    public function category(): string
    {
        return 'payments';
    }

    public function definition(): array
    {
        return [
            'name' => 'Yoco',
            'summary' => 'Card payments online, in the same place as your Yoco card machine.',
            'best_for' => 'Businesses that already use a Yoco card machine',
            'mark' => ['initials' => 'YO', 'color' => '#00A9E0'],
            'steps' => [
                'Open the Yoco app or business portal.',
                'Go to Sales, then Payment Gateway.',
                'Copy the secret key and paste it here.',
            ],
            'dashboard_url' => null,
            'fields' => [
                self::secret('secret_key', 'Secret key', 'Starts with sk_live_ (or sk_test_ for trying it out).', '^sk_(live|test)_[A-Za-z0-9]{10,}$', 'A Yoco secret key starts with sk_live_ or sk_test_.', 'sk_live_…'),
            ],
            'tip' => 'Yoco takes cards only. Add Ozow if clients want to pay from their bank.',
        ];
    }

    public function mode(array $values): string
    {
        return str_starts_with($values['secret_key'] ?? '', 'sk_test_') ? 'test' : 'live';
    }

    public function check(array $values): CheckResult
    {
        return $this->attempt(function () use ($values): CheckResult {
            $response = $this->http()->withToken($values['secret_key'])->get('https://payments.yoco.com/api/webhooks');
            if (in_array($response->status(), [401, 403], true)) {
                return CheckResult::failed('Yoco didn’t accept that secret key. Copy it again from Sales, then Payment Gateway.');
            }

            return $response->successful()
                ? CheckResult::ok('Connected to Yoco'.($this->mode($values) === 'test' ? ' in test mode.' : '.'))
                : CheckResult::failed('Yoco answered with an error ('.$response->status().'). Try again shortly.');
        });
    }
}

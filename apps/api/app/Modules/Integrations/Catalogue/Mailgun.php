<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/** Mailgun: an email service for sending from your own domain. */
final class Mailgun extends KeyProvider
{
    public function key(): string
    {
        return 'mailgun';
    }

    public function category(): string
    {
        return 'email_out';
    }

    public function definition(): array
    {
        return [
            'name' => 'Mailgun',
            'summary' => 'Send from your own domain through Mailgun, with delivery tracking in Mailgun.',
            'best_for' => 'Teams that already use Mailgun',
            'mark' => ['initials' => 'MG', 'color' => '#C02126'],
            'steps' => [
                'Sign in to Mailgun.',
                'Copy your sending domain and an API key (Settings, then API keys).',
                'Choose the region your account is in, and paste here.',
            ],
            'dashboard_url' => 'https://app.mailgun.com',
            'fields' => [
                self::secret('api_key', 'API key'),
                self::text('domain', 'Sending domain', '', '^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$', 'Enter a domain, like mg.yourcompany.co.za.', 'mg.yourcompany.co.za'),
                self::choice('region', 'Region', [['value' => 'us', 'label' => 'US'], ['value' => 'eu', 'label' => 'EU']], 'us'),
                self::text('from_address', 'Send from', '', '^[^@\s]+@[^@\s]+\.[^@\s]+$', 'Enter an email address.', 'accounts@yourcompany.co.za'),
                self::text('from_name', 'Name clients see', 'Leave empty to use the company name.', null, null, '', false),
            ],
        ];
    }

    public static function endpoint(string $region): string
    {
        return $region === 'eu' ? 'api.eu.mailgun.net' : 'api.mailgun.net';
    }

    public function check(array $values): CheckResult
    {
        return $this->attempt(function () use ($values): CheckResult {
            $response = $this->http()->withBasicAuth('api', $values['api_key'])
                ->get('https://'.self::endpoint($values['region']).'/v3/domains/'.rawurlencode($values['domain']));
            if (in_array($response->status(), [401, 403], true)) {
                return CheckResult::failed('Mailgun didn’t accept that API key. Check the key and the region.');
            }
            if ($response->status() === 404) {
                return CheckResult::failed('Mailgun doesn’t know '.$values['domain'].'. Check the sending domain and the region.');
            }

            return $response->successful()
                ? CheckResult::ok('Connected to Mailgun for '.$values['domain'].'.')
                : CheckResult::failed('Mailgun answered with an error ('.$response->status().'). Try again shortly.');
        });
    }
}

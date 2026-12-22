<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/** Postmark: an email service known for emails that land in the inbox. */
final class Postmark extends KeyProvider
{
    public function key(): string
    {
        return 'postmark';
    }

    public function category(): string
    {
        return 'email_out';
    }

    public function definition(): array
    {
        return [
            'name' => 'Postmark',
            'summary' => 'An email service known for getting quotes and invoices into the inbox, not spam.',
            'best_for' => 'Lots of invoices and reminders that must arrive',
            'mark' => ['initials' => 'PM', 'color' => '#FFCC00'],
            'steps' => [
                'Sign in to Postmark and open your server.',
                'Open API Tokens and copy the server token.',
                'Make sure your sending address or domain is verified in Postmark, then paste here.',
            ],
            'dashboard_url' => 'https://account.postmarkapp.com/servers',
            'fields' => [
                self::secret('token', 'Server token', '', '^[a-f0-9-]{36}$', 'A Postmark server token looks like 1a2b3c4d-….'),
                self::text('from_address', 'Send from', 'An address on a domain you verified in Postmark.', '^[^@\s]+@[^@\s]+\.[^@\s]+$', 'Enter an email address.', 'accounts@yourcompany.co.za'),
                self::text('from_name', 'Name clients see', 'Leave empty to use the company name.', null, null, '', false),
            ],
        ];
    }

    public function check(array $values): CheckResult
    {
        return $this->attempt(function () use ($values): CheckResult {
            $response = $this->http()->withHeaders(['X-Postmark-Server-Token' => $values['token']])->get('https://api.postmarkapp.com/server');
            if (in_array($response->status(), [401, 403, 422], true)) {
                return CheckResult::failed('Postmark didn’t accept that server token. Copy it again from API Tokens.');
            }

            return $response->successful()
                ? CheckResult::ok('Connected to Postmark server “'.(string) $response->json('Name', 'your server').'”.')
                : CheckResult::failed('Postmark answered with an error ('.$response->status().'). Try again shortly.');
        });
    }
}

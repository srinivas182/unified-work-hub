<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/**
 * SimplePay (Sprint 38D, ADR-0108): for companies that run payroll in
 * SimplePay, each finalised pay run comes into the books as one journal.
 */
final class SimplePay extends KeyProvider
{
    public const BASE = 'https://api.payroll.simplepay.cloud/v1';

    public function key(): string
    {
        return 'simplepay';
    }

    public function category(): string
    {
        return 'accounting';
    }

    public function definition(): array
    {
        return [
            'name' => 'SimplePay',
            'summary' => 'Each pay run you finish in SimplePay comes into your books here as one journal, with nothing typed twice.',
            'best_for' => 'Companies that run payroll in SimplePay',
            'mark' => ['initials' => 'SP', 'color' => '#6D28D9'],
            'steps' => [
                'In SimplePay, open Settings → Users and add an API user. SimplePay shows its API key once.',
                'Paste the key here.',
                'Then, in Accounting → Set-up → Payroll journals, choose the SimplePay company and bring in your pay runs.',
            ],
            'dashboard_url' => 'https://www.simplepay.co.za/help/setup/managing-users/add-api-user/',
            'fields' => [
                self::secret('api_key', 'API key', 'From the API user you added in SimplePay.', '^[A-Za-z0-9_-]{16,128}$', 'That doesn’t look like a SimplePay API key.'),
            ],
            'tip' => 'Read-only: we only read pay runs and their accounting lines. Nothing is changed in SimplePay.',
        ];
    }

    public function check(array $values): CheckResult
    {
        return $this->attempt(function () use ($values): CheckResult {
            $response = $this->http()->withHeaders(['Authorization' => $values['api_key']])->acceptJson()->get(self::BASE.'/clients/');
            if ($response->status() === 401 || $response->status() === 403) {
                return CheckResult::failed('SimplePay didn’t accept that key. Copy it again from the API user in SimplePay.');
            }
            if (! $response->successful()) {
                return CheckResult::failed('SimplePay answered with an error ('.$response->status().'). Try again shortly.');
            }
            $names = array_values(array_filter(array_map(static fn ($c): ?string => is_array($c) ? ($c['client']['name'] ?? null) : null, (array) $response->json())));

            return CheckResult::ok('Connected to SimplePay'.($names !== [] ? ': '.implode(', ', array_slice($names, 0, 3)).(count($names) > 3 ? ' and more' : '') : '').'.');
        });
    }
}

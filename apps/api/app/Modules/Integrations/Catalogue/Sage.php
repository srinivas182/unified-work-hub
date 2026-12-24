<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/**
 * Sage Business Cloud Accounting, South Africa (Sprint 36B): the group's Sage
 * API key. Each company then signs in with a Sage user in Accounting → Set-up → Sync.
 */
final class Sage extends KeyProvider
{
    public function key(): string
    {
        return 'sage';
    }

    public function category(): string
    {
        return 'accounting';
    }

    public function definition(): array
    {
        return [
            'name' => 'Sage Business Cloud Accounting',
            'summary' => 'Invoices and payments kept in step with Sage (South Africa), both ways, without capturing anything twice.',
            'best_for' => 'Companies that keep their books in Sage',
            'mark' => ['initials' => 'S', 'color' => '#00A63E'],
            'steps' => [
                'Request an API key from Sage on its developer page (sage.com/en-za → Accounting → Developer API).',
                'Paste the key here.',
                'Then, in Accounting → Set-up → Sync, each company signs in with a Sage user. A user just for the sync is best.',
            ],
            'dashboard_url' => 'https://www.sage.com/en-za/sage-business-cloud/accounting/developer-api/',
            'fields' => [
                self::text('api_key', 'API key', '36 letters, numbers and dashes, in five groups.', '^\{?[A-Fa-f0-9-]{36}\}?$', 'An API key is 36 letters, numbers and dashes.'),
            ],
            'tip' => 'Sage checks the key the first time a company signs in.',
        ];
    }

    public function check(array $values): CheckResult
    {
        // Sage needs a user's email address and password as well as the key, so the key is checked when a company connects.
        return CheckResult::ok('Saved. Now connect each company in Accounting → Set-up → Sync.');
    }
}

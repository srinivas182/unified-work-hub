<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;

/** iKhokha iK Pay: card payment links from the iKhokha account a business already uses (Sprint 56B). */
final class IKhokha extends KeyProvider
{
    public const BASE = 'https://api.ikhokha.com';

    public function key(): string
    {
        return 'ikhokha';
    }

    public function category(): string
    {
        return 'payments';
    }

    public function definition(): array
    {
        return [
            'name' => 'iKhokha',
            'summary' => 'Card payments online through your iKhokha account.',
            'best_for' => 'Businesses that already use an iKhokha card machine',
            'mark' => ['initials' => 'iK', 'color' => '#00A79D'],
            'steps' => [
                'Sign in to your iK Dashboard and open iK Pay API (ask iKhokha to switch it on if you don’t see it).',
                'Copy the Application ID, the Application key (secret) and your Entity ID.',
                'Paste them here, and choose test or live.',
            ],
            'dashboard_url' => 'https://dashboard.ikhokha.com',
            'fields' => [
                self::text('app_id', 'Application ID', '', '^[A-Za-z0-9_-]{6,80}$', 'The Application ID is letters and numbers.'),
                self::secret('app_secret', 'Application key (secret)'),
                self::text('entity_id', 'Entity ID', '', '^[A-Za-z0-9_-]{4,80}$', 'The Entity ID is letters and numbers.'),
                self::testOrLive(),
            ],
        ];
    }

    /** IK-SIGN: HMAC-SHA256 of the path (with its query) and the JSON body, with the application key. */
    public static function sign(string $pathWithQuery, string $body, string $secret): string
    {
        return hash_hmac('sha256', $pathWithQuery.$body, $secret);
    }

    public function check(array $values): CheckResult
    {
        return $this->attempt(function () use ($values): CheckResult {
            $path = '/public-api/v1/api/payments/history?'.http_build_query(['startDate' => now()->subDay()->toDateString(), 'endDate' => now()->toDateString()]);
            $response = $this->http()->withHeaders(['IK-APPID' => $values['app_id'], 'IK-SIGN' => self::sign($path, '', $values['app_secret'])])->get(self::BASE.$path);
            if (in_array($response->status(), [401, 403], true)) {
                return CheckResult::failed('iKhokha didn’t accept that Application ID and key. Copy them again from the iK Dashboard.');
            }

            return $response->successful()
                ? CheckResult::ok('Connected to iKhokha.')
                : CheckResult::failed('iKhokha answered with an error ('.$response->status().'). Try again shortly.');
        });
    }
}

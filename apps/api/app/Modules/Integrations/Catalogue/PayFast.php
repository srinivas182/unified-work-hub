<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;
use Illuminate\Support\Carbon;

/** Payfast: the most payment methods (cards, EFT, SnapScan, Zapper and more). */
final class PayFast extends KeyProvider
{
    public function key(): string
    {
        return 'payfast';
    }

    public function category(): string
    {
        return 'payments';
    }

    public function definition(): array
    {
        return [
            'name' => 'Payfast',
            'summary' => 'Lets clients pay the way they like: cards, instant EFT, QR apps and more.',
            'best_for' => 'Clients who like choice; the most payment methods',
            'mark' => ['initials' => 'PF', 'color' => '#E2231A'],
            'steps' => [
                'Sign in to your Payfast account.',
                'Open Settings, then Developer settings.',
                'Copy your merchant ID and merchant key. Set a passphrase there if you don’t have one, and paste all three here.',
            ],
            'dashboard_url' => 'https://payfast.io',
            'fields' => [
                self::text('merchant_id', 'Merchant ID', 'A number, like 10012345.', '^\d{5,12}$', 'Your merchant ID is a number.', '10012345'),
                self::secret('merchant_key', 'Merchant key', '', '^[a-z0-9]{8,20}$', 'Your merchant key is letters and numbers.'),
                self::secret('passphrase', 'Passphrase', 'The passphrase you set in Developer settings.'),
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
            $headers = [
                'merchant-id' => $values['merchant_id'],
                'version' => 'v1',
                'timestamp' => Carbon::now('Africa/Johannesburg')->format('Y-m-d\TH:i:sP'),
            ];
            $headers['signature'] = self::signature($headers, $values['passphrase']);
            $url = 'https://api.payfast.co.za/ping'.($this->mode($values) === 'test' ? '?testing=true' : '');
            $response = $this->http()->withHeaders($headers)->get($url);
            if (in_array($response->status(), [400, 401, 403], true)) {
                return CheckResult::failed('Payfast didn’t accept those details. Check the merchant ID, merchant key and passphrase, and that sandbox or live matches your account.');
            }

            return $response->successful()
                ? CheckResult::ok('Connected to Payfast'.($this->mode($values) === 'test' ? ' sandbox.' : '.'))
                : CheckResult::failed('Payfast answered with an error ('.$response->status().'). Try again shortly.');
        });
    }

    /**
     * Payfast API signature: every header and the passphrase, sorted by
     * name, URL-encoded and MD5-hashed.
     *
     * @param  array<string, string>  $values
     */
    public static function signature(array $values, string $passphrase): string
    {
        $values['passphrase'] = $passphrase;
        ksort($values);
        $pairs = [];
        foreach ($values as $key => $value) {
            $pairs[] = $key.'='.urlencode(trim($value));
        }

        return md5(implode('&', $pairs));
    }

    /**
     * Payfast checkout and notification (ITN) signature: the fields in the
     * order sent, blanks left out, URL-encoded with spaces as "+", the
     * passphrase added last, MD5-hashed (Payfast's protocol).
     *
     * @param  array<string, string>  $fields
     */
    public static function formSignature(array $fields, ?string $passphrase): string
    {
        $pairs = [];
        foreach ($fields as $key => $value) {
            if ($key !== 'signature' && trim($value) !== '') {
                $pairs[] = $key.'='.urlencode(trim($value));
            }
        }
        if ($passphrase !== null && $passphrase !== '') {
            $pairs[] = 'passphrase='.urlencode(trim($passphrase));
        }

        return md5(implode('&', $pairs));
    }
}

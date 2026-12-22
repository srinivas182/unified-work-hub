<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services;

use App\Modules\Integrations\Catalogue\Mailgun;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Integrations\Models\Connection;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\MailManager;

/**
 * Builds the mailer a company sends with: its own mail server or email
 * service when it connected one, otherwise the platform's default.
 */
final readonly class CompanyMailer implements CompanyMail
{
    public function __construct(private ConnectionDirectory $directory, private MailFactory $mail) {}

    public function mailer(?string $companyId): Mailer
    {
        $connection = $this->directory->firstIn($companyId, 'email_out');

        // Tests swap in a fake mailer, which has no build(); it records instead.
        return $connection !== null && $this->mail instanceof MailManager ? $this->mail->build(self::config($connection)) : $this->mail->mailer();
    }

    public function from(?string $companyId): ?array
    {
        $connection = $this->directory->firstIn($companyId, 'email_out');
        $address = $connection?->settings['from_address'] ?? null;
        if (! is_string($address) || $address === '') {
            return null;
        }
        $name = $connection->settings['from_name'] ?? null;

        return ['address' => $address, 'name' => is_string($name) && $name !== '' ? $name : null];
    }

    /** @return array<string, mixed> */
    public static function config(Connection $connection): array
    {
        $c = $connection->credentials;

        return match ($connection->provider) {
            'smtp' => [
                'transport' => 'smtp',
                'scheme' => ($c['encryption'] ?? '') === 'ssl' ? 'smtps' : 'smtp',
                'host' => $c['host'] ?? '',
                'port' => (int) ($c['port'] ?? 587),
                'username' => $c['username'] ?? null,
                'password' => $c['password'] ?? null,
                'auto_tls' => ($c['encryption'] ?? '') !== 'none',
                'timeout' => 20,
            ],
            'postmark' => ['transport' => 'postmark', 'token' => $c['token'] ?? ''],
            'mailgun' => ['transport' => 'mailgun', 'secret' => $c['api_key'] ?? '', 'domain' => $c['domain'] ?? '', 'endpoint' => Mailgun::endpoint($c['region'] ?? 'us')],
            default => throw new \LogicException("Not a sending provider: {$connection->provider}"),
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;
use App\Support\Mail\SmtpServer;
use App\Support\Security\PublicHost;

/**
 * Your own mail server, or any email service that offers SMTP (Amazon SES,
 * Brevo, Resend, Gmail with an app password, your website host).
 */
final class Smtp extends KeyProvider
{
    public const PORTS = [25, 465, 587, 2525];

    public function __construct(private readonly SmtpServer $smtp) {}

    public function key(): string
    {
        return 'smtp';
    }

    public function category(): string
    {
        return 'email_out';
    }

    public function definition(): array
    {
        return [
            'name' => 'Your mail server (SMTP)',
            'summary' => 'Send quotes, invoices and reminders from your own address, through your mail server or email service.',
            'best_for' => 'Your website host, Amazon SES, Brevo, Resend or Gmail',
            'mark' => ['initials' => '@', 'color' => '#475569'],
            'steps' => [
                'Pick your email service below, or choose “Other”.',
                'Find the SMTP details in your email service’s settings (your website host usually lists them under Email accounts).',
                'Paste them here and test. We send a test email to you before switching over.',
            ],
            'dashboard_url' => null,
            'presets' => [
                ['value' => 'host', 'label' => 'My website host (cPanel and most SA hosts)', 'host' => 'mail.yourcompany.co.za', 'port' => '465', 'encryption' => 'ssl', 'note' => 'Use mail. and your own domain. The username is the full email address.'],
                ['value' => 'ses', 'label' => 'Amazon SES', 'host' => 'email-smtp.af-south-1.amazonaws.com', 'port' => '587', 'encryption' => 'tls', 'note' => 'Change af-south-1 if your SES region is different. Use SMTP credentials from SES, not your AWS password.'],
                ['value' => 'brevo', 'label' => 'Brevo', 'host' => 'smtp-relay.brevo.com', 'port' => '587', 'encryption' => 'tls', 'note' => 'Use the SMTP login and key from Brevo’s SMTP & API page.'],
                ['value' => 'resend', 'label' => 'Resend', 'host' => 'smtp.resend.com', 'port' => '465', 'encryption' => 'ssl', 'username' => 'resend', 'note' => 'The username is resend and the password is your Resend API key.'],
                ['value' => 'gmail', 'label' => 'Gmail or Google Workspace', 'host' => 'smtp.gmail.com', 'port' => '465', 'encryption' => 'ssl', 'note' => 'Use an app password from your Google account’s security page, not your normal password.'],
                ['value' => 'other', 'label' => 'Other', 'host' => '', 'port' => '587', 'encryption' => 'tls'],
            ],
            'fields' => [
                self::text('host', 'Server', '', null, null, 'mail.yourcompany.co.za'),
                self::choice('port', 'Port', [
                    ['value' => '465', 'label' => '465'], ['value' => '587', 'label' => '587'],
                    ['value' => '2525', 'label' => '2525'], ['value' => '25', 'label' => '25'],
                ], '587'),
                self::choice('encryption', 'Security', [
                    ['value' => 'ssl', 'label' => 'SSL'], ['value' => 'tls', 'label' => 'TLS (STARTTLS)'], ['value' => 'none', 'label' => 'None (not recommended)'],
                ], 'tls'),
                self::text('username', 'Username', 'Usually your full email address.'),
                self::secret('password', 'Password'),
                self::text('from_address', 'Send from', 'The address clients see.', '^[^@\s]+@[^@\s]+\.[^@\s]+$', 'Enter an email address.', 'accounts@yourcompany.co.za'),
                self::text('from_name', 'Name clients see', 'Leave empty to use the company name.', null, null, '', false),
            ],
        ];
    }

    public function problems(array $values): array
    {
        $problems = parent::problems($values);
        if (! isset($problems['host']) && ! isset($problems['port'])) {
            $hostProblem = PublicHost::problem($values['host'] ?? '', (int) ($values['port'] ?? 0), self::PORTS);
            if ($hostProblem !== null) {
                $problems['host'] = $hostProblem;
            }
        }

        return $problems;
    }

    public function check(array $values): CheckResult
    {
        $problem = $this->smtp->problem($values['host'], (int) $values['port'], $values['encryption'], $values['username'], $values['password']);

        return $problem === null ? CheckResult::ok('Signed in to '.$values['host'].'.') : CheckResult::failed($problem);
    }
}

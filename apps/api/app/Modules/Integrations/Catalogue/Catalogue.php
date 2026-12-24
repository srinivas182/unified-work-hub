<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

/**
 * Everything a company can connect, grouped the way owners think about it.
 * Providers connected with keys live in this module ({@see KeyProvider});
 * mailboxes, WhatsApp numbers and calendars are owned by their modules and
 * reported through IntegrationSource; accounting arrives in Sprint 36.
 */
final readonly class Catalogue
{
    public const CATEGORIES = [
        'email_in' => ['name' => 'Receive email', 'summary' => 'Bring your email into the shared inbox.'],
        'email_out' => ['name' => 'Send email', 'summary' => 'Send quotes, invoices and reminders from your own address.'],
        'whatsapp' => ['name' => 'WhatsApp', 'summary' => 'Chat with clients on WhatsApp from the inbox.'],
        'payments' => ['name' => 'Get paid online', 'summary' => 'Add a pay button to quotes, invoices and WhatsApp messages.'],
        'banking' => ['name' => 'Bank feeds', 'summary' => 'Bank transactions come into Accounting by themselves.'],
        'calendar' => ['name' => 'Calendars', 'summary' => 'See your Outlook or Google calendar next to your jobs.'],
        'accounting' => ['name' => 'Accounting', 'summary' => 'Keep your accounting tool in step (coming later).'],
    ];

    /** @var array<string, KeyProvider> */
    private array $keyed;

    public function __construct(Paystack $paystack, PayFast $payfast, Ozow $ozow, Yoco $yoco, Peach $peach, Smtp $smtp, Postmark $postmark, Mailgun $mailgun, Stitch $stitch)
    {
        $keyed = [];
        foreach ([$paystack, $payfast, $ozow, $yoco, $peach, $smtp, $postmark, $mailgun, $stitch] as $provider) {
            $keyed[$provider->key()] = $provider;
        }
        $this->keyed = $keyed;
    }

    public function keyed(string $key): ?KeyProvider
    {
        return $this->keyed[$key] ?? null;
    }

    /** @return array<string, KeyProvider> */
    public function allKeyed(): array
    {
        return $this->keyed;
    }

    /**
     * Entries owned by other modules, or coming later.
     *
     * @return list<array<string, mixed>>
     */
    public function others(): array
    {
        $mailServer = [
            ['value' => 'host', 'label' => 'My website host (cPanel and most SA hosts)', 'imap_host' => 'mail.yourcompany.co.za', 'imap_port' => '993', 'smtp_host' => 'mail.yourcompany.co.za', 'smtp_port' => '465', 'note' => 'Use mail. and your own domain.'],
            ['value' => 'gmail', 'label' => 'Gmail', 'imap_host' => 'imap.gmail.com', 'imap_port' => '993', 'smtp_host' => 'smtp.gmail.com', 'smtp_port' => '465', 'note' => 'Use an app password from your Google account’s security page. For Google Workspace, “Google” above is easier.'],
            ['value' => 'yahoo', 'label' => 'Yahoo Mail', 'imap_host' => 'imap.mail.yahoo.com', 'imap_port' => '993', 'smtp_host' => 'smtp.mail.yahoo.com', 'smtp_port' => '465', 'note' => 'Use an app password from your Yahoo account security page.'],
            ['value' => 'other', 'label' => 'Other', 'imap_host' => '', 'imap_port' => '993', 'smtp_host' => '', 'smtp_port' => '465'],
        ];

        return [
            [
                'key' => 'microsoft_mail', 'category' => 'email_in', 'source' => 'inbox', 'connect' => 'oauth',
                'name' => 'Microsoft 365', 'summary' => 'Connect an Outlook mailbox, shared or personal. Replies go out from the same address.',
                'best_for' => 'Businesses on Microsoft 365', 'mark' => ['initials' => 'M', 'color' => '#2563EB'],
                'steps' => ['Click Connect.', 'Sign in with the Microsoft account for the mailbox and allow access.', 'Email starts arriving in the inbox within a few minutes.'],
            ],
            [
                'key' => 'google_mail', 'category' => 'email_in', 'source' => 'inbox', 'connect' => 'oauth',
                'name' => 'Google', 'summary' => 'Connect a Gmail or Google Workspace mailbox. Replies go out from the same address.',
                'best_for' => 'Businesses on Google Workspace', 'mark' => ['initials' => 'G', 'color' => '#EA4335'],
                'steps' => ['Click Connect.', 'Sign in with the Google account for the mailbox and allow access.', 'Email starts arriving in the inbox within a few minutes.'],
            ],
            [
                'key' => 'imap', 'category' => 'email_in', 'source' => 'inbox', 'connect' => 'imap',
                'name' => 'Any email account', 'summary' => 'Email at your website host, or any provider with IMAP. Replies go out from the same address.',
                'best_for' => 'Email hosted with your website (Afrihost, Xneelo, cPanel and others)', 'mark' => ['initials' => '✉', 'color' => '#0F766E'],
                'steps' => ['Pick where your email is hosted.', 'Enter the email address and its password.', 'We sign in to check, then bring the email in every few minutes.'],
                'presets' => $mailServer,
                'fields' => [
                    ['key' => 'name', 'label' => 'Name for this inbox', 'kind' => 'text', 'public' => true, 'required' => true, 'placeholder' => 'Sales'],
                    ['key' => 'address', 'label' => 'Email address', 'kind' => 'text', 'public' => true, 'required' => true, 'placeholder' => 'sales@yourcompany.co.za'],
                    ['key' => 'password', 'label' => 'Password', 'kind' => 'secret', 'required' => true],
                    ['key' => 'imap_host', 'label' => 'Incoming server (IMAP)', 'kind' => 'text', 'public' => true, 'required' => true, 'advanced' => true],
                    ['key' => 'imap_port', 'label' => 'Incoming port', 'kind' => 'select', 'public' => true, 'required' => true, 'advanced' => true, 'options' => [['value' => '993', 'label' => '993 (SSL)'], ['value' => '143', 'label' => '143 (STARTTLS)']], 'default' => '993'],
                    ['key' => 'smtp_host', 'label' => 'Outgoing server (SMTP)', 'kind' => 'text', 'public' => true, 'required' => true, 'advanced' => true],
                    ['key' => 'smtp_port', 'label' => 'Outgoing port', 'kind' => 'select', 'public' => true, 'required' => true, 'advanced' => true, 'options' => [['value' => '465', 'label' => '465 (SSL)'], ['value' => '587', 'label' => '587 (STARTTLS)']], 'default' => '465'],
                ],
            ],
            [
                'key' => 'forwarding', 'category' => 'email_in', 'source' => 'inbox', 'connect' => 'forwarding',
                'name' => 'Forwarding address', 'summary' => 'We give you an address. Forward email to it from any account; nothing else to set up.',
                'best_for' => 'Trying it out, or email you can’t connect directly', 'mark' => ['initials' => '→', 'color' => '#7C3AED'],
                'steps' => ['Name the inbox.', 'Copy the address we give you.', 'Set your email account to forward to it.'],
                'fields' => [
                    ['key' => 'name', 'label' => 'Name for this inbox', 'kind' => 'text', 'public' => true, 'required' => true, 'placeholder' => 'Support'],
                ],
            ],
            [
                'key' => 'whatsapp', 'category' => 'whatsapp', 'source' => 'inbox', 'connect' => 'whatsapp',
                'name' => 'WhatsApp Business', 'summary' => 'Your business number in the shared inbox: answer, assign and turn chats into jobs.',
                'best_for' => 'Every business whose clients use WhatsApp', 'mark' => ['initials' => 'WA', 'color' => '#25D366'],
                'steps' => [
                    'Open Meta Business Suite, then WhatsApp Manager, and add your number to the WhatsApp Business Platform.',
                    'In the Meta app dashboard, open WhatsApp, then API setup, and copy the phone number ID and the WhatsApp Business account ID.',
                    'Create a permanent access token for a system user with WhatsApp permissions, and paste all three here.',
                ],
                'dashboard_url' => 'https://business.facebook.com',
                'fields' => [
                    ['key' => 'name', 'label' => 'Name for this number', 'kind' => 'text', 'public' => true, 'required' => true, 'placeholder' => 'Ekasi WhatsApp'],
                    ['key' => 'phone_number_id', 'label' => 'Phone number ID', 'kind' => 'text', 'public' => true, 'required' => true, 'pattern' => '^\d{5,30}$', 'pattern_hint' => 'The phone number ID is a long number.'],
                    ['key' => 'account_id', 'label' => 'WhatsApp Business account ID', 'kind' => 'text', 'public' => true, 'required' => true, 'pattern' => '^\d{5,30}$', 'pattern_hint' => 'The account ID is a long number.'],
                    ['key' => 'access_token', 'label' => 'Access token', 'kind' => 'secret', 'required' => true],
                ],
            ],
            [
                'key' => 'microsoft_calendar', 'category' => 'calendar', 'source' => 'calendar', 'connect' => 'calendar', 'personal' => true,
                'name' => 'Outlook calendar', 'summary' => 'Your Microsoft 365 calendar next to your jobs. Each person connects their own.',
                'best_for' => 'Everyone on Microsoft 365', 'mark' => ['initials' => 'M', 'color' => '#0EA5E9'],
                'steps' => ['Click Connect.', 'Sign in with your Microsoft account and allow access.'],
            ],
            [
                'key' => 'google_calendar', 'category' => 'calendar', 'source' => 'calendar', 'connect' => 'calendar', 'personal' => true,
                'name' => 'Google Calendar', 'summary' => 'Your Google calendar next to your jobs. Each person connects their own.',
                'best_for' => 'Everyone on Google Workspace', 'mark' => ['initials' => 'G', 'color' => '#34A853'],
                'steps' => ['Click Connect.', 'Sign in with your Google account and allow access.'],
            ],
            ['key' => 'xero', 'category' => 'accounting', 'connect' => 'soon', 'soon' => 'Coming in Sprint 36', 'name' => 'Xero', 'summary' => 'Invoices and payments kept in step with Xero.', 'best_for' => 'Companies that keep their books in Xero', 'mark' => ['initials' => 'X', 'color' => '#13B5EA']],
            ['key' => 'sage', 'category' => 'accounting', 'connect' => 'soon', 'soon' => 'Coming in Sprint 36', 'name' => 'Sage Business Cloud', 'summary' => 'Invoices and payments kept in step with Sage.', 'best_for' => 'Companies that keep their books in Sage', 'mark' => ['initials' => 'S', 'color' => '#00D639']],
            ['key' => 'quickbooks', 'category' => 'accounting', 'connect' => 'soon', 'soon' => 'Coming in Sprint 36', 'name' => 'QuickBooks', 'summary' => 'Invoices and payments kept in step with QuickBooks.', 'best_for' => 'Companies that keep their books in QuickBooks', 'mark' => ['initials' => 'QB', 'color' => '#2CA01C']],
            ['key' => 'simplepay', 'category' => 'accounting', 'connect' => 'soon', 'soon' => 'Coming in Sprint 38', 'name' => 'SimplePay', 'summary' => 'Leave and timesheets sent to SimplePay for payroll.', 'best_for' => 'Companies that run payroll in SimplePay', 'mark' => ['initials' => 'SP', 'color' => '#6D28D9']],
        ];
    }
}

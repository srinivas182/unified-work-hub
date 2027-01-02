<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

/**
 * The platform keys HQ sets in the console (ADR-0043), with the steps to get
 * each in plain words. Keys are "{group}.{field}" and match
 * App\Support\Platform\PlatformConfig::MAP.
 */
final class PlatformKeys
{
    /** @return array<string, array{name: string, used_for: string, steps: list<string>, fields: list<array<string, mixed>>, redirects?: list<string>, console_url: string, control_plane_only?: bool}> */
    public static function groups(): array
    {
        return [
            'microsoft' => [
                'category' => 'signin',
                'name' => 'Microsoft',
                'used_for' => 'Sign in with Microsoft, Outlook mailboxes and Outlook calendars',
                'console_url' => 'https://entra.microsoft.com',
                'steps' => [
                    'In the Microsoft Entra admin centre, open App registrations and create a registration for accounts in any organisation.',
                    'Under Authentication, add a Web platform with the redirect addresses below.',
                    'Under API permissions, add Microsoft Graph delegated permissions: openid, email, profile, offline_access, Mail.ReadWrite, Mail.Send and Calendars.ReadWrite.',
                    'Under Certificates & secrets, create a client secret. Paste the Application (client) ID and the secret’s value here.',
                ],
                'redirects' => ['uwh.identity.social_redirect', 'uwh.inbox.oauth_redirect', 'uwh.calendar.oauth_redirect'],
                'fields' => [
                    ['key' => 'client_id', 'label' => 'Application (client) ID', 'kind' => 'text', 'pattern' => '^[0-9a-fA-F-]{36}$', 'pattern_hint' => 'It looks like 1a2b3c4d-1234-….'],
                    ['key' => 'client_secret', 'label' => 'Client secret value', 'kind' => 'secret'],
                    ['key' => 'tenant', 'label' => 'Who can connect', 'kind' => 'text', 'default' => 'common', 'help' => 'Leave as common so any company’s Microsoft account can connect.'],
                ],
            ],
            'google' => [
                'category' => 'signin',
                'name' => 'Google',
                'used_for' => 'Sign in with Google, Gmail mailboxes and Google calendars',
                'console_url' => 'https://console.cloud.google.com/apis/credentials',
                'steps' => [
                    'In Google Cloud console, enable the Gmail API and the Google Calendar API, and fill in the OAuth consent screen.',
                    'Open Credentials and create an OAuth client ID of type Web application.',
                    'Add the redirect addresses below as authorised redirect URIs.',
                    'Paste the client ID and client secret here.',
                ],
                'redirects' => ['uwh.identity.social_redirect', 'uwh.inbox.oauth_redirect', 'uwh.calendar.oauth_redirect'],
                'fields' => [
                    ['key' => 'client_id', 'label' => 'Client ID', 'kind' => 'text', 'pattern' => '\.apps\.googleusercontent\.com$', 'pattern_hint' => 'A Google client ID ends with .apps.googleusercontent.com.'],
                    ['key' => 'client_secret', 'label' => 'Client secret', 'kind' => 'secret'],
                ],
            ],
            'meta' => [
                'category' => 'messaging',
                'name' => 'Meta (WhatsApp)',
                'used_for' => 'WhatsApp Business numbers in the inbox',
                'console_url' => 'https://developers.facebook.com/apps',
                'steps' => [
                    'In Meta for Developers, create a Business app and add the WhatsApp product.',
                    'Under App settings, then Basic, copy the App ID and App secret.',
                    'Choose a verify token (or make one here) and use the same one when Meta asks for it.',
                ],
                'fields' => [
                    ['key' => 'app_id', 'label' => 'App ID', 'kind' => 'text', 'pattern' => '^\d{5,30}$', 'pattern_hint' => 'The App ID is a number.'],
                    ['key' => 'app_secret', 'label' => 'App secret', 'kind' => 'secret', 'pattern' => '^[a-f0-9]{32}$', 'pattern_hint' => 'The app secret is 32 letters and numbers.'],
                    ['key' => 'verify_token', 'label' => 'Verify token', 'kind' => 'secret', 'generate' => true],
                ],
            ],
            'email' => [
                'category' => 'messaging',
                'name' => 'Email sending',
                'used_for' => 'Invites, password resets, approvals by email, invoices and quotes, reminders and HQ emails',
                'console_url' => 'https://app.brevo.com/settings/keys/api',
                'steps' => [
                    'Sign in to Brevo (free for 300 emails a day) and press Create API key. The button opens that page.',
                    'Brevo shows a few lines to add to Cloudflare. They stop your emails landing in spam.',
                    'Paste the key below, press Save, then Test: we send a test email to you.',
                ],
                'fields' => [
                    ['key' => 'api_key', 'label' => 'Brevo key', 'kind' => 'secret', 'optional' => true, 'pattern' => '^xkeysib-[A-Za-z0-9-]{20,}$', 'pattern_hint' => 'Brevo API keys start with xkeysib-. Use an API key, not the SMTP key.'],
                    ['key' => 'from_address', 'label' => 'Emails come from', 'kind' => 'text', 'pattern' => '^[^@\\s]+@[^@\\s]+\\.[^@\\s]+$', 'pattern_hint' => 'An address on your own domain, like hello@unifiedworkhub.co.za.'],
                    ['key' => 'from_name', 'label' => 'Name people see', 'kind' => 'text', 'default' => 'Unified Work Hub'],
                    ['key' => 'host', 'label' => 'SMTP server (only without a Brevo key)', 'kind' => 'text', 'optional' => true, 'pattern' => '^[a-z0-9.-]+\\.[a-z]{2,}$', 'pattern_hint' => 'Just the server name, like smtp.zoho.com.', 'hidden' => true],
                    ['key' => 'port', 'label' => 'SMTP port', 'kind' => 'text', 'default' => '587', 'pattern' => '^(25|465|587|2525)$', 'pattern_hint' => 'Usually 587 (or 465).', 'hidden' => true],
                    ['key' => 'username', 'label' => 'SMTP login', 'kind' => 'text', 'optional' => true, 'hidden' => true],
                    ['key' => 'password', 'label' => 'SMTP password', 'kind' => 'secret', 'optional' => true, 'hidden' => true],
                ],
            ],
            'ai' => [
                'category' => 'ai',
                'name' => 'AI drafting',
                'used_for' => 'Setup from a description, My Buddy, Ask HQ, the website bot, reading invoices and drafting replies',
                'console_url' => 'https://console.anthropic.com/settings/keys',
                'steps' => [
                    'In the Anthropic Console, open API keys and create a key for Unified Work Hub.',
                    'Paste it here. Customer data is never used to train models (POPIA).',
                ],
                'fields' => [
                    ['key' => 'anthropic_key', 'label' => 'API key', 'kind' => 'secret', 'pattern' => '^sk-ant-', 'pattern_hint' => 'An Anthropic key starts with sk-ant-.'],
                    ['key' => 'model', 'label' => 'Model', 'kind' => 'text', 'default' => 'claude-sonnet-5-5', 'pattern' => '^claude-[a-z0-9-]+$', 'pattern_hint' => 'Choose a Claude model from the list.', 'options' => [
                        ['value' => 'claude-sonnet-5-5', 'label' => 'Claude Sonnet 5.5: recommended, fast and smart'],
                        ['value' => 'claude-opus-5-5', 'label' => 'Claude Opus 5.5: smartest, costs more'],
                        ['value' => 'claude-haiku-5-5', 'label' => 'Claude Haiku 5.5: fastest and cheapest'],
                    ]],
                ],
            ],
            'transcribe' => [
                'category' => 'ai',
                'name' => 'Voice to text',
                'used_for' => 'Building workflows and logging visits by voice',
                'console_url' => 'https://platform.openai.com/api-keys',
                'steps' => [
                    'Use any service with an OpenAI-compatible transcription address.',
                    'Paste its address, key and model here.',
                ],
                'fields' => [
                    ['key' => 'url', 'label' => 'Service address', 'kind' => 'text', 'pattern' => '^https://', 'pattern_hint' => 'Use an https:// address.', 'default' => 'https://api.openai.com/v1'],
                    ['key' => 'key', 'label' => 'API key', 'kind' => 'secret', 'optional' => true],
                    ['key' => 'model', 'label' => 'Model', 'kind' => 'text', 'default' => 'whisper-1'],
                ],
            ],
            'paystack' => [
                'category' => 'payments',
                'name' => 'Card payments for subscriptions (Paystack)',
                'used_for' => 'Customers paying for their package by card, in rand, with retries when a card fails',
                'console_url' => 'https://dashboard.paystack.com/#/settings/developers',
                'steps' => [
                    'In the Paystack dashboard, open Settings, then API Keys & Webhooks.',
                    'Paste the live secret key here (use the test key on staging).',
                    'Set the webhook address to the one below, so a payment is confirmed even if the customer closes the page.',
                ],
                'redirects' => ['uwh.subscriptions.paystack_webhook'],
                'fields' => [
                    ['key' => 'secret_key', 'label' => 'Secret key', 'kind' => 'secret', 'pattern' => '^sk_(live|test)_', 'pattern_hint' => 'A Paystack secret key starts with sk_live_ or sk_test_.'],
                ],
            ],
            'stripe' => [
                'category' => 'payments',
                'name' => 'Card payments for subscriptions (Stripe)',
                'used_for' => 'Customers paying for their package by card through Stripe, instead of Paystack. Kept on the control plane only.',
                'console_url' => 'https://dashboard.stripe.com/test/apikeys',
                'control_plane_only' => true,
                'steps' => [
                    'In the Stripe dashboard, open Developers, then API keys. Copy the secret key (sk_test_… while testing: no real money moves).',
                    'Open Developers, then Webhooks, add the address below with the events checkout.session.completed and payment_intent.succeeded, and copy its signing secret (whsec_…).',
                    'Under Our invoices, choose Stripe as the card provider and set Payments to live (with a test key nothing real is charged).',
                ],
                'redirects' => ['uwh.subscriptions.stripe_webhook'],
                'fields' => [
                    ['key' => 'secret_key', 'label' => 'Secret key', 'kind' => 'secret', 'pattern' => '^(sk|rk)_(live|test)_', 'pattern_hint' => 'A Stripe secret key starts with sk_test_ or sk_live_.'],
                    ['key' => 'webhook_secret', 'label' => 'Webhook signing secret', 'kind' => 'secret', 'optional' => true, 'pattern' => '^whsec_', 'pattern_hint' => 'A Stripe signing secret starts with whsec_.'],
                ],
            ],
            'billing' => [
                'category' => 'payments',
                'name' => 'Our invoices',
                'used_for' => 'The details on every VAT invoice we send customers, and whether payments are real yet',
                'console_url' => 'https://www.sars.gov.za/types-of-tax/value-added-tax/',
                'steps' => [
                    'Enter the company name, address and VAT number exactly as registered with SARS.',
                    'Keep payments on test while testing: sign-up, trials, changing package and invoices all work with no keys, and no money moves.',
                    'To try real card pages, add Paystack or Stripe test keys above, choose the card provider here and set Payments to live.',
                ],
                'fields' => [
                    ['key' => 'seller_name', 'label' => 'Company name', 'kind' => 'text', 'default' => 'Gatsheni Holdings (Pty) Ltd'],
                    ['key' => 'seller_vat_number', 'label' => 'VAT number', 'kind' => 'text', 'optional' => true, 'pattern' => '^4\d{9}$', 'pattern_hint' => 'A South African VAT number is 10 digits starting with 4.'],
                    ['key' => 'seller_address', 'label' => 'Address', 'kind' => 'text', 'optional' => true],
                    ['key' => 'mode', 'label' => 'Payments', 'kind' => 'text', 'default' => 'test', 'pattern' => '^(test|live)$', 'pattern_hint' => 'Choose test or live.', 'help' => 'Test: no keys needed and no money moves. Live: card payments through the provider below (with its test keys, still no real money).', 'options' => [
                        ['value' => 'test', 'label' => 'Test: no keys needed, no money moves'],
                        ['value' => 'live', 'label' => 'Live: use the card provider below'],
                    ]],
                    ['key' => 'provider', 'label' => 'Card provider', 'kind' => 'text', 'default' => 'paystack', 'pattern' => '^(paystack|stripe)$', 'pattern_hint' => 'Choose Paystack or Stripe.', 'options' => [
                        ['value' => 'paystack', 'label' => 'Paystack'],
                        ['value' => 'stripe', 'label' => 'Stripe'],
                    ]],
                ],
            ],
            'our_whatsapp' => [
                'category' => 'business',
                'name' => 'Our WhatsApp',
                'used_for' => 'The WhatsApp numbers on the website and the in-app help, answered from our own inbox and service desk',
                'console_url' => 'https://business.facebook.com/wa/manage/phone-numbers/',
                'steps' => [
                    'Connect our sales and support numbers to the inbox of our own workspace (Settings, then Inbox), so the team answers there.',
                    'Type the numbers here; the website and the help menu show them at once.',
                ],
                'fields' => [
                    ['key' => 'sales', 'label' => 'Sales number', 'kind' => 'text', 'optional' => true, 'pattern' => '^\\+\\d{10,15}$', 'pattern_hint' => 'Like +27821234567.'],
                    ['key' => 'support', 'label' => 'Support number', 'kind' => 'text', 'optional' => true, 'pattern' => '^\\+\\d{10,15}$', 'pattern_hint' => 'Like +27821234567.'],
                    ['key' => 'hours', 'label' => 'When we answer', 'kind' => 'text', 'default' => 'Weekdays 8:00 to 17:00'],
                    ['key' => 'demo_email', 'label' => 'Email for demo bookings', 'kind' => 'text', 'optional' => true, 'pattern' => '^[^@\\s]+@[^@\\s]+\\.[^@\\s]+$', 'pattern_hint' => 'Like sales@example.co.za.', 'help' => 'Told when someone books a demo on the website.'],
                ],
            ],
            'privacy' => [
                'category' => 'business',
                'name' => 'Information Officer',
                'used_for' => 'Who answers privacy questions for us, shown on the website’s privacy page and in our PAIA manual (POPIA section 55)',
                'console_url' => 'https://eservices.inforegulator.org.za/',
                'steps' => [
                    'By law the head of the company is the Information Officer unless they appoint someone else. Register them, and any deputy, on the Information Regulator’s eServices portal.',
                    'Put the registration number here once you have it. Security compromises are reported on the same portal.',
                ],
                'fields' => [
                    ['key' => 'officer_name', 'label' => 'Information Officer', 'kind' => 'text', 'optional' => true],
                    ['key' => 'officer_email', 'label' => 'Their email for privacy questions', 'kind' => 'text', 'optional' => true, 'pattern' => '^[^@\\s]+@[^@\\s]+\\.[^@\\s]+$', 'pattern_hint' => 'Like privacy@example.co.za.'],
                    ['key' => 'deputy_name', 'label' => 'Deputy Information Officer', 'kind' => 'text', 'optional' => true],
                    ['key' => 'registration', 'label' => 'Regulator registration number', 'kind' => 'text', 'optional' => true],
                    ['key' => 'address', 'label' => 'Postal or street address', 'kind' => 'text', 'optional' => true],
                ],
            ],
            'provisioning' => [
                'category' => 'platform',
                'name' => 'Cell building (GitHub)',
                'used_for' => 'Building an enterprise cell in one step from HQ → Cells. Kept on the control plane only; never sent to cells.',
                'console_url' => 'https://github.com/settings/personal-access-tokens/new',
                'control_plane_only' => true,
                'steps' => [
                    'In GitHub, create a fine-grained token for the platform repository with Actions: read and write. Nothing else.',
                    'In the repository’s Actions secrets, add DIGITALOCEAN_TOKEN, the Spaces keys for Terraform state and KUBE settings once; the pipeline reads them there.',
                    'Paste the repository (owner/name) and the token here, then press Test.',
                ],
                'fields' => [
                    ['key' => 'github_repo', 'label' => 'Repository', 'kind' => 'text', 'pattern' => '^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$', 'pattern_hint' => 'Like gatsheni/unified-work-hub.'],
                    ['key' => 'github_token', 'label' => 'GitHub token', 'kind' => 'secret'],
                    ['key' => 'workflow', 'label' => 'Workflow file', 'kind' => 'text', 'default' => 'cell-provision.yml'],
                    ['key' => 'ref', 'label' => 'Branch', 'kind' => 'text', 'default' => 'main'],
                ],
            ],
            'rewards' => [
                'category' => 'business',
                'name' => 'Rewards',
                'used_for' => 'Credit customers earn for accepted ideas and confirmed bugs, taken off their next invoice',
                'console_url' => 'https://www.sars.gov.za/types-of-tax/value-added-tax/',
                'steps' => [
                    'An idea earns when you move it to Planned or later; an issue earns when you move it to Being worked on or Done. Once per item.',
                    'Amounts are rand before VAT. The cap stops one workspace earning more than this many rewards a month.',
                ],
                'fields' => [
                    ['key' => 'idea', 'label' => 'Accepted idea (rand)', 'kind' => 'text', 'default' => '100', 'pattern' => '^\\d+(\\.\\d{1,2})?$', 'pattern_hint' => 'Rand, like 100.'],
                    ['key' => 'bug', 'label' => 'Confirmed bug (rand)', 'kind' => 'text', 'default' => '50', 'pattern' => '^\\d+(\\.\\d{1,2})?$', 'pattern_hint' => 'Rand, like 50.'],
                    ['key' => 'monthly_cap', 'label' => 'Most rewards per workspace a month', 'kind' => 'text', 'default' => '5', 'pattern' => '^\\d{1,3}$', 'pattern_hint' => 'A whole number, like 5.'],
                ],
            ],
            'payroll_tax' => [
                'category' => 'business',
                'name' => 'Payroll tax tables',
                'used_for' => 'The SARS PAYE, UIF and SDL figures every workspace’s payroll uses, one entry per tax year',
                'console_url' => 'https://www.sars.gov.za/tax-rates/income-tax/rates-of-tax-for-individuals/',
                'steps' => [
                    'SARS publishes next year’s tables in the February Budget. Until a year is loaded here, payroll carries last year’s tables forward and warns payroll admins.',
                    'Paste JSON keyed by the year the tax year ends, like {"2028": {"from": "2027-03-01", "to": "2028-02-29", …}}, with the same fields as the built-in year. Amounts in cents, rates in basis points.',
                    'Only copy figures SARS has published. A year that isn’t complete is refused.',
                ],
                'fields' => [
                    ['key' => 'tables', 'label' => 'Tax tables (JSON)', 'kind' => 'text', 'optional' => true, 'pattern' => '^\\{', 'pattern_hint' => 'JSON that starts with {, like {"2028": {…}}.'],
                ],
            ],
            'whatsapp_prices' => [
                'category' => 'messaging',
                'name' => 'WhatsApp prices',
                'used_for' => 'What one delivered WhatsApp message costs from a customer’s credit, before VAT',
                'console_url' => 'https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing',
                'steps' => [
                    'Meta charges per delivered message by category and country, and updates its rate card each quarter.',
                    'Set rand per message here, with your margin. Service replies are free for the first 1,000 a month on each number.',
                ],
                'fields' => [
                    ['key' => 'za_marketing', 'label' => 'South African numbers: marketing', 'kind' => 'text', 'default' => '0.85', 'pattern' => '^\\d+(\\.\\d{1,2})?$', 'pattern_hint' => 'Rand per message, like 0.85.'],
                    ['key' => 'za_utility', 'label' => 'South African numbers: utility', 'kind' => 'text', 'default' => '0.22', 'pattern' => '^\\d+(\\.\\d{1,2})?$', 'pattern_hint' => 'Rand per message, like 0.85.'],
                    ['key' => 'za_authentication', 'label' => 'South African numbers: authentication', 'kind' => 'text', 'default' => '0.22', 'pattern' => '^\\d+(\\.\\d{1,2})?$', 'pattern_hint' => 'Rand per message, like 0.85.'],
                    ['key' => 'za_service', 'label' => 'South African numbers: service', 'kind' => 'text', 'default' => '0.22', 'pattern' => '^\\d+(\\.\\d{1,2})?$', 'pattern_hint' => 'Rand per message, like 0.85.'],
                    ['key' => 'other_marketing', 'label' => 'Other countries: marketing', 'kind' => 'text', 'default' => '1.30', 'pattern' => '^\\d+(\\.\\d{1,2})?$', 'pattern_hint' => 'Rand per message, like 0.85.'],
                    ['key' => 'other_utility', 'label' => 'Other countries: utility', 'kind' => 'text', 'default' => '0.35', 'pattern' => '^\\d+(\\.\\d{1,2})?$', 'pattern_hint' => 'Rand per message, like 0.85.'],
                    ['key' => 'other_authentication', 'label' => 'Other countries: authentication', 'kind' => 'text', 'default' => '0.35', 'pattern' => '^\\d+(\\.\\d{1,2})?$', 'pattern_hint' => 'Rand per message, like 0.85.'],
                    ['key' => 'other_service', 'label' => 'Other countries: service', 'kind' => 'text', 'default' => '0.35', 'pattern' => '^\\d+(\\.\\d{1,2})?$', 'pattern_hint' => 'Rand per message, like 0.85.'],
                ],
            ],
            'turnstile' => [
                'category' => 'security',
                'name' => 'Human check',
                'used_for' => 'Stopping bots at sign-in, sign-up and public forms (Cloudflare Turnstile, free)',
                'console_url' => 'https://dash.cloudflare.com/?to=/:account/turnstile',
                'steps' => [
                    'In Cloudflare, open Turnstile and add a widget. Add your platform domain and let it cover subdomains.',
                    'Choose Managed, so most people see nothing to click.',
                    'Paste the site key and the secret key here.',
                ],
                'fields' => [
                    ['key' => 'site_key', 'label' => 'Site key', 'kind' => 'text', 'pattern' => '^[0-9A-Za-z_-]{10,}$', 'pattern_hint' => 'It looks like 0x4AAAAAAA….'],
                    ['key' => 'secret', 'label' => 'Secret key', 'kind' => 'secret'],
                ],
            ],
            'expo' => [
                'category' => 'messaging',
                'name' => 'Phone notifications',
                'used_for' => 'Push notifications to the phone app',
                'console_url' => 'https://expo.dev/settings/access-tokens',
                'steps' => [
                    'In your Expo account, open Access tokens and create a token for push notifications.',
                    'Paste it here.',
                ],
                'fields' => [
                    ['key' => 'access_token', 'label' => 'Access token', 'kind' => 'secret', 'pattern' => '^[A-Za-z0-9_-]{20,}$', 'pattern_hint' => 'That doesn’t look like an Expo token.'],
                ],
            ],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Platform;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Encryption\Encrypter;

/**
 * Platform keys set in the HQ console (ADR-0043): Microsoft and Google app
 * keys, Meta's app secret, the AI and transcription keys and the Expo token.
 * The control plane sends them to every cell; each cell keeps them encrypted
 * in its cache and lays them over config on every request, so nobody edits
 * server files or restarts anything. A key set in HQ wins over the server
 * file; an empty one falls back to it.
 */
final readonly class PlatformConfig
{
    public const CACHE_KEY = 'platform.settings.v1';

    /** HQ key => config paths it sets. */
    public const MAP = [
        'microsoft.client_id' => ['uwh.inbox.microsoft.client_id'],
        'microsoft.client_secret' => ['uwh.inbox.microsoft.client_secret'],
        'microsoft.tenant' => ['uwh.inbox.microsoft.tenant'],
        'google.client_id' => ['uwh.inbox.google.client_id'],
        'google.client_secret' => ['uwh.inbox.google.client_secret'],
        'meta.app_id' => ['uwh.inbox.whatsapp.app_id'],
        'meta.app_secret' => ['uwh.inbox.whatsapp.app_secret'],
        'meta.verify_token' => ['uwh.inbox.whatsapp.verify_token'],
        // Sprint 56A: email sending set in HQ instead of the server file.
        'email.api_key' => ['mail.mailers.brevo.key'],
        'email.host' => ['mail.mailers.smtp.host'],
        'email.port' => ['mail.mailers.smtp.port'],
        'email.username' => ['mail.mailers.smtp.username'],
        'email.password' => ['mail.mailers.smtp.password'],
        'email.from_address' => ['mail.from.address'],
        'email.from_name' => ['mail.from.name'],
        'ai.anthropic_key' => ['uwh.ai.anthropic_key'],
        'ai.model' => ['uwh.ai.model'],
        'transcribe.url' => ['uwh.ai.transcribe_url'],
        'transcribe.key' => ['uwh.ai.transcribe_key'],
        'transcribe.model' => ['uwh.ai.transcribe_model'],
        'expo.access_token' => ['uwh.push.expo_access_token'],
        'turnstile.site_key' => ['uwh.human_check.site_key'],
        'turnstile.secret' => ['uwh.human_check.secret'],
        // Sprint 29B: new sign-ups get a free trial and the quick sign-up (set on HQ's Sign-ups page).
        'signup.trial' => ['uwh.sign_up.trial'],
        'launch.signups' => ['uwh.sign_up.mode'],
        'signup.trial_days' => ['uwh.sign_up.trial_days'],
        // Sprint 30A: the packages on sale, for the website's prices (JSON, built by HQ).
        'website.packages' => ['uwh.website.packages'],
        // Sprint 30C: what's new, published in HQ (JSON).
        'changelog' => ['uwh.changelog'],
        // Sprint 30E: the website bot's answers (JSON).
        'website.answers' => ['uwh.website.answers'],
        // Sprint 31B: the status page.
        'website.status' => ['uwh.website.status'],
        // Sprint 31D: our Information Officer, for the website's privacy page.
        'privacy.officer_name' => ['uwh.privacy.officer_name'],
        'privacy.officer_email' => ['uwh.privacy.officer_email'],
        'privacy.deputy_name' => ['uwh.privacy.deputy_name'],
        'privacy.registration' => ['uwh.privacy.registration'],
        'privacy.address' => ['uwh.privacy.address'],
        // Sprint 30B: our own WhatsApp for sales and support.
        'our_whatsapp.sales' => ['uwh.website.whatsapp_sales'],
        'our_whatsapp.support' => ['uwh.website.whatsapp_support'],
        'our_whatsapp.hours' => ['uwh.website.support_hours'],
        // Sprint 29D: what a WhatsApp message costs from credit (rand, before VAT).
        'whatsapp_prices.za_marketing' => ['uwh.credits.prices.za.marketing'],
        'whatsapp_prices.za_utility' => ['uwh.credits.prices.za.utility'],
        'whatsapp_prices.za_authentication' => ['uwh.credits.prices.za.authentication'],
        'whatsapp_prices.za_service' => ['uwh.credits.prices.za.service'],
        'whatsapp_prices.other_marketing' => ['uwh.credits.prices.other.marketing'],
        'whatsapp_prices.other_utility' => ['uwh.credits.prices.other.utility'],
        'whatsapp_prices.other_authentication' => ['uwh.credits.prices.other.authentication'],
        'whatsapp_prices.other_service' => ['uwh.credits.prices.other.service'],
        // SARS tax tables loaded in HQ (JSON per tax year), over the ones in the code.
        'payroll_tax.tables' => ['uwh.payroll.tax_tables'],
    ];

    public function __construct(private Cache $cache, private Config $config, private Encrypter $encrypter) {}

    /** Like apply(), but a cache that can't be reached leaves the server file in charge. */
    public function applySafely(): void
    {
        try {
            $this->apply();
        } catch (\Throwable) {
            // The cache is down: config keeps the server file's values until it's back.
        }
    }

    /** Lays the stored keys over config (called on every request and job). */
    public function apply(): void
    {
        $stored = $this->stored();
        foreach ($stored as $key => $value) {
            foreach (self::MAP[$key] ?? [] as $path) {
                $this->config->set($path, $value);
            }
        }
        // Email set in HQ: Brevo's API when its key is there (ADR-0161), otherwise SMTP (Sprint 56A),
        // with TLS from the start on port 465.
        if (($stored['email.api_key'] ?? '') !== '') {
            $this->config->set('mail.default', 'brevo');
        } elseif (($stored['email.host'] ?? '') !== '' && ($stored['email.password'] ?? '') !== '') {
            $this->config->set('mail.default', 'smtp');
            $this->config->set('mail.mailers.smtp.url', null);
            $this->config->set('mail.mailers.smtp.scheme', ($stored['email.port'] ?? '') === '465' ? 'smtps' : 'smtp');
        }
    }

    /**
     * Keeps the keys the control plane sent (replacing what was there).
     *
     * @param  array<string, mixed>  $settings
     */
    public function store(array $settings): void
    {
        $clean = [];
        foreach ($settings as $key => $value) {
            if (is_string($key) && isset(self::MAP[$key]) && is_string($value) && $value !== '') {
                $clean[$key] = $value;
            }
        }
        $this->cache->forever(self::CACHE_KEY, $this->encrypter->encrypt($clean));
        $this->apply();
    }

    /** @return array<string, string> */
    public function stored(): array
    {
        $blob = $this->cache->get(self::CACHE_KEY);
        if (! is_string($blob)) {
            return [];
        }
        try {
            $value = $this->encrypter->decrypt($blob);
        } catch (\Throwable) {
            return [];
        }

        return is_array($value) ? array_filter($value, fn ($v, $k): bool => is_string($k) && is_string($v), ARRAY_FILTER_USE_BOTH) : [];
    }
}

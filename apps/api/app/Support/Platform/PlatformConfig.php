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
        'ai.anthropic_key' => ['uwh.ai.anthropic_key'],
        'ai.model' => ['uwh.ai.model'],
        'transcribe.url' => ['uwh.ai.transcribe_url'],
        'transcribe.key' => ['uwh.ai.transcribe_key'],
        'transcribe.model' => ['uwh.ai.transcribe_model'],
        'expo.access_token' => ['uwh.push.expo_access_token'],
        // Sprint 29B: new sign-ups get a free trial and the quick sign-up (set on HQ's Sign-ups page).
        'signup.trial' => ['uwh.sign_up.trial'],
        'signup.trial_days' => ['uwh.sign_up.trial_days'],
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
        foreach ($this->stored() as $key => $value) {
            foreach (self::MAP[$key] ?? [] as $path) {
                $this->config->set($path, $value);
            }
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

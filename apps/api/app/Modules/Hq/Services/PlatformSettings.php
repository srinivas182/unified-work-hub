<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\ControlPlane\Contracts\Cells;
use App\Modules\Hq\Models\HqChangelog;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\HqWebsiteAnswer;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\PlatformSetting;
use App\Support\Http\ProblemException;
use App\Support\Payroll\SarsTaxTables;
use App\Support\Platform\PlatformConfig;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Platform keys set in the HQ console (ADR-0043). Saving sends them to every
 * cell straight away; cells also fetch them every ten minutes. Secrets are
 * never shown again: the page says whether each is set here, in the server
 * file, or not at all.
 */
final readonly class PlatformSettings
{
    public function __construct(private Cells $cells, private HqAudit $audit, private Config $config, private PlatformConfig $platformConfig) {}

    /** @return list<array<string, mixed>> */
    public function list(): array
    {
        $stored = PlatformSetting::query()->get()->keyBy('key');
        $out = [];
        foreach (PlatformKeys::groups() as $group => $def) {
            $fields = [];
            $complete = true;
            foreach ($def['fields'] as $field) {
                $key = "{$group}.{$field['key']}";
                $row = $stored->get($key);
                $fromServer = $this->serverValue($key);
                $source = $row !== null ? 'hq' : ($fromServer !== '' ? 'server' : null);
                if ($source === null && ! isset($field['default']) && ! ($field['optional'] ?? false)) {
                    $complete = false;
                }
                $fields[] = $field + [
                    'source' => $source,
                    'value' => $field['kind'] === 'text' ? ($row->value ?? ($fromServer !== '' ? $fromServer : null)) : null,
                    'updated_at' => $row?->updated_at?->toIso8601String(),
                ];
            }
            if ($group === 'email') {
                // Set up means a way to send: the Brevo key, or an SMTP server with its password.
                $has = fn (string $f): bool => $stored->has("email.{$f}") || $this->serverValue("email.{$f}") !== '';
                $complete = $complete && ($has('api_key') || ($has('host') && $has('password')));
            }
            $tested = json_decode((string) ($stored->get("test.{$group}")->value ?? ''), true);
            $lastTest = is_array($tested) ? ['ok' => (bool) ($tested['ok'] ?? false), 'message' => (string) ($tested['message'] ?? ''), 'at' => (string) ($tested['at'] ?? '')] : null;
            $out[] = [
                'key' => $group,
                'category' => $def['category'] ?? 'platform',
                'name' => $def['name'],
                'used_for' => $def['used_for'],
                'console_url' => $def['console_url'],
                'steps' => $def['steps'],
                'redirects' => array_values(array_filter(array_map(fn (string $path): string => (string) $this->config->get($path), $def['redirects'] ?? []))),
                'fields' => $fields,
                'ready' => $complete,
                'last_test' => $lastTest,
                // Sprint 56A: what the card shows at a glance.
                'status' => ! $complete ? 'not_set' : ($lastTest !== null && ! $lastTest['ok'] ? 'failing' : 'connected'),
            ];
        }

        return $out;
    }

    /**
     * Saves a group's keys. An empty secret keeps the saved one; an empty
     * text field goes back to the server file (or the default).
     *
     * @param  array<string, string>  $values
     * @return array{reached: int, failed: list<string>}
     */
    public function save(string $group, array $values, HqStaff $staff): array
    {
        $def = PlatformKeys::groups()[$group] ?? throw new ProblemException(404, 'not-found', 'Not found', 'There are no keys called that.');
        $problems = [];
        foreach ($def['fields'] as $field) {
            $value = trim($values[$field['key']] ?? '');
            if ($value !== '' && isset($field['pattern']) && preg_match('/'.$field['pattern'].'/', $value) !== 1) {
                $problems["values.{$field['key']}"] = (string) ($field['pattern_hint'] ?? 'That doesn’t look right.');
            }
            if (strlen($value) > 4000) {
                $problems["values.{$field['key']}"] = 'That’s too long.';
            }
        }
        if ($group === 'payroll_tax' && trim($values['tables'] ?? '') !== '') {
            $read = SarsTaxTables::parse(trim($values['tables']));
            if ($read['problems'] !== [] || $read['years'] === []) {
                $problems['values.tables'] = $read['problems'][0] ?? 'Add at least one tax year.';
            }
        }
        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }

        $changed = [];
        DB::transaction(function () use ($group, $def, $values, $staff, &$changed): void {
            foreach ($def['fields'] as $field) {
                $key = "{$group}.{$field['key']}";
                $value = trim($values[$field['key']] ?? '');
                if ($value === '') {
                    if ($field['kind'] === 'text' && PlatformSetting::query()->whereKey($key)->delete() > 0) {
                        $changed[] = $key;
                    }

                    continue;
                }
                PlatformSetting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $staff->id]);
                $changed[] = $key;
            }
            $this->audit->record('hq.platform.saved', 'platform_keys', $group, ['after' => ['changed' => $changed]], $staff);
        });

        $feed = $this->feed();
        // The control plane sends email too (HQ, sign-up and partner emails), so it uses the keys itself (Sprint 56A).
        $this->platformConfig->store($feed);

        return $this->cells->putToAll('platform/settings', ['settings' => $feed]);
    }

    /**
     * Checks a group's keys with the provider, where the provider allows it.
     *
     * @return array{ok: bool, message: string}
     */
    public function test(string $group, ?HqStaff $staff = null): array
    {
        $result = $this->runTest($group, $staff);
        // Kept so the card can say "Needs attention" until the next good test (Sprint 56A).
        PlatformSetting::query()->updateOrCreate(['key' => "test.{$group}"], ['value' => (string) json_encode($result + ['at' => now()->toIso8601String()]), 'updated_by' => $staff?->id]);

        return $result;
    }

    /** @return array{ok: bool, message: string} */
    private function runTest(string $group, ?HqStaff $staff): array
    {
        $v = fn (string $field): string => $this->effective("{$group}.{$field}");
        try {
            return match ($group) {
                'email' => $v('api_key') !== ''
                    ? $this->testBrevo($v('api_key'), $v('from_address'), $v('from_name'), $staff)
                    : $this->testEmail($v('host'), $v('port'), $v('username'), $v('password'), $v('from_address'), $v('from_name'), $staff),
                'microsoft' => $this->testMicrosoft($v('client_id'), $v('client_secret'), $v('tenant')),
                'google' => $v('client_id') !== '' && $v('client_secret') !== ''
                    ? ['ok' => true, 'message' => 'Both are set. Google checks them the first time someone connects; if that fails, check the redirect addresses.']
                    : ['ok' => false, 'message' => 'Add the client ID and client secret first.'],
                'meta' => $this->testMeta($v('app_id'), $v('app_secret')),
                'ai' => $this->testAi($v('anthropic_key')),
                'transcribe' => $this->testTranscribe($v('url'), $v('key')),
                'paystack' => $this->testPaystack($v('secret_key')),
                'stripe' => $this->testStripe($v('secret_key')),
                'provisioning' => $this->testGitHub($v('github_repo'), $v('github_token'), $v('workflow')),
                'billing' => $v('seller_name') !== ''
                    ? ['ok' => true, 'message' => $v('mode') === 'live' ? 'Live: cards go through '.($v('provider') === 'stripe' ? 'Stripe' : 'Paystack').'.' : 'Test: no keys needed and no money moves.']
                    : ['ok' => false, 'message' => 'Add the company name first.'],
                'our_whatsapp' => $v('support') !== '' || $v('sales') !== ''
                    ? ['ok' => true, 'message' => 'Shown on the website and in the help menu.']
                    : ['ok' => false, 'message' => 'Add at least one number.'],
                'privacy' => $v('officer_name') !== '' && $v('officer_email') !== ''
                    ? ['ok' => true, 'message' => $v('registration') !== '' ? 'Shown on the website’s privacy page.' : 'Shown on the website. Add the registration number once the Regulator gives it.']
                    : ['ok' => false, 'message' => 'Add the Information Officer and their email first.'],
                'payroll_tax' => $v('tables') !== ''
                    ? ['ok' => true, 'message' => 'Loaded: tax years ending February '.implode(', ', array_keys(SarsTaxTables::parse($v('tables'))['years'])).'.']
                    : ['ok' => true, 'message' => 'Using the tables in the code. Load next year’s once SARS publishes them.'],
                'whatsapp_prices' => ['ok' => true, 'message' => 'South African marketing message: R'.$v('za_marketing').'; service reply after the free 1,000: R'.$v('za_service').'.'],
                'rewards' => ['ok' => true, 'message' => 'Accepted idea: R'.$v('idea').'; confirmed bug: R'.$v('bug').'; at most '.$v('monthly_cap').' a month per workspace.'],
                'turnstile' => $v('site_key') !== '' && $v('secret') !== ''
                    ? ['ok' => true, 'message' => 'Set. The check appears after a few wrong passwords and on public forms.']
                    : ['ok' => false, 'message' => 'Add the site key and the secret key first.'],
                'expo' => $v('access_token') !== ''
                    ? ['ok' => true, 'message' => 'Set. Expo checks it with the first notification.']
                    : ['ok' => false, 'message' => 'Add the access token first.'],
                default => throw new ProblemException(404, 'not-found', 'Not found', 'There are no keys called that.'),
            };
        } catch (ConnectionException) {
            return ['ok' => false, 'message' => 'We couldn’t reach the provider just now. Try again in a minute.'];
        }
    }

    /**
     * Every key set in HQ, for cells (signed internal call).
     *
     * @return array<string, string>
     */
    public function feed(): array
    {
        // Keys for the control plane only (like the cell-building token, ADR-0133) never go to cells.
        $private = array_keys(array_filter(PlatformKeys::groups(), fn (array $g): bool => $g['control_plane_only'] ?? false));
        $feed = PlatformSetting::query()->get()->reject(fn (PlatformSetting $s): bool => in_array(explode('.', $s->key, 2)[0], $private, true))
            ->mapWithKeys(fn (PlatformSetting $s): array => [$s->key => $s->value])->all();
        // The packages on sale, for the website's prices (Sprint 30A): cells pick them up with the keys.
        $feed['website.packages'] = (string) json_encode(array_values(Package::query()->where('status', Package::STATUS_PUBLISHED)->orderBy('price_per_seat_minor')->get()
            ->unique('key')->map(fn (Package $p): array => ['key' => $p->key, 'name' => $p->name, 'description' => $p->description, 'price_per_seat' => $p->price_per_seat_minor,
                'min_seats' => $p->min_seats, 'modules' => $p->modules, 'trial_days' => $p->trial_days])->values()->all()));

        // What's new, for every workspace (Sprint 30C).
        $feed['changelog'] = (string) json_encode(HqChangelog::recent(20));
        // What the website bot may say (Sprint 30E).
        $feed['website.answers'] = (string) json_encode(HqWebsiteAnswer::feed());
        // The status page, for the website's /status (Sprint 31B); the static copy lives on separate storage.
        $feed['website.status'] = (string) json_encode(app(StatusPage::class)->snapshot());

        return $feed;
    }

    /** A key's value as it applies: set in HQ, else the server file, else its default (Sprint 29C). */
    public function value(string $key): string
    {
        return $this->effective($key);
    }

    /** @return array{ok: bool, message: string} */
    private function testEmail(string $host, string $port, string $username, string $password, string $from, string $name, ?HqStaff $staff): array
    {
        if ($host === '' || $password === '' || $from === '') {
            return ['ok' => false, 'message' => 'Add the Brevo API key (or an SMTP server and password) and the send-from address first.'];
        }
        if ($staff === null) {
            return ['ok' => false, 'message' => 'Sign in to send yourself a test email.'];
        }
        $mailer = 'hq_test_smtp';
        $this->config->set("mail.mailers.{$mailer}", ['transport' => 'smtp', 'host' => $host, 'port' => (int) ($port !== '' ? $port : '587'),
            'scheme' => $port === '465' ? 'smtps' : 'smtp', 'username' => $username, 'password' => $password, 'timeout' => 15]);
        try {
            Mail::mailer($mailer)->raw("This is a test from Unified Work Hub HQ. If you can read this, email sending works.\n\nSent to {$staff->email}.", function (Message $m) use ($staff, $from, $name): void {
                $m->to($staff->email)->from($from, $name !== '' ? $name : 'Unified Work Hub')->subject('Test email from Unified Work Hub');
            });
        } catch (\Throwable $e) {
            $why = mb_strtolower($e->getMessage());

            return ['ok' => false, 'message' => match (true) {
                str_contains($why, 'auth') || str_contains($why, '535') => 'The server answered but didn’t accept the login or password.',
                str_contains($why, 'connection') || str_contains($why, 'timed out') || str_contains($why, 'resolve') => 'We couldn’t reach that SMTP server. Check the server name and port.',
                str_contains($why, 'sender') || str_contains($why, 'from') => 'The server refused the send-from address. Add and verify that domain at your provider.',
                default => 'The email didn’t send: '.mb_substr($e->getMessage(), 0, 160),
            }];
        }

        return ['ok' => true, 'message' => "Sent a test email to {$staff->email}. Check the inbox (and spam)."];
    }

    /**
     * Sends a real test email through Brevo's API (ADR-0161) and says plainly why it didn't go.
     *
     * @return array{ok: bool, message: string}
     */
    private function testBrevo(string $key, string $from, string $name, ?HqStaff $staff): array
    {
        if ($from === '') {
            return ['ok' => false, 'message' => 'Add the send-from address first.'];
        }
        if ($staff === null) {
            return ['ok' => false, 'message' => 'Sign in to send yourself a test email.'];
        }
        $mailer = 'hq_test_brevo';
        $this->config->set("mail.mailers.{$mailer}", ['transport' => 'brevo', 'key' => $key]);
        try {
            Mail::mailer($mailer)->raw("This is a test from Unified Work Hub HQ, sent through Brevo. If you can read this, email sending works.\n\nSent to {$staff->email}.", function (Message $m) use ($staff, $from, $name): void {
                $m->to($staff->email)->from($from, $name !== '' ? $name : 'Unified Work Hub')->subject('Test email from Unified Work Hub');
            });
        } catch (\Throwable $e) {
            $why = mb_strtolower($e->getMessage());

            return ['ok' => false, 'message' => match (true) {
                str_contains($why, '401') || str_contains($why, 'key not found') || str_contains($why, 'unauthorized') => 'Brevo didn’t accept this API key. Create a new one under SMTP & API → API keys.',
                str_contains($why, 'sender') || str_contains($why, 'from') => 'Brevo refused the send-from address. Add and verify it (or its domain) under Senders, domains & dedicated IPs.',
                str_contains($why, 'ip') && str_contains($why, 'authoris') => 'Brevo blocked this server’s address. In Brevo → Security → Authorised IPs, allow it or turn the check off.',
                str_contains($why, 'timeout') || str_contains($why, 'resolve') || str_contains($why, 'connect') => 'We couldn’t reach Brevo from the server. Try again in a minute.',
                default => 'The email didn’t send: '.mb_substr($e->getMessage(), 0, 160),
            }];
        }

        return ['ok' => true, 'message' => "Sent a test email through Brevo to {$staff->email}. Check the inbox (and spam)."];
    }

    /** @return array{ok: bool, message: string} */
    private function testGitHub(string $repo, string $token, string $workflow): array
    {
        if ($repo === '' || $token === '') {
            return ['ok' => false, 'message' => 'Add the repository and the token first.'];
        }
        $r = Http::timeout(10)->withToken($token)->acceptJson()->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
            ->get("https://api.github.com/repos/{$repo}/actions/workflows/".rawurlencode($workflow));

        return $r->successful()
            ? ['ok' => true, 'message' => 'Connected: GitHub found the cell-building workflow.']
            : ['ok' => false, 'message' => $r->status() === 404 ? 'GitHub can’t see that repository or workflow with this token.' : 'GitHub didn’t accept this token.'];
    }

    /** @return array{ok: bool, message: string} */
    private function testPaystack(string $secret): array
    {
        if ($secret === '') {
            return ['ok' => false, 'message' => 'Add the secret key first.'];
        }
        $r = Http::timeout(10)->withToken($secret)->acceptJson()->get('https://api.paystack.co/balance');

        return $r->successful()
            ? ['ok' => true, 'message' => str_starts_with($secret, 'sk_test_') ? 'Connected (test key: no money moves).' : 'Connected.']
            : ['ok' => false, 'message' => 'Paystack didn’t accept this key. Copy it again from the dashboard.'];
    }

    /** @return array{ok: bool, message: string} */
    private function testStripe(string $secret): array
    {
        if ($secret === '') {
            return ['ok' => false, 'message' => 'Add the secret key first.'];
        }
        $r = Http::timeout(10)->withToken($secret)->acceptJson()->get('https://api.stripe.com/v1/balance');

        return $r->successful()
            ? ['ok' => true, 'message' => str_starts_with($secret, 'sk_test_') || str_starts_with($secret, 'rk_test_') ? 'Connected (test key: no real money moves).' : 'Connected.']
            : ['ok' => false, 'message' => 'Stripe didn’t accept this key. Copy it again from the dashboard.'];
    }

    private function effective(string $key): string
    {
        $row = PlatformSetting::query()->find($key);
        if ($row !== null) {
            return $row->value;
        }
        $fromServer = $this->serverValue($key);
        if ($fromServer !== '') {
            return $fromServer;
        }
        [$group, $field] = explode('.', $key, 2);
        foreach (PlatformKeys::groups()[$group]['fields'] ?? [] as $f) {
            if ($f['key'] === $field && isset($f['default'])) {
                return (string) $f['default'];
            }
        }

        return '';
    }

    private function serverValue(string $key): string
    {
        $path = PlatformConfig::MAP[$key][0] ?? null;
        $value = $path !== null ? $this->config->get($path) : null;

        return is_string($value) ? $value : '';
    }

    /** @return array{ok: bool, message: string} */
    private function testMicrosoft(string $clientId, string $secret, string $tenant): array
    {
        if ($clientId === '' || $secret === '') {
            return ['ok' => false, 'message' => 'Add the client ID and client secret first.'];
        }
        if (in_array(strtolower($tenant), ['', 'common', 'organizations', 'consumers'], true)) {
            // App-only tokens need one directory, so a multi-company app can only be checked when someone connects.
            return ['ok' => true, 'message' => 'Both are set. Microsoft checks the secret the first time someone connects; if that fails, check the redirect addresses and the secret’s value.'];
        }
        $response = Http::asForm()->timeout(10)->post('https://login.microsoftonline.com/'.rawurlencode($tenant).'/oauth2/v2.0/token', [
            'client_id' => $clientId, 'client_secret' => $secret, 'grant_type' => 'client_credentials', 'scope' => 'https://graph.microsoft.com/.default',
        ]);

        return $response->successful()
            ? ['ok' => true, 'message' => 'Microsoft accepted the client ID and secret.']
            : ['ok' => false, 'message' => 'Microsoft didn’t accept the client ID or secret. Copy the secret’s value (not its ID) again.'];
    }

    /** @return array{ok: bool, message: string} */
    private function testMeta(string $appId, string $secret): array
    {
        if ($appId === '' || $secret === '') {
            return ['ok' => false, 'message' => 'Add the App ID and App secret first.'];
        }
        $response = Http::acceptJson()->timeout(10)->get('https://graph.facebook.com/'.$this->config->get('uwh.inbox.whatsapp.graph_version').'/'.rawurlencode($appId), [
            'fields' => 'id,name', 'access_token' => "{$appId}|{$secret}",
        ]);

        return $response->successful()
            ? ['ok' => true, 'message' => 'Meta accepted the app “'.(string) $response->json('name', $appId).'”.']
            : ['ok' => false, 'message' => 'Meta didn’t accept that App ID and secret.'];
    }

    /** @return array{ok: bool, message: string} */
    private function testAi(string $key): array
    {
        if ($key === '') {
            return ['ok' => false, 'message' => 'Add the API key first.'];
        }
        $response = Http::acceptJson()->timeout(10)->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])
            ->get(rtrim((string) $this->config->get('uwh.ai.anthropic_url'), '/').'/models');

        return $response->successful()
            ? ['ok' => true, 'message' => 'The AI key works.']
            : ['ok' => false, 'message' => $response->status() === 401 ? 'That AI key wasn’t accepted.' : 'The AI service answered with an error ('.$response->status().').'];
    }

    /** @return array{ok: bool, message: string} */
    private function testTranscribe(string $url, string $key): array
    {
        if ($url === '') {
            return ['ok' => false, 'message' => 'Add the service address first.'];
        }
        $request = Http::acceptJson()->timeout(10);
        if ($key !== '') {
            $request = $request->withToken($key);
        }
        $response = $request->get(rtrim($url, '/').'/models');

        return $response->successful()
            ? ['ok' => true, 'message' => 'The voice-to-text service answered.']
            : ['ok' => false, 'message' => $response->status() === 401 ? 'That key wasn’t accepted.' : 'The service answered with an error ('.$response->status().').'];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Integrations\Catalogue\Catalogue;
use App\Modules\Integrations\Catalogue\KeyProvider;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Integrations\Contracts\IntegrationSource;
use App\Modules\Integrations\Models\Connection;
use App\Modules\Integrations\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Mail\Message;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The Integrations page (ADR-0043): what can be connected, what is, and
 * connecting with keys. Keys are tested with the provider before they are
 * saved, so nothing half-works; a later failed test keeps them so they can
 * be fixed.
 */
final readonly class Connections
{
    public function __construct(
        private Catalogue $catalogue,
        private IntegrationsAccess $access,
        private AuditTrail $audit,
        private CompanyMail $mail,
        private Container $container,
        private ConnectionInterface $db,
    ) {}

    /**
     * Every entry with its connections, for the page.
     *
     * @return array{categories: list<array{key: string, name: string, summary: string}>, entries: list<array<string, mixed>>, manage: array{group: bool, companies: list<string>}}
     */
    public function page(): array
    {
        $sources = $this->sources();
        $availability = [];
        $managed = [];
        foreach ($sources as $source) {
            $availability += $source->availability();
            foreach ($source->connections() as $row) {
                $managed[$row['provider']][] = $row + ['mode' => null, 'last_tested_at' => null, 'settings' => []];
            }
        }

        $stored = $this->visibleConnections();
        $entries = [];
        foreach ($this->catalogue->allKeyed() as $key => $provider) {
            $entries[] = $provider->definition() + [
                'key' => $key,
                'category' => $provider->category(),
                'connect' => 'keys',
                'available' => true,
                'connections' => array_values(array_map(fn (Connection $c): array => self::present($c), array_filter($stored, fn (Connection $c): bool => $c->provider === $key))),
            ];
        }
        foreach ($this->catalogue->others() as $entry) {
            $key = (string) $entry['key'];
            $available = ($entry['connect'] ?? '') !== 'soon' && ($availability[$key] ?? true);
            $entries[] = $entry + [
                'available' => $available,
                'unavailable_reason' => ! $available && ($entry['connect'] ?? '') !== 'soon' ? 'Not switched on yet. Ask us to switch it on, or use another option for now.' : null,
                'dashboard_url' => $entry['dashboard_url'] ?? null,
                'connections' => $managed[$key] ?? [],
            ];
        }

        $order = array_keys(Catalogue::CATEGORIES);
        usort($entries, fn (array $a, array $b): int => array_search($a['category'], $order, true) <=> array_search($b['category'], $order, true));

        return [
            'categories' => array_map(fn (string $key, array $c): array => ['key' => $key] + $c, array_keys(Catalogue::CATEGORIES), Catalogue::CATEGORIES),
            'entries' => $entries,
            'manage' => ['group' => $this->access->can(Permissions::MANAGE, null), 'companies' => $this->access->managedCompanies()],
        ];
    }

    /**
     * Tests the keys with the provider and, when they work, saves them.
     * Leave a secret empty to keep the one saved before.
     *
     * @param  array<string, string>  $values
     * @return array<string, mixed>
     */
    public function save(string $providerKey, ?string $companyId, array $values): array
    {
        $provider = $this->provider($providerKey);
        $this->access->assertManage($companyId);

        $existing = Connection::query()->where('provider', $providerKey)
            ->when($companyId === null, fn ($q) => $q->whereNull('company_id'), fn ($q) => $q->where('company_id', $companyId))->first();
        $values = $this->mergeSecrets($provider, $values, $existing);

        $problems = $provider->problems($values);
        if ($problems !== []) {
            throw ValidationException::withMessages(array_combine(array_map(fn (string $k): string => "values.{$k}", array_keys($problems)), array_values($problems)));
        }

        $result = $provider->check($values);
        if (! $result->ok) {
            throw new ProblemException(422, 'connection-failed', 'That didn’t connect', $result->message, ['checked' => false]);
        }

        $connection = $this->db->transaction(function () use ($provider, $companyId, $values, $existing, $result): Connection {
            $connection = $existing ?? new Connection(['company_id' => $companyId, 'provider' => $provider->key(), 'created_by' => $this->access->userId()]);
            $connection->fill([
                'category' => $provider->category(),
                'status' => Connection::STATUS_CONNECTED,
                'mode' => $provider->mode($values),
                'credentials' => $values,
                'settings' => $provider->publicValues($values),
                'last_tested_at' => Carbon::now(),
                'last_error' => null,
            ])->save();

            $replaced = [];
            if ($provider->category() === 'email_out') {
                // One way of sending email per company (or for the group).
                $others = Connection::query()->where('category', 'email_out')->where('id', '!=', $connection->id)
                    ->when($companyId === null, fn ($q) => $q->whereNull('company_id'), fn ($q) => $q->where('company_id', $companyId))->get();
                foreach ($others as $other) {
                    $replaced[] = $other->provider;
                    $other->delete();
                }
            }

            $this->audit->record('integrations.connection.saved', 'integration_connection', $connection->id, $companyId, [
                'after' => ['provider' => $provider->key(), 'mode' => $connection->mode, 'settings' => $connection->settings, 'replaced' => $replaced, 'result' => $result->message],
            ]);

            return $connection;
        });

        return self::present($connection) + ['message' => $result->message];
    }

    /**
     * Tests saved keys again.
     *
     * @return array<string, mixed>
     */
    public function retest(string $id): array
    {
        $connection = $this->find($id);
        $this->access->assertManage($connection->company_id);
        $result = $this->provider($connection->provider)->check($connection->credentials);
        $connection->fill([
            'status' => $result->ok ? Connection::STATUS_CONNECTED : Connection::STATUS_FAILED,
            'last_tested_at' => Carbon::now(),
            'last_error' => $result->ok ? null : mb_substr($result->message, 0, 300),
        ])->save();
        $this->audit->record('integrations.connection.tested', 'integration_connection', $connection->id, $connection->company_id, ['after' => ['ok' => $result->ok, 'result' => $result->message]]);

        return self::present($connection) + ['message' => $result->message];
    }

    public function remove(string $id): void
    {
        $connection = $this->find($id);
        $this->access->assertManage($connection->company_id);
        $this->db->transaction(function () use ($connection): void {
            $connection->delete();
            $this->audit->record('integrations.connection.removed', 'integration_connection', $connection->id, $connection->company_id, ['before' => ['provider' => $connection->provider]]);
        });
    }

    /** Sends a short test email to the signed-in person, the way the company sends. */
    public function sendTestEmail(?string $companyId): string
    {
        $this->access->assertManage($companyId);
        $to = $this->access->email() ?? throw new ProblemException(422, 'no-email', 'No email address', 'Add an email address to your profile first, so we have somewhere to send the test.');
        $from = $this->mail->from($companyId);
        try {
            $this->mail->mailer($companyId)->raw(
                "This is a test from Unified Work Hub.\n\nIf you can read this, quotes, invoices and reminders will reach your clients this way.",
                function (Message $message) use ($to, $from): void {
                    $message->to($to)->subject('Test email from Unified Work Hub');
                    if ($from !== null) {
                        $message->from($from['address'], $from['name']);
                    }
                },
            );
        } catch (\Throwable $e) {
            report($e);
            throw new ProblemException(422, 'send-failed', 'The test email didn’t send', 'The mail server refused it: '.mb_substr($e->getMessage(), 0, 160));
        }
        $this->audit->record('integrations.email.test-sent', null, null, $companyId, ['after' => ['to' => $to]]);

        return $to;
    }

    /** @return array<string, mixed> */
    public static function present(Connection $c): array
    {
        return [
            'id' => $c->id,
            'company_id' => $c->company_id,
            'status' => $c->status === Connection::STATUS_CONNECTED ? 'connected' : 'needs_attention',
            'label' => self::label($c),
            'detail' => $c->last_error,
            'mode' => $c->mode,
            'settings' => $c->settings,
            'last_tested_at' => $c->last_tested_at?->toIso8601String(),
        ];
    }

    private static function label(Connection $c): string
    {
        $s = $c->settings;
        foreach (['from_address', 'merchant_id', 'site_code', 'domain', 'host'] as $key) {
            if (isset($s[$key]) && is_string($s[$key]) && $s[$key] !== '') {
                return $s[$key];
            }
        }

        return $c->mode === 'test' ? 'Test keys' : 'Live keys';
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    private function mergeSecrets(KeyProvider $provider, array $values, ?Connection $existing): array
    {
        $out = [];
        foreach ($provider->fields() as $field) {
            $key = (string) $field['key'];
            $value = trim((string) ($values[$key] ?? ''));
            if ($value === '' && ($field['kind'] ?? '') === 'secret' && $existing !== null) {
                $value = $existing->credentials[$key] ?? '';
            }
            if ($value === '' && isset($field['default'])) {
                $value = (string) $field['default'];
            }
            $out[$key] = $value;
        }

        return $out;
    }

    private function provider(string $key): KeyProvider
    {
        return $this->catalogue->keyed($key) ?? throw new ProblemException(404, 'not-found', 'Not found', 'We don’t connect to that yet.');
    }

    private function find(string $id): Connection
    {
        $connection = Connection::query()->find($id);
        if ($connection === null || ! $this->access->canSee($connection->company_id)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That connection isn’t in a company you can see.');
        }

        return $connection;
    }

    /** @return list<Connection> */
    private function visibleConnections(): array
    {
        $companies = $this->access->visibleCompanies();
        $group = $this->access->seesGroup();
        if ($companies === [] && ! $group) {
            return [];
        }

        return array_values(Connection::query()
            ->where(fn ($q) => $q->when($group, fn ($q) => $q->whereNull('company_id'))->orWhereIn('company_id', $companies))
            ->orderBy('created_at')->get()->all());
    }

    /** @return list<IntegrationSource> */
    private function sources(): array
    {
        $out = [];
        foreach ($this->container->tagged(IntegrationSource::TAG) as $source) {
            if ($source instanceof IntegrationSource) {
                $out[] = $source;
            }
        }

        return $out;
    }
}

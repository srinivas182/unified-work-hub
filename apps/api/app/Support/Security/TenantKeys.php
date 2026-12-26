<?php

declare(strict_types=1);

namespace App\Support\Security;

use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Per-workspace data keys (Sprint 54C, ADR-0153): envelope encryption.
 *
 * Each workspace has its own random 256-bit data key, kept in `tenant_keys`
 * only after being wrapped with AES-256-GCM under the key-encryption key
 * (`UWH_DATA_KEK`, held outside the database and separate from APP_KEY). The
 * wrapping is bound to the workspace and version, so a wrapped key copied to
 * another workspace won't open. Rotating adds a new version; older versions
 * stay until `security:reencrypt` has moved every value onto the new one.
 */
final class TenantKeys
{
    /** @var array<string, string> raw keys for this process, by "group:version" */
    private static array $cache = [];

    public function __construct(private readonly TenantContextManager $tenancy) {}

    public static function enabled(): bool
    {
        return self::kek() !== null;
    }

    /** @return array{version: int, key: string} the current key, made on first use */
    public function current(string $groupId): array
    {
        $row = $this->asWorkspace($groupId, fn () => DB::table('tenant_keys')->where('group_id', $groupId)->orderByDesc('version')->first(['version', 'wrapped_key']));
        if ($row === null) {
            return $this->rotate($groupId);
        }

        return ['version' => (int) $row->version, 'key' => $this->unwrapCached($groupId, (int) $row->version, (string) $row->wrapped_key)];
    }

    public function version(string $groupId, int $version): string
    {
        $cached = self::$cache[$groupId.':'.$version] ?? null;
        if ($cached !== null) {
            return $cached;
        }
        $wrapped = $this->asWorkspace($groupId, fn () => DB::table('tenant_keys')->where('group_id', $groupId)->where('version', $version)->value('wrapped_key'));
        if (! is_string($wrapped)) {
            throw new RuntimeException("No data key version {$version} for this workspace.");
        }

        return $this->unwrapCached($groupId, $version, $wrapped);
    }

    /** @return array{version: int, key: string} a new current key */
    public function rotate(string $groupId): array
    {
        return $this->asWorkspace($groupId, function () use ($groupId): array {
            return DB::transaction(function () use ($groupId): array {
                // One maker at a time per workspace; the primary key also refuses a duplicate version.
                if (DB::getDriverName() === 'pgsql') {
                    DB::select('select pg_advisory_xact_lock(hashtext(?))', ['tenant-key:'.$groupId]);
                }
                $latest = (int) DB::table('tenant_keys')->where('group_id', $groupId)->max('version');
                $version = $latest + 1;
                $key = random_bytes(32);
                DB::table('tenant_keys')->insert(['group_id' => $groupId, 'version' => $version, 'wrapped_key' => self::wrap($key, $groupId, $version), 'created_at' => now()]);
                self::$cache[$groupId.':'.$version] = $key;

                return ['version' => $version, 'key' => $key];
            });
        });
    }

    /** Forget keys held in memory (tests, long-running workers after a rotation). */
    public static function flush(): void
    {
        self::$cache = [];
    }

    public static function wrap(string $key, string $groupId, int $version): string
    {
        $kek = self::kek() ?? throw new RuntimeException('UWH_DATA_KEK is not set.');
        $nonce = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($key, 'aes-256-gcm', $kek, OPENSSL_RAW_DATA, $nonce, $tag, "uwh-dek|{$groupId}|{$version}");
        if ($ct === false) {
            throw new RuntimeException('Could not wrap the data key.');
        }

        return 'kw1:'.base64_encode($nonce.$tag.$ct);
    }

    public static function unwrap(string $wrapped, string $groupId, int $version): string
    {
        $kek = self::kek() ?? throw new RuntimeException('UWH_DATA_KEK is not set.');
        $raw = str_starts_with($wrapped, 'kw1:') ? base64_decode(substr($wrapped, 4), true) : false;
        if ($raw === false || strlen($raw) < 29) {
            throw new RuntimeException('A wrapped data key is damaged.');
        }
        $key = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $kek, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), "uwh-dek|{$groupId}|{$version}");
        if ($key === false) {
            throw new RuntimeException('A data key could not be opened: wrong key-encryption key, or it belongs to another workspace.');
        }

        return $key;
    }

    private function unwrapCached(string $groupId, int $version, string $wrapped): string
    {
        return self::$cache[$groupId.':'.$version] ??= self::unwrap($wrapped, $groupId, $version);
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    private function asWorkspace(string $groupId, \Closure $callback): mixed
    {
        if ($this->tenancy->current()?->groupId === $groupId) {
            return $callback();
        }

        return $this->tenancy->run(new TenantContext($groupId), $callback);
    }

    private static function kek(): ?string
    {
        $value = (string) config('uwh.keys.data_kek');
        if ($value === '') {
            return null;
        }
        $raw = base64_decode(str_starts_with($value, 'base64:') ? substr($value, 7) : $value, true);

        return is_string($raw) && strlen($raw) === 32 ? $raw : throw new RuntimeException('UWH_DATA_KEK must be 32 bytes, base64-encoded.');
    }
}

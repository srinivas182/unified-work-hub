<?php

declare(strict_types=1);

namespace App\Support\Security;

use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * Eloquent cast: encrypts a value with its workspace's own data key (Sprint
 * 54C, ADR-0153). Use `TenantEncrypted::class` for text and
 * `TenantEncrypted::class.':array'` for arrays.
 *
 * Stored as `tk1:<version>:<base64 nonce|tag|ciphertext>`, AES-256-GCM, with
 * the workspace id as additional data, so a value copied into another
 * workspace's row won't open. Values written before this (Laravel's
 * APP_KEY encryption) still read, and become per-workspace on the next save
 * or when `security:reencrypt` runs. Without `UWH_DATA_KEK` it behaves like
 * Laravel's `encrypted` cast.
 *
 * @implements CastsAttributes<mixed, mixed>
 */
final readonly class TenantEncrypted implements CastsAttributes
{
    private bool $array;

    public function __construct(string $kind = 'string')
    {
        $this->array = $kind === 'array';
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }
        $plain = str_starts_with((string) $value, 'tk1:')
            ? self::decrypt((string) $value, self::group($attributes))
            : Crypt::decryptString((string) $value);

        return $this->array ? json_decode($plain, true, 512, JSON_THROW_ON_ERROR) : $plain;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }
        $plain = $this->array ? json_encode($value, JSON_THROW_ON_ERROR) : (string) $value;
        // A new row gets its workspace when it's saved, so fall back to the workspace we're working in.
        $group = $attributes['group_id'] ?? app(TenantContextManager::class)->current()?->groupId;

        return TenantKeys::enabled() && is_string($group) && $group !== ''
            ? self::encrypt($plain, $group)
            : Crypt::encryptString($plain);
    }

    public static function encrypt(string $plain, string $groupId): string
    {
        ['version' => $version, 'key' => $key] = app(TenantKeys::class)->current($groupId);
        $nonce = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $groupId);
        if ($ct === false) {
            throw new RuntimeException('Could not encrypt the value.');
        }

        return "tk1:{$version}:".base64_encode($nonce.$tag.$ct);
    }

    public static function decrypt(string $stored, string $groupId): string
    {
        $parts = explode(':', $stored, 3);
        $raw = count($parts) === 3 ? base64_decode($parts[2], true) : false;
        if ($raw === false || strlen($raw) < 28 || ! ctype_digit($parts[1])) {
            throw new RuntimeException('An encrypted value is damaged.');
        }
        $key = app(TenantKeys::class)->version($groupId, (int) $parts[1]);
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $groupId);
        if ($plain === false) {
            SecurityAlerts::raise('keys.decrypt_failed', 'critical', 'An encrypted value failed its integrity check: it was changed or copied between workspaces', [], $groupId);
            throw new RuntimeException('An encrypted value could not be opened: it belongs to another workspace or was changed.');
        }

        return $plain;
    }

    /** The version a stored value uses, or null for an older APP_KEY value. */
    public static function versionOf(?string $stored): ?int
    {
        return $stored !== null && preg_match('/^tk1:(\d+):/', $stored, $m) === 1 ? (int) $m[1] : null;
    }

    /** @param array<string, mixed> $attributes */
    private static function group(array $attributes): string
    {
        $group = $attributes['group_id'] ?? null;

        return is_string($group) && $group !== '' ? $group : throw new RuntimeException('A workspace-encrypted value needs its workspace.');
    }
}

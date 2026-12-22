<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * A pretend device that makes and uses a passkey (ES256, "none" attestation),
 * so tests run the real WebAuthn checks end to end.
 */
final class FakePasskey
{
    public readonly string $credentialId;

    private \OpenSSLAsymmetricKey $key;

    private int $counter = 0;

    public function __construct(private readonly string $rpId, private readonly string $origin)
    {
        $this->credentialId = random_bytes(16);
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($key === false) {
            throw new \RuntimeException('No EC key.');
        }
        $this->key = $key;
    }

    public function id(): string
    {
        return self::b64($this->credentialId);
    }

    /**
     * Answer to registration options.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function create(array $options): array
    {
        $details = openssl_pkey_get_details($this->key);
        $ec = is_array($details) ? $details['ec'] : [];
        $cose = self::cbor(new CborMap([[1, 2], [3, -7], [-1, 1], [-2, new CborBytes(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT))], [-3, new CborBytes(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT))]]));
        $authData = hash('sha256', $this->rpId, true).chr(0x45).pack('N', $this->counter)
            .str_repeat("\0", 16).pack('n', strlen($this->credentialId)).$this->credentialId.$cose;
        $attestation = self::cbor(new CborMap([['fmt', 'none'], ['attStmt', new CborMap([])], ['authData', new CborBytes($authData)]]));
        $clientData = json_encode(['type' => 'webauthn.create', 'challenge' => (string) $options['challenge'], 'origin' => $this->origin], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return [
            'id' => $this->id(), 'rawId' => $this->id(), 'type' => 'public-key',
            'response' => ['clientDataJSON' => self::b64($clientData), 'attestationObject' => self::b64($attestation), 'transports' => ['internal']],
        ];
    }

    /**
     * Answer to sign-in options.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function get(array $options, string $userId): array
    {
        $this->counter++;
        $authData = hash('sha256', $this->rpId, true).chr(0x05).pack('N', $this->counter);
        $clientData = json_encode(['type' => 'webauthn.get', 'challenge' => (string) $options['challenge'], 'origin' => $this->origin], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return [
            'id' => $this->id(), 'rawId' => $this->id(), 'type' => 'public-key',
            'response' => [
                'clientDataJSON' => self::b64($clientData),
                'authenticatorData' => self::b64($authData),
                'signature' => self::b64((string) $signature),
                'userHandle' => self::b64($userId),
            ],
        ];
    }

    public static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function cbor(mixed $value): string
    {
        return match (true) {
            is_int($value) && $value >= 0 => self::head(0, $value),
            is_int($value) => self::head(1, -1 - $value),
            $value instanceof CborBytes => self::head(2, strlen($value->bytes)).$value->bytes,
            is_string($value) => self::head(3, strlen($value)).$value,
            $value instanceof CborMap => self::head(5, count($value->pairs)).implode('', array_map(fn (array $p): string => self::cbor($p[0]).self::cbor($p[1]), $value->pairs)),
            default => throw new \InvalidArgumentException('Unsupported CBOR value.'),
        };
    }

    private static function head(int $major, int $length): string
    {
        $m = $major << 5;

        return match (true) {
            $length < 24 => chr($m | $length),
            $length < 256 => chr($m | 24).chr($length),
            $length < 65536 => chr($m | 25).pack('n', $length),
            default => chr($m | 26).pack('N', $length),
        };
    }
}

/** @internal */
final readonly class CborBytes
{
    public function __construct(public string $bytes) {}
}

/** @internal */
final readonly class CborMap
{
    /** @param list<array{0: int|string, 1: mixed}> $pairs */
    public function __construct(public array $pairs) {}
}

<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\User;
use Illuminate\Contracts\Cache\Repository as Cache;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Passkeys (WebAuthn) — Sprint 3 groundwork behind the `passkeys` feature flag.
 * Creates registration options bound to this web address; verifying the
 * device's answer and signing in with a passkey follow in a later sprint.
 */
final readonly class PasskeyService
{
    private const TIMEOUT_MS = 120_000;

    public function __construct(private Cache $cache) {}

    /** @return array<string, mixed> WebAuthn PublicKeyCredentialCreationOptions (JSON form). */
    public function registrationOptions(User $user, string $host): array
    {
        $challenge = random_bytes(32);
        $this->cache->put('passkey-challenge:'.$user->id, bin2hex($challenge), (int) (self::TIMEOUT_MS / 1000));

        $options = PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create('Unified Work Hub', $host),
            PublicKeyCredentialUserEntity::create((string) ($user->email ?? $user->phone), $user->id, $user->name),
            $challenge,
            [PublicKeyCredentialParameters::createPk(-7), PublicKeyCredentialParameters::createPk(-257)], // ES256, RS256
            AuthenticatorSelectionCriteria::create(userVerification: 'required', residentKey: 'preferred'),
            'none',
            [],
            self::TIMEOUT_MS,
        );

        $serializer = (new WebauthnSerializerFactory(AttestationStatementSupportManager::create()))->create();

        /** @var array<string, mixed> */
        return json_decode($serializer->serialize($options, 'json'), true, 16, JSON_THROW_ON_ERROR);
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Security;

use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * The WebAuthn ceremonies, for passkeys anywhere that isn't a workspace
 * (HQ, Sprint 54A-2). Every passkey needs the device to check it's the person
 * (user verification), and is tied to one web address and its origin, so a
 * lookalike site can't use it.
 */
final readonly class WebAuthn
{
    public const TIMEOUT_MS = 120_000;

    /**
     * @param  list<string>  $excludeIds  base64url credential ids already registered
     * @return array{json: string, options: array<string, mixed>}
     */
    public static function creationOptions(string $rpName, string $host, string $userHandle, string $userName, string $displayName, array $excludeIds): array
    {
        $options = PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create($rpName, $host),
            PublicKeyCredentialUserEntity::create($userName, $userHandle, $displayName),
            random_bytes(32),
            [PublicKeyCredentialParameters::createPk(-7), PublicKeyCredentialParameters::createPk(-257)], // ES256, RS256
            AuthenticatorSelectionCriteria::create(userVerification: 'required', residentKey: 'required'),
            'none',
            array_map(static fn (string $id): PublicKeyCredentialDescriptor => PublicKeyCredentialDescriptor::create('public-key', self::decode($id)), $excludeIds),
            self::TIMEOUT_MS,
        );

        return self::pack($options);
    }

    /** @return array{json: string, options: array<string, mixed>} */
    public static function requestOptions(string $host): array
    {
        return self::pack(PublicKeyCredentialRequestOptions::create(random_bytes(32), $host, [], 'required', self::TIMEOUT_MS));
    }

    /**
     * Checks a new passkey; throws if it doesn't check out.
     *
     * @param  array<string, mixed>  $credential
     */
    public static function verifyCreation(string $optionsJson, array $credential, string $host, string $origin): CredentialRecord
    {
        $options = self::serializer()->deserialize($optionsJson, PublicKeyCredentialCreationOptions::class, 'json');
        $response = self::credential($credential)->response;
        if (! $options instanceof PublicKeyCredentialCreationOptions || ! $response instanceof AuthenticatorAttestationResponse) {
            throw new \InvalidArgumentException('Not a registration answer.');
        }

        return AuthenticatorAttestationResponseValidator::create(self::ceremonies($host, $origin)->creationCeremony())->check($response, $options, $host);
    }

    /**
     * Checks a sign-in answer against a stored record; returns the updated record or throws.
     *
     * @param  array<string, mixed>  $credential
     */
    public static function verifyRequest(string $optionsJson, array $credential, string $recordJson, string $host, string $origin): CredentialRecord
    {
        $options = self::serializer()->deserialize($optionsJson, PublicKeyCredentialRequestOptions::class, 'json');
        $record = self::serializer()->deserialize($recordJson, CredentialRecord::class, 'json');
        $response = self::credential($credential)->response;
        if (! $options instanceof PublicKeyCredentialRequestOptions || ! $record instanceof CredentialRecord || ! $response instanceof AuthenticatorAssertionResponse) {
            throw new \InvalidArgumentException('Not a sign-in answer.');
        }

        return AuthenticatorAssertionResponseValidator::create(self::ceremonies($host, $origin)->requestCeremony())
            ->check($record, $response, $options, $host, $response->userHandle);
    }

    public static function serialize(CredentialRecord $record): string
    {
        return self::serializer()->serialize($record, 'json');
    }

    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function decode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }

    /** @param array<string, mixed> $credential */
    private static function credential(array $credential): PublicKeyCredential
    {
        $out = self::serializer()->deserialize(json_encode($credential, JSON_THROW_ON_ERROR), PublicKeyCredential::class, 'json');
        if (! $out instanceof PublicKeyCredential) {
            throw new \InvalidArgumentException('Not a passkey answer.');
        }

        return $out;
    }

    /** @return array{json: string, options: array<string, mixed>} */
    private static function pack(object $options): array
    {
        $json = self::serializer()->serialize($options, 'json');
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($json, true, 16, JSON_THROW_ON_ERROR);

        return ['json' => $json, 'options' => $decoded];
    }

    private static function ceremonies(string $host, string $origin): CeremonyStepManagerFactory
    {
        $factory = new CeremonyStepManagerFactory;
        $factory->setAllowedOrigins([rtrim($origin, '/')]);
        if (str_starts_with($origin, 'http://')) {
            $factory->setSecuredRelyingPartyId([$host]); // local development over http
        }

        return $factory;
    }

    private static function serializer(): SerializerInterface
    {
        return (new WebauthnSerializerFactory(AttestationStatementSupportManager::create()))->create();
    }
}

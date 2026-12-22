<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Models\Passkey;
use App\Modules\Identity\Models\User;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Str;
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
 * Passkeys (WebAuthn): sign in with a fingerprint, face or device PIN
 * (groundwork in Sprint 3, finished in Sprint 20D; ADR-0039).
 *
 * A passkey belongs to the web address it was made on. We keep only the
 * public key; the private key never leaves the person's device. Signing in
 * with a passkey needs the device to check it's the person (user
 * verification), so it counts as two-step sign-in on its own.
 */
final readonly class PasskeyService
{
    public const MAX_PER_PERSON = 10;

    private const TIMEOUT_MS = 120_000;

    public function __construct(private Cache $cache, private AuditTrail $audit) {}

    /** @return array<string, mixed> WebAuthn PublicKeyCredentialCreationOptions (JSON form). */
    public function registrationOptions(User $user, string $host): array
    {
        $existing = Passkey::query()->where('user_id', $user->id)->where('rp_id', $host)->pluck('credential_id')
            ->map(fn (string $id): PublicKeyCredentialDescriptor => PublicKeyCredentialDescriptor::create('public-key', self::fromBase64Url($id)))
            ->all();

        $options = PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create('Unified Work Hub', $host),
            PublicKeyCredentialUserEntity::create((string) ($user->email ?? $user->phone), $user->id, $user->name),
            random_bytes(32),
            [PublicKeyCredentialParameters::createPk(-7), PublicKeyCredentialParameters::createPk(-257)], // ES256, RS256
            AuthenticatorSelectionCriteria::create(userVerification: 'required', residentKey: 'required'),
            'none',
            array_values($existing),
            self::TIMEOUT_MS,
        );
        $json = $this->serializer()->serialize($options, 'json');
        $this->cache->put($this->registrationKey($user->id), $json, (int) (self::TIMEOUT_MS / 1000));

        /** @var array<string, mixed> */
        return json_decode($json, true, 16, JSON_THROW_ON_ERROR);
    }

    /**
     * Checks the device's answer and saves the passkey.
     *
     * @param  array<string, mixed>  $credential  the browser's PublicKeyCredential, as JSON
     */
    public function register(User $user, array $credential, string $name, string $host): Passkey
    {
        $optionsJson = $this->cache->pull($this->registrationKey($user->id));
        if (! is_string($optionsJson)) {
            throw new ProblemException(409, 'passkey-expired', 'Please try again', 'Too much time passed. Start adding the passkey again.');
        }
        if (Passkey::query()->where('user_id', $user->id)->count() >= self::MAX_PER_PERSON) {
            throw new ProblemException(422, 'passkey-limit', 'Too many passkeys', 'You already have '.self::MAX_PER_PERSON.' passkeys. Remove one you no longer use first.');
        }

        try {
            $options = $this->serializer()->deserialize($optionsJson, PublicKeyCredentialCreationOptions::class, 'json');
            $publicKeyCredential = $this->serializer()->deserialize(json_encode($credential, JSON_THROW_ON_ERROR), PublicKeyCredential::class, 'json');
            $response = $publicKeyCredential->response;
            if (! $options instanceof PublicKeyCredentialCreationOptions || ! $response instanceof AuthenticatorAttestationResponse) {
                throw new \InvalidArgumentException('Not a registration answer.');
            }
            $record = AuthenticatorAttestationResponseValidator::create($this->ceremonies($host)->creationCeremony())
                ->check($response, $options, $host);
        } catch (\Throwable) {
            throw new ProblemException(422, 'passkey-failed', 'That didn’t work', 'Your device’s answer couldn’t be checked. Try again, or use another device.');
        }

        $passkey = Passkey::query()->create([
            'user_id' => $user->id,
            'rp_id' => $host,
            'name' => $name,
            'credential_id' => self::toBase64Url($record->publicKeyCredentialId),
            'public_key' => self::toBase64Url($record->credentialPublicKey),
            'sign_count' => $record->counter,
            'transports' => $record->transports,
            'aaguid' => $record->aaguid->toRfc4122(),
            'record' => $this->serializer()->serialize($record, 'json'),
        ]);
        $this->audit->record('identity.passkey.added', 'person', $user->id, changes: ['name' => $name], actorId: $user->id, actorName: $user->name);

        return $passkey;
    }

    /**
     * Options for signing in with any passkey made on this web address.
     *
     * @return array{ticket: string, options: array<string, mixed>}
     */
    public function signInOptions(string $host): array
    {
        $options = PublicKeyCredentialRequestOptions::create(random_bytes(32), $host, [], 'required', self::TIMEOUT_MS);
        $json = $this->serializer()->serialize($options, 'json');
        $ticket = Str::random(40);
        $this->cache->put($this->signInKey($ticket), $json, (int) (self::TIMEOUT_MS / 1000));

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($json, true, 16, JSON_THROW_ON_ERROR);

        return ['ticket' => $ticket, 'options' => $decoded];
    }

    /**
     * The person whose passkey answered, or null. Never says why it failed.
     *
     * @param  array<string, mixed>  $credential
     */
    public function signIn(string $ticket, array $credential, string $host): ?User
    {
        $optionsJson = $this->cache->pull($this->signInKey($ticket));
        $id = $credential['id'] ?? null;
        if (! is_string($optionsJson) || ! is_string($id)) {
            return null;
        }
        $passkey = Passkey::query()->where('credential_id', $id)->where('rp_id', $host)->whereNotNull('record')->first();
        if ($passkey === null || $passkey->record === null) {
            return null;
        }

        try {
            $options = $this->serializer()->deserialize($optionsJson, PublicKeyCredentialRequestOptions::class, 'json');
            $publicKeyCredential = $this->serializer()->deserialize(json_encode($credential, JSON_THROW_ON_ERROR), PublicKeyCredential::class, 'json');
            $record = $this->serializer()->deserialize($passkey->record, CredentialRecord::class, 'json');
            $response = $publicKeyCredential->response;
            if (! $options instanceof PublicKeyCredentialRequestOptions || ! $record instanceof CredentialRecord || ! $response instanceof AuthenticatorAssertionResponse) {
                return null;
            }
            $updated = AuthenticatorAssertionResponseValidator::create($this->ceremonies($host)->requestCeremony())
                ->check($record, $response, $options, $host, $response->userHandle);
        } catch (\Throwable) {
            return null;
        }

        $passkey->forceFill([
            'sign_count' => $updated->counter,
            'record' => $this->serializer()->serialize($updated, 'json'),
            'last_used_at' => now(),
        ])->save();

        $user = User::query()->find($passkey->user_id);

        return $user instanceof User ? $user : null;
    }

    /**
     * This person's passkeys.
     *
     * @return list<array{id: string, name: string, this_address: bool, created_at: string, last_used_at: string|null}>
     */
    public function list(User $user, string $host): array
    {
        return array_values(Passkey::query()->where('user_id', $user->id)->whereNotNull('record')->orderBy('created_at')->get()
            ->map(fn (Passkey $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'this_address' => $p->rp_id === $host,
                'created_at' => $p->created_at->toIso8601ZuluString(),
                'last_used_at' => $p->last_used_at?->toIso8601ZuluString(),
            ])->all());
    }

    public function remove(User $user, string $passkeyId): void
    {
        $passkey = Passkey::query()->where('user_id', $user->id)->whereKey($passkeyId)->first()
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'That passkey isn’t on your account.');
        $passkey->delete();
        $this->audit->record('identity.passkey.removed', 'person', $user->id, changes: ['name' => $passkey->name], actorId: $user->id, actorName: $user->name);
    }

    private function ceremonies(string $host): CeremonyStepManagerFactory
    {
        $factory = new CeremonyStepManagerFactory;
        $origin = WebUrl::to($host, '');
        $factory->setAllowedOrigins([rtrim($origin, '/')]);
        if (config('uwh.web.scheme', 'https') !== 'https') {
            $factory->setSecuredRelyingPartyId([$host]); // local development over http
        }

        return $factory;
    }

    private function serializer(): SerializerInterface
    {
        return (new WebauthnSerializerFactory(AttestationStatementSupportManager::create()))->create();
    }

    private function registrationKey(string $userId): string
    {
        return 'passkey-registration:'.$userId;
    }

    private function signInKey(string $ticket): string
    {
        return 'passkey-sign-in:'.$ticket;
    }

    public static function toBase64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function fromBase64Url(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }
}

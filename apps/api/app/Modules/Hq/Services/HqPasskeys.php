<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\Hq\Http\Middleware\EnsureHqStaff;
use App\Modules\Hq\Models\HqPasskey;
use App\Modules\Hq\Models\HqStaff;
use App\Support\Http\ProblemException;
use App\Support\Security\WebAuthn;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Passkeys for HQ staff (Sprint 54A-2, ADR-0151). A passkey only works on the
 * real HQ address, so a fake sign-in page can't catch it the way it can catch
 * a password and a six-digit code. Signing in with one needs the device to
 * check it's the person, so it counts as two-step on its own.
 */
final readonly class HqPasskeys
{
    public const MAX_PER_PERSON = 10;

    public function __construct(private Cache $cache, private HqAudit $audit) {}

    public static function host(): string
    {
        return 'hq.'.config('uwh.platform_domain');
    }

    public static function origin(): string
    {
        $port = config('uwh.web.port');

        return config('uwh.web.scheme', 'https').'://'.self::host().(is_numeric($port) ? ':'.$port : '');
    }

    /**
     * Starts adding a passkey; needs the password again.
     *
     * @return array<string, mixed>
     */
    public function registrationOptions(HqStaff $staff, string $password): array
    {
        if (! Hash::check($password, $staff->password)) {
            throw new ProblemException(422, 'password-wrong', 'That password isn’t right', 'Enter your HQ password to add a passkey.');
        }
        $existing = array_values(HqPasskey::query()->where('hq_staff_id', $staff->id)->pluck('credential_id')->all());
        $made = WebAuthn::creationOptions('Unified Work Hub HQ', self::host(), $staff->id, $staff->email, $staff->name, $existing);
        $this->cache->put('hq-passkey-registration:'.$staff->id, $made['json'], (int) (WebAuthn::TIMEOUT_MS / 1000));

        return $made['options'];
    }

    /** @param array<string, mixed> $credential */
    public function register(HqStaff $staff, array $credential, string $name): HqPasskey
    {
        $options = $this->cache->pull('hq-passkey-registration:'.$staff->id);
        if (! is_string($options)) {
            throw new ProblemException(409, 'passkey-expired', 'Please try again', 'Too much time passed. Start adding the passkey again.');
        }
        if (HqPasskey::query()->where('hq_staff_id', $staff->id)->count() >= self::MAX_PER_PERSON) {
            throw new ProblemException(422, 'passkey-limit', 'Too many passkeys', 'You already have '.self::MAX_PER_PERSON.' passkeys. Remove one first.');
        }
        try {
            $record = WebAuthn::verifyCreation($options, $credential, self::host(), self::origin());
        } catch (\Throwable) {
            throw new ProblemException(422, 'passkey-failed', 'That didn’t work', 'Your device’s answer couldn’t be checked. Try again, or use another device.');
        }

        $passkey = HqPasskey::query()->create([
            'hq_staff_id' => $staff->id,
            'name' => $name,
            'credential_id' => WebAuthn::encode($record->publicKeyCredentialId),
            'record' => WebAuthn::serialize($record),
        ]);
        $this->audit->record('hq.passkey.added', 'hq_staff', $staff->id, ['after' => ['name' => $name]], $staff);

        return $passkey;
    }

    /** @return list<array{id: string, name: string, created_at: string, last_used_at: string|null}> */
    public function list(HqStaff $staff): array
    {
        return array_values(HqPasskey::query()->where('hq_staff_id', $staff->id)->orderBy('created_at')->get()
            ->map(static fn (HqPasskey $p): array => ['id' => $p->id, 'name' => $p->name,
                'created_at' => $p->created_at->toIso8601ZuluString(), 'last_used_at' => $p->last_used_at?->toIso8601ZuluString()])->all());
    }

    public function remove(HqStaff $staff, string $id): void
    {
        $passkey = HqPasskey::query()->where('hq_staff_id', $staff->id)->whereKey($id)->first()
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'That passkey isn’t on your account.');
        $passkey->delete();
        $this->audit->record('hq.passkey.removed', 'hq_staff', $staff->id, ['after' => ['name' => $passkey->name]], $staff);
    }

    /** @return array{ticket: string, options: array<string, mixed>} */
    public function signInOptions(): array
    {
        $made = WebAuthn::requestOptions(self::host());
        $ticket = Str::random(40);
        $this->cache->put('hq-passkey-sign-in:'.$ticket, $made['json'], (int) (WebAuthn::TIMEOUT_MS / 1000));

        return ['ticket' => $ticket, 'options' => $made['options']];
    }

    /**
     * Signs in with a passkey. Every failure gives the same answer.
     *
     * @param  array<string, mixed>  $credential
     */
    public function signIn(Request $request, string $ticket, array $credential): HqStaff
    {
        $key = 'hq-passkey:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ProblemException::tooManyAttempts(RateLimiter::availableIn($key));
        }
        $staff = $this->check($ticket, $credential);
        if ($staff === null) {
            RateLimiter::hit($key, 900);
            throw new ProblemException(422, 'sign-in-failed', 'Sign-in didn’t work', 'That passkey didn’t work here. Use your email, password and code instead.');
        }

        RateLimiter::clear($key);
        Auth::guard('hq')->login($staff);
        $request->session()->regenerate();
        $request->session()->put(HqSignIn::SETUP_ONLY, false);
        $request->session()->put(EnsureHqStaff::LAST_SEEN, now()->getTimestamp());
        $staff->forceFill(['last_sign_in_at' => now()])->save();
        $this->audit->record('hq.sign_in.succeeded', 'hq_staff', $staff->id, ['after' => ['method' => 'passkey']], $staff);

        return $staff;
    }

    /** @param array<string, mixed> $credential */
    private function check(string $ticket, array $credential): ?HqStaff
    {
        $options = $this->cache->pull('hq-passkey-sign-in:'.$ticket);
        $id = $credential['id'] ?? null;
        if (! is_string($options) || ! is_string($id)) {
            return null;
        }
        $passkey = HqPasskey::query()->where('credential_id', $id)->first();
        if ($passkey === null) {
            return null;
        }
        try {
            $updated = WebAuthn::verifyRequest($options, $credential, $passkey->record, self::host(), self::origin());
        } catch (\Throwable) {
            return null;
        }
        $staff = HqStaff::query()->find($passkey->hq_staff_id);
        if (! $staff instanceof HqStaff || $staff->disabled_at !== null || ! $staff->hasTwoFactor()) {
            return null;
        }
        $passkey->forceFill(['record' => WebAuthn::serialize($updated), 'last_used_at' => now()])->save();

        return $staff;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Partners;

use App\Modules\Hq\Models\Partner;
use App\Modules\Hq\Models\PartnerReferral;
use App\Modules\Hq\Models\PartnerUser;
use App\Modules\Hq\Notifications\PartnerMail;
use App\Support\Http\ProblemException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The partner portal (Sprint 46A, ADR-0131): partners sign in with an
 * emailed link, see their link and code, invite customers, and follow each
 * customer from invited to paying with what they earned.
 */
final readonly class PartnerPortal
{
    private const LINK_MINUTES = 15;

    public function __construct(private Partners $partners, private PartnerLinks $links) {}

    /** Emails a one-time sign-in link. Answers the same whether or not the address is a partner. */
    public function sendLink(string $email, string $ip): void
    {
        $email = mb_strtolower(trim($email));
        $key = 'partner-link:'.hash('sha256', $email).'|'.$ip;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ProblemException::tooManyAttempts(RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 900);
        $user = PartnerUser::query()->where('email', $email)->first();
        $partner = $user !== null ? Partner::query()->find($user->partner_id) : null;
        if ($user === null || ! $partner instanceof Partner || $partner->status !== 'active') {
            return;
        }
        $token = Str::random(48);
        $user->forceFill(['link_hash' => hash('sha256', $token), 'link_expires_at' => now()->addMinutes(self::LINK_MINUTES)])->save();
        Notification::route('mail', $user->email)->notify(new PartnerMail('sign-in', $this->links->portal('sign-in/link?'.http_build_query(['token' => $token]))));
    }

    public function signIn(Request $request, string $token): PartnerUser
    {
        $user = preg_match('/^[A-Za-z0-9]{48}$/', $token) === 1 ? PartnerUser::query()->where('link_hash', hash('sha256', $token))->first() : null;
        $partner = $user !== null ? Partner::query()->find($user->partner_id) : null;
        if ($user === null || $user->link_expires_at === null || $user->link_expires_at->isPast() || ! $partner instanceof Partner || $partner->status !== 'active') {
            throw new ProblemException(422, 'link-expired', 'That link has expired', 'Sign-in links work once, for 15 minutes. Ask for a new one.');
        }
        $user->forceFill(['link_hash' => null, 'link_expires_at' => null, 'last_sign_in_at' => now()])->save();
        Auth::guard('partner')->login($user);
        $request->session()->regenerate();

        return $user;
    }

    /** @return array<string, mixed> */
    public function overview(PartnerUser $user): array
    {
        $partner = Partner::query()->findOrFail($user->partner_id);

        return ['partner' => ['name' => $partner->name, 'code' => $partner->code, 'commission_percent' => $partner->commission_percent, 'commission_months' => $partner->commission_months],
            'me' => ['name' => $user->name, 'email' => $user->email], ...$this->partners->statement($partner)];
    }

    /**
     * The partner invites a business: we email them the sign-up link with the invitation's own code.
     *
     * @return array<string, mixed>
     */
    public function invite(PartnerUser $user, string $customerName, string $email, ?string $note): array
    {
        $partner = Partner::query()->findOrFail($user->partner_id);
        $email = mb_strtolower(trim($email));
        $key = 'partner-invite:'.$partner->id;
        if (RateLimiter::tooManyAttempts($key, 30)) {
            throw ProblemException::tooManyAttempts(RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 3600);
        if (PartnerReferral::query()->where('partner_id', $partner->id)->where('customer_email', $email)->exists()) {
            throw new ProblemException(422, 'already-invited', 'Already invited', 'You’ve already invited this address. It’s in your list below.');
        }
        $inviteCode = $partner->code.'-'.strtoupper(Str::random(5));
        PartnerReferral::query()->create(['partner_id' => $partner->id, 'customer_name' => trim($customerName), 'customer_email' => $email, 'invite_code' => $inviteCode,
            'invited_at' => now(), 'invited_by' => $user->id]);
        Notification::route('mail', $email)->notify(new PartnerMail('invite', $this->links->signUp($inviteCode), $partner->name, trim($customerName), note: $note !== null ? mb_substr(trim($note), 0, 300) : null));

        return $this->overview($user);
    }
}

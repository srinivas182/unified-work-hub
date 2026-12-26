import { HumanCheck } from '../../components/HumanCheck';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Building2, Fingerprint } from 'lucide-react';
import { Button, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { field, useSubmit } from '../../lib/forms';
import { AuthLayout, FormMessage } from './AuthLayout';
import { getPasskey, passkeysSupported } from '../../lib/passkeys';
import { providerNames, useSignInOptions, type Provider } from '../../lib/signInOptions';
import { ProviderMark } from './ProviderMark';
import { sendJson } from '../../lib/quotes';

/** What happened when coming back from Google or Microsoft. Never says whether an account exists. */
const socialMessages: Record<string, string> = {
  'no-match':
    'We couldn’t sign you in with that account here. Sign in with your email and password, then connect it under Security.',
  cancelled: 'Signing in was cancelled.',
  failed: 'That didn’t work. Please try again.',
  expired: 'Too much time passed. Please try again.',
  'use-company-sign-in':
    'Your company signs you in through its own account. Use company sign-in below.',
};

/** What happened when coming back from the company's own sign-in (Sprint 45C). */
const ssoMessages: Record<string, string> = {
  'no-match':
    'We couldn’t sign you in here with that account. Ask an admin to invite you to this workspace.',
  'not-your-domain':
    'That account isn’t one of your company’s addresses. Choose your work account and try again.',
  cancelled: 'Signing in was cancelled.',
  failed: 'Your company’s sign-in didn’t answer as expected. Please try again.',
  expired: 'Too much time passed. Please try again.',
};

/** Starts the company's own sign-in, with the email as a hint when we have it. */
async function companySignIn(email?: string) {
  const res = await sendJson<{ data: { url: string } }>(
    'POST',
    'auth/sso/start',
    email ? { email } : {},
  );
  window.location.assign(res.data.url);
}

/** Google, Microsoft and passkey buttons above the password form. */
function OtherWays({ onSignedIn }: { onSignedIn: (status: string) => Promise<void> }) {
  const options = useSignInOptions();
  const form = useSubmit();
  const providers = options.data?.providers ?? [];
  const passkeys = Boolean(options.data?.passkeys) && passkeysSupported();
  const sso = options.data?.sso ?? null;
  if (providers.length === 0 && !passkeys && !sso) return null;

  async function social(provider: Provider) {
    const result = await form.run(async () =>
      unwrap(await api.POST('/auth/social/{provider}/start', { params: { path: { provider } } })),
    );
    if (result) window.location.assign((result as unknown as { data: { url: string } }).data.url);
  }

  async function passkey() {
    const result = await form.run(async () => {
      const start = (
        unwrap(await api.POST('/auth/passkey/options')) as unknown as {
          data: { ticket: string; options: Record<string, unknown> };
        }
      ).data;
      let credential: Record<string, unknown>;
      try {
        credential = await getPasskey(start.options);
      } catch {
        throw {
          type: 'about:blank',
          title: 'Passkey not used',
          status: 400,
          detail: 'Your device didn’t use a passkey. Try again, or sign in with your password.',
        };
      }
      return unwrap(
        await api.POST('/auth/passkey', { body: { ticket: start.ticket, credential } as never }),
      );
    });
    if (result) await onSignedIn('signed_in');
  }

  return (
    <div className="flex flex-col gap-3">
      <FormMessage message={form.message} />
      {sso ? (
        <Button
          type="button"
          loading={form.busy}
          onClick={() => void form.run(() => companySignIn())}
        >
          <Building2 aria-hidden className="h-5 w-5" /> Sign in with {sso}
        </Button>
      ) : null}
      {providers.map((p) => (
        <Button
          key={p}
          type="button"
          variant="secondary"
          loading={form.busy}
          onClick={() => void social(p)}
        >
          <ProviderMark provider={p} /> Continue with {providerNames[p]}
        </Button>
      ))}
      {passkeys ? (
        <Button
          type="button"
          variant="secondary"
          loading={form.busy}
          onClick={() => void passkey()}
        >
          <Fingerprint aria-hidden className="h-5 w-5" /> Sign in with a passkey
        </Button>
      ) : null}
      <p className="flex items-center gap-3 text-xs text-text-muted before:h-px before:flex-1 before:bg-border after:h-px after:flex-1 after:bg-border">
        or with your password
      </p>
    </div>
  );
}

type Step = 'password' | 'code';

/** Sign in to this workspace, with the two-step code when it's on. */
export function SignInPage() {
  const location = useLocation();
  const [params] = useSearchParams();
  const [step, setStep] = useState<Step>(
    (location.state as { step?: Step } | null)?.step === 'code' ? 'code' : 'password',
  );
  const socialMessage =
    socialMessages[params.get('social') ?? ''] ?? ssoMessages[params.get('sso') ?? ''];
  const [companyOnly, setCompanyOnly] = useState<{ label: string; email: string } | null>(null);
  const [useRecovery, setUseRecovery] = useState(false);
  const form = useSubmit();
  // Sprint 54A: after a few wrong passwords the API asks for Cloudflare's human check.
  const [humanToken, setHumanToken] = useState('');
  const checkKey = form.code === 'human-check' ? form.problem?.site_key : undefined;
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  async function finish(status: string) {
    await queryClient.invalidateQueries({ queryKey: ['me'] });
    navigate(status === 'two_factor_setup_required' ? '/two-factor/setup' : '/', { replace: true });
  }

  async function onPassword(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const result = await form.run(async () =>
      unwrap(
        await api.POST('/auth/sign-in', {
          body: {
            identifier: field(data, 'identifier'),
            password: String(data.get('password') ?? ''),
            ...(humanToken ? { human_check: humanToken } : {}),
          },
        }),
      ),
    );
    if (!result) return;
    if (result.status === 'two_factor_required') setStep('code');
    else await finish(result.status);
  }

  async function onCode(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const result = await form.run(async () =>
      unwrap(await api.POST('/auth/two-factor-challenge', { body: { code: field(data, 'code') } })),
    );
    if (result) await finish('signed_in');
  }

  if (step === 'code' && form.code !== 'two-factor-expired') {
    return (
      <AuthLayout
        title="Enter your code"
        intro={
          useRecovery
            ? 'Type one of the recovery codes you saved when you set up two-step sign-in. Each works once.'
            : 'Open your authenticator app and type the 6-digit code for Unified Work Hub.'
        }
      >
        <form className="flex flex-col gap-4" onSubmit={onCode} noValidate>
          <FormMessage message={form.message} />
          <Field
            key={useRecovery ? 'recovery' : 'totp'}
            name="code"
            label={useRecovery ? 'Recovery code' : '6-digit code'}
            autoComplete="one-time-code"
            inputMode={useRecovery ? 'text' : 'numeric'}
            autoFocus
            required
            error={form.fieldErrors.code}
          />
          <Button type="submit" loading={form.busy}>
            Sign in
          </Button>
          <button
            type="button"
            className="text-sm font-semibold text-brand underline"
            onClick={() => setUseRecovery((v) => !v)}
          >
            {useRecovery ? 'Use my authenticator app instead' : 'I can’t use my authenticator app'}
          </button>
        </form>
      </AuthLayout>
    );
  }

  return (
    <AuthLayout
      title="Sign in"
      footer={
        <Link to="/forgot-password" className="font-semibold text-brand underline">
          Forgot your password?
        </Link>
      }
    >
      <OtherWays onSignedIn={finish} />
      <form className="mt-4 flex flex-col gap-4" onSubmit={onPassword} noValidate>
        <FormMessage message={form.message ?? socialMessage} />
        <Field
          name="identifier"
          label="Email or cell number"
          autoComplete="username"
          autoFocus
          required
          error={form.fieldErrors.identifier}
          onBlur={(e) => {
            const email = e.currentTarget.value.trim();
            if (!email.includes('@')) return setCompanyOnly(null);
            void sendJson<{ data: { sso: boolean; required: boolean; label: string | null } }>(
              'POST',
              'auth/sso/check',
              { email },
            )
              .then((r) =>
                setCompanyOnly(r.data.sso && r.data.label ? { label: r.data.label, email } : null),
              )
              .catch(() => setCompanyOnly(null));
          }}
        />
        {companyOnly ? (
          <div className="flex flex-col gap-2 rounded-lg border border-brand/40 bg-brand/5 p-3 text-sm">
            <p>Your company signs you in with {companyOnly.label}.</p>
            <Button
              type="button"
              onClick={() => void form.run(() => companySignIn(companyOnly.email))}
            >
              <Building2 aria-hidden className="h-5 w-5" /> Continue with {companyOnly.label}
            </Button>
          </div>
        ) : null}
        <Field
          name="password"
          type="password"
          label="Password"
          autoComplete="current-password"
          required
          error={form.fieldErrors.password}
        />
        {checkKey ? <HumanCheck siteKey={checkKey} onToken={setHumanToken} /> : null}
        <Button type="submit" loading={form.busy} disabled={Boolean(checkKey) && !humanToken}>
          Continue
        </Button>
      </form>
    </AuthLayout>
  );
}

/** Back from Google or Microsoft: swaps the one-time code for a signed-in session. */
export function SignInContinuePage() {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const started = useRef(false);

  useEffect(() => {
    const code = params.get('code');
    if (!code || started.current) return;
    started.current = true;
    void form
      .run(async () => unwrap(await api.POST('/auth/handoff', { body: { code } })))
      .then(async (result) => {
        if (!result) return;
        if (result.status === 'two_factor_required') {
          navigate('/sign-in', { replace: true, state: { step: 'code' } });
          return;
        }
        await queryClient.invalidateQueries({ queryKey: ['me'] });
        // Only a path in this workspace, never another site (Sprint 30A: straight to the hub to check).
        const next = params.get('next') ?? '/';
        const safe = next.startsWith('/') && !next.startsWith('//') ? next : '/';
        navigate(result.status === 'two_factor_setup_required' ? '/two-factor/setup' : safe, {
          replace: true,
        });
      });
  }, [form, navigate, params, queryClient]); // runs once: guarded by `started`

  return (
    <AuthLayout title={form.message || !params.get('code') ? 'Please sign in' : 'Signing you in…'}>
      <FormMessage message={params.get('code') ? form.message : 'This link is missing its code.'} />
      {form.message || !params.get('code') ? (
        <Link to="/sign-in" className="font-semibold text-brand underline">
          Back to sign in
        </Link>
      ) : null}
    </AuthLayout>
  );
}

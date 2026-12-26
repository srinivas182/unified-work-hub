import { useEffect, useState, type FormEvent } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Fingerprint, ShieldCheck } from 'lucide-react';
import { api, unwrap } from '../lib/api';
import { finishConfirming, useConfirmRequested } from '../lib/confirmItIsYou';
import { useSubmit } from '../lib/forms';
import { getPasskey, passkeysSupported } from '../lib/passkeys';
import { Button, Field } from './ui';
import { FormMessage } from '../pages/auth/AuthLayout';

interface Methods {
  confirmed: boolean;
  minutes: number;
  methods: { password: boolean; code: boolean; passkey: boolean };
}

/**
 * The "Confirm it's you" dialog (Sprint 54A-2, ADR-0151), shown when a risky
 * action needs a fresh password, code or passkey. Mounted once at the app root.
 */
export function ConfirmItIsYouDialog() {
  const open = useConfirmRequested();
  return open ? <ConfirmPanel /> : null;
}

function ConfirmPanel() {
  const form = useSubmit();
  const [useCode, setUseCode] = useState(false);
  const ways = useQuery({
    queryKey: ['confirm-it-is-you'],
    queryFn: async () =>
      (unwrap(await api.GET('/me/confirm')) as unknown as { data: Methods }).data,
    staleTime: 0,
  });
  const methods = ways.data?.methods;
  const passkey = Boolean(methods?.passkey) && passkeysSupported();
  const codeOnly = methods !== undefined && !methods.password && methods.code;
  const showCode = useCode || codeOnly;

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') finishConfirming(false);
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  async function confirm(body: Record<string, unknown>) {
    const ok = await form.run(async () =>
      unwrap(await api.POST('/me/confirm', { body: body as never })),
    );
    if (ok) finishConfirming(true);
  }

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    await confirm(
      showCode
        ? { code: String(data.get('code') ?? '') }
        : { password: String(data.get('password') ?? '') },
    );
  }

  async function withPasskey() {
    const ok = await form.run(async () => {
      const start = (
        unwrap(await api.POST('/me/confirm/passkey')) as unknown as {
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
          detail: 'Your device didn’t use a passkey. Try again, or use your password.',
        };
      }
      return unwrap(
        await api.POST('/me/confirm', { body: { ticket: start.ticket, credential } as never }),
      );
    });
    if (ok) finishConfirming(true);
  }

  return (
    <div className="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/50 p-4">
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="confirm-title"
        className="w-full max-w-sm rounded-xl bg-surface p-6 text-text shadow-2xl"
      >
        <div className="mb-3 flex items-center gap-3">
          <span className="flex h-10 w-10 items-center justify-center rounded-full bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
            <ShieldCheck aria-hidden className="h-5 w-5" />
          </span>
          <h2 id="confirm-title" className="text-lg font-semibold">
            Confirm it’s you
          </h2>
        </div>
        <p className="mb-4 text-sm text-text-muted">
          This change needs extra care, so we check it’s really you. You won’t be asked again for{' '}
          {ways.data?.minutes ?? 10} minutes on this device.
        </p>
        <FormMessage message={form.message} />
        {passkey ? (
          <>
            <Button type="button" loading={form.busy} onClick={() => void withPasskey()}>
              <Fingerprint aria-hidden className="h-5 w-5" /> Use my passkey
            </Button>
            <p className="my-3 text-center text-xs text-text-muted">or</p>
          </>
        ) : null}
        <form className="flex flex-col gap-3" onSubmit={onSubmit} noValidate>
          {showCode ? (
            <Field
              key="code"
              name="code"
              label="Code from your authenticator app"
              inputMode="numeric"
              autoComplete="one-time-code"
              autoFocus
              required
            />
          ) : (
            <Field
              key="password"
              name="password"
              type="password"
              label="Your password"
              autoComplete="current-password"
              autoFocus
              required
            />
          )}
          <div className="flex gap-2">
            <Button type="submit" loading={form.busy} className="flex-1">
              Confirm
            </Button>
            <Button type="button" variant="secondary" onClick={() => finishConfirming(false)}>
              Cancel
            </Button>
          </div>
          {methods?.code && methods.password ? (
            <button
              type="button"
              className="text-sm text-primary underline"
              onClick={() => setUseCode((c) => !c)}
            >
              {showCode ? 'Use my password instead' : 'Use a two-step code instead'}
            </button>
          ) : null}
        </form>
      </div>
    </div>
  );
}

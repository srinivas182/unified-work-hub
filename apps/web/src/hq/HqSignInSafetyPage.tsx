import { useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Clock, Fingerprint, KeyRound, ShieldCheck, Trash2 } from 'lucide-react';
import { Button, Field } from '../components/ui';
import { useSubmit } from '../lib/forms';
import { createPasskey, passkeysSupported } from '../lib/passkeys';
import { FormMessage } from '../pages/auth/AuthLayout';
import { hq } from './client';

interface HqPasskey {
  id: string;
  name: string;
  created_at: string;
  last_used_at: string | null;
}

const when = (iso: string | null) =>
  iso
    ? new Date(iso).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short', year: 'numeric' })
    : 'Not yet';

/**
 * My sign-in (Sprint 54A-2, ADR-0151): HQ passkeys, which a fake sign-in page
 * can't catch, alongside the authenticator code and the 30-minute idle limit.
 */
export function HqSignInSafetyPage() {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [adding, setAdding] = useState(false);
  const list = useQuery({
    queryKey: ['hq-passkeys'],
    queryFn: async () => (await hq<{ data: HqPasskey[] }>('GET', 'passkeys')).data,
  });
  const passkeys = list.data ?? [];
  const supported = passkeysSupported();

  async function add(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const done = await form.run(async () => {
      const options = (
        await hq<{ data: Record<string, unknown> }>('POST', 'passkeys/options', {
          password: String(data.get('password') ?? ''),
        })
      ).data;
      let credential: Record<string, unknown>;
      try {
        credential = await createPasskey(options);
      } catch {
        throw {
          type: 'about:blank',
          title: 'Passkey not made',
          status: 400,
          detail: 'Your device didn’t make a passkey. Try again.',
        };
      }
      return hq('POST', 'passkeys', {
        name: String(data.get('name') ?? '').trim() || 'My device',
        credential,
      });
    });
    if (done) {
      setAdding(false);
      await queryClient.invalidateQueries({ queryKey: ['hq-passkeys'] });
    }
  }

  async function remove(id: string) {
    const done = await form.run(() => hq('DELETE', `passkeys/${id}`));
    if (done) await queryClient.invalidateQueries({ queryKey: ['hq-passkeys'] });
  }

  const checks = [
    { icon: ShieldCheck, label: 'Authenticator code', done: true, note: 'On for every HQ account' },
    {
      icon: Fingerprint,
      label: 'Passkey',
      done: passkeys.length > 0,
      note:
        passkeys.length > 0
          ? `${passkeys.length} added`
          : 'Add one: safest against fake sign-in pages',
    },
    { icon: Clock, label: 'Idle sign-out', done: true, note: 'After 30 minutes without activity' },
  ];

  return (
    <div className="flex max-w-3xl flex-col gap-6">
      <header>
        <h1 className="text-2xl font-bold">My sign-in</h1>
        <p className="text-sm text-text-muted">
          HQ can see every customer, so it has the strongest sign-in we offer.
        </p>
      </header>

      <ul className="grid gap-3 sm:grid-cols-3" aria-label="Sign-in safety">
        {checks.map((c) => (
          <li key={c.label} className="rounded-lg border border-border bg-surface p-4">
            <div className="flex items-center gap-2">
              <c.icon
                aria-hidden
                className={`h-5 w-5 ${c.done ? 'text-success' : 'text-warning'}`}
              />
              <span className="font-semibold">{c.label}</span>
              {c.done ? (
                <CheckCircle2 aria-label="On" className="ml-auto h-4 w-4 text-success" />
              ) : null}
            </div>
            <p className="mt-1 text-xs text-text-muted">{c.note}</p>
          </li>
        ))}
      </ul>

      <section className="rounded-lg border border-border bg-surface p-5">
        <div className="mb-3 flex items-center justify-between gap-3">
          <h2 className="flex items-center gap-2 font-semibold">
            <KeyRound aria-hidden className="h-4 w-4" /> Passkeys
          </h2>
          {supported && !adding ? (
            <Button type="button" onClick={() => setAdding(true)}>
              Add a passkey
            </Button>
          ) : null}
        </div>
        <p className="mb-4 text-sm text-text-muted">
          Sign in with your fingerprint, face or device PIN. A passkey only works on the real HQ
          address, so a lookalike page can’t steal it.
        </p>
        <FormMessage message={form.message} />
        {!supported ? (
          <p className="text-sm text-warning">
            This browser can’t use passkeys. Try another browser.
          </p>
        ) : null}
        {adding ? (
          <form
            className="mb-4 flex flex-col gap-3 rounded-md bg-background p-4"
            onSubmit={add}
            noValidate
          >
            <Field
              name="name"
              label="Name for this device"
              placeholder="e.g. Work laptop"
              maxLength={100}
            />
            <Field
              name="password"
              type="password"
              label="Your HQ password"
              autoComplete="current-password"
              required
            />
            <div className="flex gap-2">
              <Button type="submit" loading={form.busy}>
                Continue
              </Button>
              <Button type="button" variant="secondary" onClick={() => setAdding(false)}>
                Cancel
              </Button>
            </div>
          </form>
        ) : null}
        {passkeys.length === 0 ? (
          <p className="rounded-md border border-dashed border-border p-4 text-sm text-text-muted">
            No passkeys yet.
          </p>
        ) : (
          <ul className="divide-y divide-border">
            {passkeys.map((p) => (
              <li key={p.id} className="flex items-center gap-3 py-3">
                <Fingerprint aria-hidden className="h-5 w-5 text-primary" />
                <div className="flex-1">
                  <p className="font-semibold">{p.name}</p>
                  <p className="text-xs text-text-muted">
                    Added {when(p.created_at)} · Last used {when(p.last_used_at)}
                  </p>
                </div>
                <Button
                  type="button"
                  variant="ghost"
                  aria-label={`Remove ${p.name}`}
                  onClick={() => void remove(p.id)}
                >
                  <Trash2 aria-hidden className="h-4 w-4" /> Remove
                </Button>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}

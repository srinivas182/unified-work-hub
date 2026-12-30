import { useState } from 'react';
import { useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Fingerprint, Link2, Trash2 } from 'lucide-react';
import { Button, Card, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { createPasskey, passkeysSupported } from '../../lib/passkeys';
import { FormMessage } from '../auth/AuthLayout';
import { useSignInOptions } from '../../lib/signInOptions';
import { confirmAction } from '../../lib/confirm';

interface PasskeyRow {
  id: string;
  name: string;
  this_address: boolean;
  created_at: string;
  last_used_at: string | null;
}

interface SocialRow {
  provider: 'google' | 'microsoft';
  email: string | null;
  connected_at: string;
  last_used_at: string | null;
}

const providerNames = { google: 'Google', microsoft: 'Microsoft' } as const;

const connectMessages: Record<string, { text: string; tone: 'success' | 'danger' }> = {
  done: { text: 'Connected. You can now sign in with it.', tone: 'success' },
  taken: { text: 'That account is already connected to someone else.', tone: 'danger' },
  cancelled: { text: 'Connecting was cancelled.', tone: 'danger' },
  failed: { text: 'That didn’t work. Please try again.', tone: 'danger' },
};

const when = (iso: string | null) =>
  iso ? new Date(iso).toLocaleDateString('en-ZA', { dateStyle: 'medium' }) : 'never';

/** Passkeys: add one with a fingerprint, face or device PIN; remove old ones. */
export function PasskeysCard() {
  const options = useSignInOptions();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [adding, setAdding] = useState(false);
  const enabled = Boolean(options.data?.passkeys);
  const list = useQuery({
    queryKey: ['passkeys'],
    queryFn: async () =>
      (unwrap(await api.GET('/me/passkeys')) as unknown as { data: PasskeyRow[] }).data,
    enabled,
  });
  if (!enabled) return null;

  async function add(name: string, password: string) {
    const ok = await form.run(async () => {
      const options = (
        unwrap(await api.POST('/me/passkeys/options', { body: { password } })) as unknown as {
          data: Record<string, unknown>;
        }
      ).data;
      let credential: Record<string, unknown>;
      try {
        credential = await createPasskey(options);
      } catch {
        throw {
          type: 'about:blank',
          title: 'No passkey made',
          status: 400,
          detail: 'Your device didn’t make a passkey. Try again.',
        };
      }
      return unwrap(await api.POST('/me/passkeys', { body: { name, credential } as never }));
    });
    if (ok) {
      setAdding(false);
      await queryClient.invalidateQueries({ queryKey: ['passkeys'] });
    }
  }

  async function remove(row: PasskeyRow) {
    if (!(await confirmAction(`Remove the passkey “${row.name}”?`))) return;
    await form.run(async () =>
      unwrap(await api.DELETE('/me/passkeys/{passkey}', { params: { path: { passkey: row.id } } })),
    );
    await queryClient.invalidateQueries({ queryKey: ['passkeys'] });
  }

  return (
    <Card title="Passkeys">
      <div className="flex flex-col gap-3">
        <p className="text-sm text-text-muted">
          Sign in with your fingerprint, face or phone PIN instead of a password and code. The key
          stays on your device.
        </p>
        <FormMessage message={form.message} />
        <ul className="flex flex-col divide-y divide-border">
          {(list.data ?? []).map((row) => (
            <li key={row.id} className="flex items-center gap-3 py-2 text-sm">
              <span className="grid h-9 w-9 place-items-center rounded-md bg-emerald-50 text-emerald-700">
                <Fingerprint aria-hidden className="h-5 w-5" />
              </span>
              <span className="flex-1">
                <span className="font-semibold">{row.name}</span>
                <span className="block text-xs text-text-muted">
                  Added {when(row.created_at)} · last used {when(row.last_used_at)}
                  {row.this_address ? '' : ' · made on another web address'}
                </span>
              </span>
              <Button
                type="button"
                variant="ghost"
                aria-label={`Remove ${row.name}`}
                onClick={() => void remove(row)}
              >
                <Trash2 aria-hidden className="h-4 w-4" />
              </Button>
            </li>
          ))}
        </ul>
        {!passkeysSupported() ? (
          <p className="text-sm text-text-muted">
            This browser can’t make passkeys. Try another browser or your phone.
          </p>
        ) : adding ? (
          <form
            className="flex flex-col gap-3 rounded-md border border-border p-3"
            onSubmit={(e) => {
              e.preventDefault();
              const data = new FormData(e.currentTarget);
              void add(String(data.get('name') ?? ''), String(data.get('password') ?? ''));
            }}
          >
            <Field
              name="name"
              label="Name it (so you know which device)"
              placeholder="My phone"
              required
              autoFocus
            />
            <Field
              name="password"
              type="password"
              label="Your password"
              autoComplete="current-password"
              required
              error={form.fieldErrors.password}
            />
            <div className="flex gap-2">
              <Button type="submit" loading={form.busy}>
                Make the passkey
              </Button>
              <Button type="button" variant="ghost" onClick={() => setAdding(false)}>
                Cancel
              </Button>
            </div>
          </form>
        ) : (
          <Button type="button" className="self-start" onClick={() => setAdding(true)}>
            <Fingerprint aria-hidden className="h-4 w-4" /> Add a passkey
          </Button>
        )}
      </div>
    </Card>
  );
}

/** Google and Microsoft accounts you can sign in with. */
export function ConnectedAccountsCard() {
  const options = useSignInOptions();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [params] = useSearchParams();
  const providers = options.data?.providers ?? [];
  const list = useQuery({
    queryKey: ['social-accounts'],
    queryFn: async () =>
      (unwrap(await api.GET('/me/social-accounts')) as unknown as { data: SocialRow[] }).data,
    enabled: providers.length > 0,
  });
  if (providers.length === 0) return null;
  const result = connectMessages[params.get('connect') ?? ''];

  async function connect(provider: 'google' | 'microsoft') {
    const r = await form.run(async () =>
      unwrap(await api.POST('/me/social-accounts/{provider}', { params: { path: { provider } } })),
    );
    if (r) window.location.assign((r as unknown as { data: { url: string } }).data.url);
  }

  async function disconnect(provider: 'google' | 'microsoft') {
    await form.run(async () =>
      unwrap(
        await api.DELETE('/me/social-accounts/{provider}', { params: { path: { provider } } }),
      ),
    );
    await queryClient.invalidateQueries({ queryKey: ['social-accounts'] });
  }

  return (
    <Card title="Google and Microsoft">
      <div className="flex flex-col gap-3">
        <p className="text-sm text-text-muted">
          Connect your work Google or Microsoft account to sign in with one click. Two-step sign-in
          still applies.
        </p>
        <FormMessage
          message={form.message ?? result?.text}
          tone={form.message ? 'danger' : result?.tone}
        />
        <ul className="flex flex-col divide-y divide-border">
          {providers.map((p) => {
            const row = list.data?.find((r) => r.provider === p);
            return (
              <li key={p} className="flex items-center gap-3 py-2 text-sm">
                <span className="grid h-9 w-9 place-items-center rounded-full border border-border font-bold text-slate-700">
                  {providerNames[p].charAt(0)}
                </span>
                <span className="flex-1">
                  <span className="font-semibold">{providerNames[p]}</span>
                  <span className="block text-xs text-text-muted">
                    {row
                      ? `Connected${row.email ? ` as ${row.email}` : ''} · last used ${when(row.last_used_at)}`
                      : 'Not connected'}
                  </span>
                </span>
                {row ? (
                  <Button type="button" variant="ghost" onClick={() => void disconnect(p)}>
                    Disconnect
                  </Button>
                ) : (
                  <Button type="button" variant="secondary" onClick={() => void connect(p)}>
                    <Link2 aria-hidden className="h-4 w-4" /> Connect
                  </Button>
                )}
              </li>
            );
          })}
        </ul>
      </div>
    </Card>
  );
}

import { useState, type FormEvent } from 'react';
import { CompanySignInCard } from './CompanySignInCard';
import { Link } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { can } from '../../lib/permissions';
import { useSubmit } from '../../lib/forms';
import { FormMessage } from '../auth/AuthLayout';
import { RecoveryCodes } from './TwoFactorSetupPage';
import { ConnectedAccountsCard, PasskeysCard } from './SignInWays';

interface Devices {
  signed_in_phones: { id: string; name: string; last_active_at: string | null }[];
  known_devices: { id: string; label: string; last_seen_at: string }[];
}

const when = (iso: string | null) =>
  iso ? new Date(iso).toLocaleString('en-ZA', { dateStyle: 'medium', timeStyle: 'short' }) : '';

/** Asks for the current password before a sensitive change. */
function PasswordConfirm({
  label,
  danger = false,
  onConfirm,
}: {
  label: string;
  danger?: boolean;
  onConfirm: (password: string) => Promise<unknown>;
}) {
  const [open, setOpen] = useState(false);
  const form = useSubmit();

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const password = String(new FormData(event.currentTarget).get('password') ?? '');
    const ok = await form.run(() => onConfirm(password));
    if (ok !== undefined) setOpen(false);
  }

  if (!open) {
    return (
      <Button
        type="button"
        variant={danger ? 'danger' : 'secondary'}
        className="self-start"
        onClick={() => setOpen(true)}
      >
        {label}
      </Button>
    );
  }

  return (
    <form
      className="flex flex-col gap-3 rounded-md border border-border p-3"
      onSubmit={submit}
      noValidate
    >
      <FormMessage message={form.message} />
      <Field
        name="password"
        type="password"
        label="Your password"
        autoComplete="current-password"
        autoFocus
        required
        error={form.fieldErrors.password}
      />
      <div className="flex gap-2">
        <Button type="submit" variant={danger ? 'danger' : 'primary'} loading={form.busy}>
          {label}
        </Button>
        <Button type="button" variant="ghost" onClick={() => setOpen(false)}>
          Cancel
        </Button>
      </div>
    </form>
  );
}

export function SecurityPage() {
  const me = useMe();
  const queryClient = useQueryClient();
  const [codes, setCodes] = useState<string[]>();
  const [notice, setNotice] = useState<string>();
  const isOwner = can(me.data, 'identity.policy.update');

  const devices = useQuery({
    queryKey: ['devices'],
    queryFn: async () =>
      (unwrap(await api.GET('/me/devices')) as unknown as { data: Devices }).data,
  });
  const policy = useQuery({
    queryKey: ['group-security'],
    queryFn: async () =>
      (
        unwrap(await api.GET('/group/security')) as unknown as {
          data: { require_two_factor: boolean; two_factor_grace_days: number };
        }
      ).data,
    enabled: isOwner,
  });
  const policyForm = useSubmit();

  const twoFactorOn = me.data?.user.two_factor_enabled ?? false;

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-6">
      <h1 className="text-2xl font-bold">Security</h1>
      <FormMessage message={notice} tone="success" />

      <PasskeysCard />
      <ConnectedAccountsCard />

      <Card title="Two-step sign-in">
        {codes ? (
          <RecoveryCodes codes={codes} onDone={() => setCodes(undefined)} />
        ) : twoFactorOn ? (
          <div className="flex flex-col gap-3">
            <p className="text-sm">
              On. You type a code from your authenticator app when you sign in.
            </p>
            <div className="flex flex-wrap gap-2">
              <PasswordConfirm
                label="Get new recovery codes"
                onConfirm={async (password) => {
                  const r = unwrap(
                    await api.POST('/me/two-factor/recovery-codes', { body: { password } }),
                  );
                  setCodes(
                    (r as unknown as { data: { recovery_codes: string[] } }).data.recovery_codes,
                  );
                  return r;
                }}
              />
              <PasswordConfirm
                label="Turn off"
                danger
                onConfirm={async (password) => {
                  const r = unwrap(
                    await api.POST('/me/two-factor/disable', { body: { password } }),
                  );
                  await queryClient.invalidateQueries({ queryKey: ['me'] });
                  setNotice('Two-step sign-in is off.');
                  return r;
                }}
              />
            </div>
          </div>
        ) : (
          <div className="flex flex-col gap-3">
            <p className="text-sm">
              Off. Turn it on so a stolen password isn’t enough to get into your account.
            </p>
            <Link
              to="/two-factor/setup"
              className="self-start rounded-md bg-brand px-4 py-2.5 text-sm font-semibold text-brand-contrast"
            >
              Set up two-step sign-in
            </Link>
          </div>
        )}
      </Card>

      {isOwner ? <CompanySignInCard /> : null}

      {isOwner ? (
        <Card title="Rules for everyone in the group">
          <FormMessage message={policyForm.message} />
          <label className="flex items-center gap-3 text-sm">
            <input
              type="checkbox"
              className="size-5"
              checked={policy.data?.require_two_factor ?? false}
              disabled={policy.isLoading || policyForm.busy}
              onChange={(event) => {
                const require_two_factor = event.currentTarget.checked;
                void policyForm
                  .run(async () =>
                    unwrap(
                      await api.PUT('/group/security', {
                        body: {
                          require_two_factor,
                          two_factor_grace_days: policy.data?.two_factor_grace_days ?? 7,
                        },
                      }),
                    ),
                  )
                  .then(() => queryClient.invalidateQueries({ queryKey: ['group-security'] }));
              }}
            />
            Everyone must use two-step sign-in
          </label>
          <label className="mt-3 flex items-center gap-2 text-sm">
            Time to set it up
            <select
              className="min-h-10 rounded-md border border-border bg-surface px-2"
              value={policy.data?.two_factor_grace_days ?? 7}
              disabled={policy.isLoading || policyForm.busy}
              onChange={(event) => {
                const two_factor_grace_days = Number(event.currentTarget.value);
                void policyForm
                  .run(async () =>
                    unwrap(
                      await api.PUT('/group/security', {
                        body: {
                          require_two_factor: policy.data?.require_two_factor ?? false,
                          two_factor_grace_days,
                        },
                      }),
                    ),
                  )
                  .then(() => queryClient.invalidateQueries({ queryKey: ['group-security'] }));
              }}
            >
              {[0, 3, 7, 14, 30].map((d) => (
                <option key={d} value={d}>
                  {d === 0 ? 'Straight away' : `${d} days`}
                </option>
              ))}
            </select>
          </label>
          <p className="mt-2 text-xs text-text-muted">
            People without it see a reminder until the time is up, then must set it up before they
            can carry on. New people get the same time from when they join.
          </p>
        </Card>
      ) : null}

      <Card title="Your devices">
        {devices.data ? (
          <div className="flex flex-col gap-4">
            <section>
              <h3 className="mb-2 text-sm font-semibold">Phones signed in</h3>
              {devices.data.signed_in_phones.length === 0 ? (
                <p className="text-sm text-text-muted">None.</p>
              ) : (
                <ul className="flex flex-col divide-y divide-border">
                  {devices.data.signed_in_phones.map((phone) => (
                    <li
                      key={phone.id}
                      className="flex items-center justify-between gap-3 py-2 text-sm"
                    >
                      <span>
                        {phone.name}
                        <span className="block text-xs text-text-muted">
                          Last signed in {when(phone.last_active_at)}
                        </span>
                      </span>
                      <Button
                        type="button"
                        variant="secondary"
                        onClick={() =>
                          void api
                            .DELETE('/me/devices/phones/{familyId}', {
                              params: { path: { familyId: phone.id } },
                            })
                            .then(() => queryClient.invalidateQueries({ queryKey: ['devices'] }))
                        }
                      >
                        Sign out
                      </Button>
                    </li>
                  ))}
                </ul>
              )}
            </section>
            <section>
              <h3 className="mb-2 text-sm font-semibold">Browsers and phones you’ve used</h3>
              <ul className="flex flex-col divide-y divide-border">
                {devices.data.known_devices.map((d) => (
                  <li key={d.id} className="py-2 text-sm">
                    {d.label}
                    <span className="block text-xs text-text-muted">
                      Last seen {when(d.last_seen_at)}
                    </span>
                  </li>
                ))}
              </ul>
            </section>
            <PasswordConfirm
              label="Sign out everywhere else"
              danger
              onConfirm={async (password) => {
                const r = unwrap(
                  await api.POST('/me/devices/sign-out-others', { body: { password } }),
                );
                await queryClient.invalidateQueries({ queryKey: ['devices'] });
                setNotice('You’ve been signed out on every other browser and phone.');
                return r;
              }}
            />
          </div>
        ) : (
          <p className="text-sm">Loading…</p>
        )}
      </Card>
    </div>
  );
}

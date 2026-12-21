import { useState, type FormEvent } from 'react';
import { useSearchParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Button, Card, EmptyState, Field } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { field, useSubmit } from '../../lib/forms';
import { kindLabel, useMailboxes, type Mailbox } from '../../lib/inbox';
import { can } from '../../lib/permissions';
import { FormMessage } from '../auth/AuthLayout';

const selectClass = 'min-h-11 rounded-md border border-border bg-surface px-2 text-sm';

const connectMessages: Record<string, { tone: 'success' | 'danger'; text: string }> = {
  done: {
    tone: 'success',
    text: 'Mailbox connected. New email will show in the inbox within a few minutes.',
  },
  cancelled: { tone: 'danger', text: 'Connecting was cancelled. Nothing was changed.' },
  failed: { tone: 'danger', text: 'We couldn’t connect that mailbox. Please try again.' },
  expired: {
    tone: 'danger',
    text: 'That took too long or was started by someone else. Please start again.',
  },
};

const statusText: Record<Mailbox['status'], string> = {
  active: 'Receiving',
  needs_reconnect: 'Needs connecting again',
  paused: 'Paused',
  disconnected: 'Disconnected',
};

/** Set up shared inboxes: forwarding addresses and connected mailboxes. */
export function InboxSettingsPage() {
  const me = useMe();
  const [params] = useSearchParams();
  const queryClient = useQueryClient();
  const mailboxes = useMailboxes(true);
  const form = useSubmit();
  const actions = useSubmit();
  const companies = (me.data?.workspace?.companies ?? []).filter((c) =>
    can(me.data, 'inbox.mailbox.manage', c.id),
  );
  const groupWide = Boolean(
    me.data?.permissions?.owner || me.data?.permissions?.group.includes('inbox.mailbox.manage'),
  );
  const [scope, setScope] = useState<string>('');
  const companyId = scope === 'group' ? null : scope || companies[0]?.id || null;
  const notice = connectMessages[params.get('connect') ?? ''];
  const providers = mailboxes.data?.providers;

  async function refresh() {
    await queryClient.invalidateQueries({ queryKey: ['mailboxes'] });
  }

  async function addForwarding(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const publicAddress = field(data, 'public_address');
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/inbox/mailboxes', {
          body: {
            company_id: companyId,
            name: field(data, 'name'),
            public_address: publicAddress || null,
          } as never,
        }),
      ),
    );
    if (ok) await refresh();
  }

  async function connect(provider: 'microsoft' | 'google', forCompany: string | null = companyId) {
    const result = await form.run(async () =>
      unwrap(
        await api.POST('/inbox/mailboxes/connect', {
          body: {
            provider,
            company_id: forCompany,
            name: provider === 'google' ? 'Gmail' : 'Outlook',
          } as never,
        }),
      ),
    );
    const url = (result as { url?: string } | undefined)?.url;
    if (url) window.location.assign(url);
  }

  async function change(m: Mailbox, body: Record<string, unknown>) {
    const ok = await actions.run(async () =>
      unwrap(
        await api.PATCH('/inbox/mailboxes/{mailbox}', {
          params: { path: { mailbox: m.id } },
          body: body as never,
        }),
      ),
    );
    if (ok) await refresh();
  }

  async function disconnect(m: Mailbox) {
    if (!window.confirm(`Stop receiving email in “${m.name}”? Emails so far stay in the inbox.`))
      return;
    const ok = await actions.run(async () => {
      const result = await api.DELETE('/inbox/mailboxes/{mailbox}', {
        params: { path: { mailbox: m.id } },
      });
      if (!result.response.ok) unwrap(result); // throws the problem details
      return true;
    });
    if (ok) await refresh();
  }

  const companyName = (id: string | null) =>
    id === null
      ? `${me.data?.workspace?.name ?? 'Group'} (whole group)`
      : (me.data?.workspace?.companies.find((c) => c.id === id)?.name ?? '');

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6">
      <div>
        <h1 className="text-2xl font-bold">Inbox settings</h1>
        <p className="text-sm text-text-muted">
          Bring customer email into one shared inbox per company, or one for the whole group.
        </p>
      </div>
      {notice ? <FormMessage tone={notice.tone} message={notice.text} /> : null}

      <Card title="Add a mailbox">
        <div className="flex flex-col gap-4">
          <label className="flex flex-col gap-1 text-sm">
            For
            <select
              aria-label="For"
              className={selectClass}
              value={scope}
              onChange={(e) => setScope(e.currentTarget.value)}
            >
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
              {groupWide ? <option value="group">{companyName(null)}</option> : null}
            </select>
          </label>

          <div className="flex flex-col gap-2">
            <h3 className="text-sm font-semibold">Connect your mailbox (recommended)</h3>
            <p className="text-sm text-text-muted">
              Replies go out from your real address, in the same thread.
            </p>
            <div className="flex flex-wrap gap-2">
              <Button
                variant="secondary"
                disabled={!providers?.microsoft}
                onClick={() => void connect('microsoft')}
              >
                Connect Microsoft 365
              </Button>
              <Button
                variant="secondary"
                disabled={!providers?.google}
                onClick={() => void connect('google')}
              >
                Connect Google
              </Button>
            </div>
            {providers && (!providers.microsoft || !providers.google) ? (
              <p className="text-xs text-text-muted">
                Some connections aren’t switched on yet. A forwarding address works with any email
                provider.
              </p>
            ) : null}
          </div>

          <form
            onSubmit={(e) => void addForwarding(e)}
            className="flex flex-col gap-3 border-t border-border pt-4"
          >
            <h3 className="text-sm font-semibold">Or use a forwarding address</h3>
            <p className="text-sm text-text-muted">
              Works with any email provider. We give you an address; set your mailbox to forward to
              it.
            </p>
            <Field
              label="Name"
              name="name"
              required
              defaultValue="Support"
              error={form.fieldErrors.name}
            />
            <Field
              label="Address your customers write to (optional)"
              name="public_address"
              type="email"
              placeholder="info@yourcompany.co.za"
              hint="Replies are sent with this as the reply address, so answers come back here."
              error={form.fieldErrors.public_address}
            />
            <FormMessage message={form.message} />
            <Button type="submit" loading={form.busy}>
              Get a forwarding address
            </Button>
          </form>
        </div>
      </Card>

      <Card title="Mailboxes">
        <FormMessage message={actions.message} />
        {mailboxes.data?.data.length === 0 ? (
          <EmptyState
            title="No mailboxes yet"
            message="Add one above and customer emails start arriving in the inbox."
          />
        ) : (
          <ul className="flex flex-col divide-y divide-border">
            {mailboxes.data?.data.map((m) => (
              <li key={m.id} className="flex flex-col gap-1 py-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <span className="font-semibold">
                    {m.name}{' '}
                    <span className="text-xs font-normal text-text-muted">
                      · {kindLabel[m.kind]} · {companyName(m.company_id)}
                    </span>
                  </span>
                  <span
                    className={`text-xs ${m.status === 'active' ? 'text-success' : 'text-danger'}`}
                  >
                    {statusText[m.status]}
                  </span>
                </div>
                {m.kind === 'forwarding' ? (
                  <p className="text-sm">
                    Forward your email to{' '}
                    <code className="break-all rounded bg-surface-muted px-1">{m.address}</code>
                    {m.public_address ? ` · replies use ${m.public_address}` : ''}
                  </p>
                ) : (
                  <p className="text-sm">
                    {m.address}
                    {m.last_synced_at
                      ? ` · checked ${new Date(m.last_synced_at).toLocaleTimeString('en-ZA')}`
                      : ''}
                  </p>
                )}
                {m.problem ? <p className="text-sm text-danger">{m.problem}</p> : null}
                {m.status !== 'disconnected' ? (
                  <div className="flex flex-wrap gap-2">
                    {m.status === 'needs_reconnect' && m.kind !== 'forwarding' ? (
                      <Button
                        variant="secondary"
                        onClick={() => void connect(m.kind as 'microsoft' | 'google', m.company_id)}
                      >
                        Connect again
                      </Button>
                    ) : null}
                    {m.status === 'active' || m.status === 'paused' ? (
                      <Button
                        variant="ghost"
                        onClick={() => void change(m, { paused: m.status === 'active' })}
                      >
                        {m.status === 'active' ? 'Pause' : 'Start receiving again'}
                      </Button>
                    ) : null}
                    <Button variant="ghost" onClick={() => void disconnect(m)}>
                      Disconnect
                    </Button>
                  </div>
                ) : null}
              </li>
            ))}
          </ul>
        )}
      </Card>
    </div>
  );
}

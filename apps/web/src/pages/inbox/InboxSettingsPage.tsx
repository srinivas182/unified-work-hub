import { useState, type FormEvent } from 'react';
import { Mail as MailIcon } from 'lucide-react';
import { useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, EmptyState, Field } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { field, useSubmit } from '../../lib/forms';
import { kindLabel, useMailboxes, type Mailbox, type WhatsAppTemplate } from '../../lib/inbox';
import { getJson } from '../../lib/jobs';
import { can, memberCompanies } from '../../lib/permissions';
import { FormMessage } from '../auth/AuthLayout';
import { SavedRepliesCard } from './SavedRepliesCard';
import { confirmAction } from '../../lib/confirm';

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
  const wa = useSubmit();
  const companies = memberCompanies(me.data).filter((c) =>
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
            label: field(data, 'label') || null,
            public_address: publicAddress || null,
          } as never,
        }),
      ),
    );
    if (ok) await refresh();
  }

  async function connectWhatsApp(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const target = e.currentTarget;
    const data = new FormData(target);
    const ok = await wa.run(async () =>
      unwrap(
        await api.POST('/inbox/mailboxes/whatsapp', {
          body: {
            company_id: companyId,
            name: field(data, 'wa_name') || 'WhatsApp',
            phone_number_id: field(data, 'phone_number_id'),
            account_id: field(data, 'account_id'),
            access_token: field(data, 'access_token'),
          } as never,
        }),
      ),
    );
    if (ok) {
      target.reset();
      await refresh();
    }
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

  /** Sprint 57G: a new address; hard to guess adds six random letters, so guessed spam stops. */
  async function newAddress(m: Mailbox, hardToGuess: boolean) {
    const question = hardToGuess
      ? `Give “${m.name}” a hard-to-guess address? The old address stops working straight away, so change your email forwarding to the new one.`
      : `Go back to an easy-to-read address for “${m.name}”? The current address stops working straight away.`;
    if (!(await confirmAction(question, { confirmLabel: 'Change address' }))) return;
    const ok = await actions.run(async () =>
      unwrap(
        await api.POST(
          '/inbox/mailboxes/{mailbox}/new-address' as never,
          {
            params: { path: { mailbox: m.id } },
            body: { hard_to_guess: hardToGuess },
          } as never,
        ),
      ),
    );
    if (ok) await refresh();
  }

  async function disconnect(m: Mailbox) {
    if (
      !(await confirmAction(
        `Stop receiving email in “${m.name}”? Emails so far stay in the inbox.`,
      ))
    )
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
      {companies.length > 0 || groupWide ? <SavedRepliesCard companyId={companyId} /> : null}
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

          <details className="border-t border-border pt-4">
            <summary className="cursor-pointer text-sm font-semibold">
              Connect a WhatsApp Business number
            </summary>
            <form onSubmit={(e) => void connectWhatsApp(e)} className="mt-3 flex flex-col gap-3">
              <p className="text-sm text-text-muted">
                From Meta Business Manager (WhatsApp Manager, API setup): the phone number ID, the
                WhatsApp Business Account ID and a permanent access token from a system user.
                Customer WhatsApps then arrive in this inbox.
              </p>
              <Field label="Name" name="wa_name" defaultValue="WhatsApp" />
              <Field
                label="Phone number ID"
                name="phone_number_id"
                inputMode="numeric"
                required
                error={wa.fieldErrors.phone_number_id}
              />
              <Field
                label="WhatsApp Business Account ID"
                name="account_id"
                inputMode="numeric"
                required
                error={wa.fieldErrors.account_id}
              />
              <Field
                label="Access token"
                name="access_token"
                type="password"
                autoComplete="off"
                required
                error={wa.fieldErrors.access_token}
              />
              <FormMessage message={wa.message} />
              <Button type="submit" variant="secondary" loading={wa.busy}>
                Connect WhatsApp
              </Button>
            </form>
          </details>

          <form
            onSubmit={(e) => void addForwarding(e)}
            className="flex flex-col gap-3 border-t border-border pt-4"
          >
            <h3 className="text-sm font-semibold">Or add another forwarding address</h3>
            <p className="text-sm text-text-muted">
              Each company already has its own address, like ekasi-it-solutions@in.… Add more for a
              team, such as support or accounts. Works with any email provider: set your mailbox to
              forward to it.
            </p>
            <Field
              label="Name"
              name="name"
              required
              defaultValue="Support"
              error={form.fieldErrors.name}
            />
            <Field
              label="Word in the address (optional)"
              name="label"
              placeholder="support"
              hint="Gives an address like ekasi-it-solutions-support@in.… Letters, numbers and spaces."
              error={form.fieldErrors.label}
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
            icon={MailIcon}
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
                {m.kind === 'whatsapp' && m.status === 'active' ? (
                  <JobUpdates mailbox={m} onSaved={refresh} />
                ) : null}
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
                    {m.kind === 'forwarding' ? (
                      HARD.test(m.address) ? (
                        <Button variant="ghost" onClick={() => void newAddress(m, false)}>
                          Easy-to-read address
                        </Button>
                      ) : (
                        <Button variant="ghost" onClick={() => void newAddress(m, true)}>
                          Make it hard to guess
                        </Button>
                      )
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

      <BlockedSendersCard companyName={companyName} />
    </div>
  );
}

/** An address made hard to guess ends in six random letters and numbers (57G). */
const HARD = /-[a-hj-km-np-z2-9]{6}@/;

interface Blocked {
  id: string;
  address: string;
  whole_domain: boolean;
  company_id: string | null;
  times_blocked: number;
}

/** Blocked senders (Sprint 57G): who is blocked, how many emails were stopped, and Unblock. */
function BlockedSendersCard({ companyName }: { companyName: (id: string | null) => string }) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const list = useQuery({
    queryKey: ['inbox', 'blocked-senders'],
    queryFn: async () => (await getJson<{ data: Blocked[] }>('inbox/blocked-senders')).data,
  });

  async function unblock(b: Blocked) {
    const ok = await act.run(async () => {
      const result = await api.DELETE(
        '/inbox/blocked-senders/{blocked}' as never,
        {
          params: { path: { blocked: b.id } },
        } as never,
      );
      if (!(result as { response: Response }).response.ok) unwrap(result as never);
      return true;
    });
    if (ok) await queryClient.invalidateQueries({ queryKey: ['inbox', 'blocked-senders'] });
  }

  return (
    <Card title="Blocked senders">
      <p className="text-sm text-text-muted">
        Emails from these senders aren’t kept. Block someone from an email in Possible spam.
      </p>
      <FormMessage message={act.message} />
      {list.data?.length === 0 ? (
        <p className="text-sm text-text-muted">Nobody is blocked.</p>
      ) : (
        <ul className="flex flex-col divide-y divide-border">
          {list.data?.map((b) => (
            <li key={b.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
              <span className="text-sm">
                <span className="font-semibold">
                  {b.whole_domain ? `Everyone at ${b.address.slice(1)}` : b.address}
                </span>{' '}
                <span className="text-xs text-text-muted">
                  · {companyName(b.company_id)} · {b.times_blocked}{' '}
                  {b.times_blocked === 1 ? 'email' : 'emails'} stopped
                </span>
              </span>
              <Button variant="ghost" onClick={() => void unblock(b)}>
                Unblock
              </Button>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}

/** WhatsApp: tell clients about their job with an approved template ({{1}} job number, {{2}} status). */
function JobUpdates({ mailbox, onSaved }: { mailbox: Mailbox; onSaved: () => Promise<void> }) {
  const form = useSubmit();
  const templates = useQuery({
    queryKey: ['wa-templates', mailbox.id],
    queryFn: async () =>
      (await getJson<{ data: WhatsAppTemplate[] }>(`inbox/mailboxes/${mailbox.id}/templates`)).data,
  });
  const current = mailbox.job_updates
    ? `${mailbox.job_updates.template}|${mailbox.job_updates.language}`
    : '';

  async function save(value: string, when: 'done' | 'every') {
    const [template, language] = value.split('|');
    const ok = await form.run(async () =>
      unwrap(
        await api.PUT('/inbox/mailboxes/{mailbox}/job-updates', {
          params: { path: { mailbox: mailbox.id } },
          body: { job_updates: value ? { template, language, when } : null } as never,
        }),
      ),
    );
    if (ok) await onSaved();
  }

  return (
    <div className="flex flex-wrap items-center gap-2 text-sm">
      <label className="flex items-center gap-2">
        Tell clients about their job with
        <select
          aria-label="Job update template"
          className={selectClass}
          value={current}
          onChange={(e) => void save(e.currentTarget.value, mailbox.job_updates?.when ?? 'done')}
        >
          <option value="">Don’t send updates</option>
          {templates.data
            ?.filter((t) => t.variables <= 2)
            .map((t) => (
              <option key={`${t.name}|${t.language}`} value={`${t.name}|${t.language}`}>
                {t.name} ({t.language})
              </option>
            ))}
        </select>
      </label>
      {mailbox.job_updates ? (
        <select
          aria-label="When"
          className={selectClass}
          value={mailbox.job_updates.when}
          onChange={(e) => void save(current, e.currentTarget.value as 'done' | 'every')}
        >
          <option value="done">when it’s done</option>
          <option value="every">at every step</option>
        </select>
      ) : null}
      <FormMessage message={form.message} />
    </div>
  );
}

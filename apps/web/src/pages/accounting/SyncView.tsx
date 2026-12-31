import { useState } from 'react';
import { PasswordInput } from '../../components/ui';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  ArrowDownLeft,
  ArrowUpRight,
  CheckCircle2,
  CircleAlert,
  Link2,
  RefreshCw,
  Settings2,
} from 'lucide-react';
import { Link } from 'react-router';
import {
  ago,
  longDate,
  syncSummary,
  useSyncStatus,
  type SyncResult,
  type SyncStatus,
} from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { money, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { MoveOver, SideBySideCheck } from './MoveOver';

const marks: Record<string, { initials: string; color: string }> = {
  xero: { initials: 'X', color: '#13B5EA' },
  sage: { initials: 'S', color: '#00A63E' },
  quickbooks: { initials: 'QB', color: '#2CA01C' },
};

function Mark({ provider }: { provider: string }) {
  const m = marks[provider] ?? { initials: '?', color: '#64748B' };
  return (
    <span
      aria-hidden
      className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg text-sm font-bold text-white"
      style={{ backgroundColor: m.color }}
    >
      {m.initials}
    </span>
  );
}

/**
 * Accounting → Set-up → Sync (Sprint 36A): keep Xero in step with the
 * invoices and payments here, both ways, without capturing anything twice.
 */
export function SyncView({
  companyId,
  canManage,
  canPost,
  startsOn,
}: {
  companyId: string;
  canManage: boolean;
  canPost: boolean;
  startsOn: string;
}) {
  const status = useSyncStatus(companyId);
  const queryClient = useQueryClient();
  const [editing, setEditing] = useState(false);
  const s = status.data;
  if (!s) return <p className="text-sm text-text-muted">Checking the sync…</p>;
  const c = s.connection;

  if (!c)
    return (
      <div className="flex flex-col gap-4">
        <Start companyId={companyId} status={s} canManage={canManage} />
        <MoveOver
          companyId={companyId}
          name={null}
          startsOn={startsOn}
          connected={false}
          canPost={canPost}
        />
      </div>
    );
  if (c.status === 'choose')
    return <ChooseOrganisation companyId={companyId} name={c.provider_name} />;
  if (c.status === 'setup' || editing)
    return (
      <Settings
        companyId={companyId}
        status={s}
        canManage={canManage}
        onDone={() => setEditing(false)}
        onCancel={c.status === 'setup' ? undefined : () => setEditing(false)}
      />
    );
  return (
    <Connected
      companyId={companyId}
      status={s}
      canManage={canManage}
      onEdit={() => setEditing(true)}
    >
      {c.status === 'connected' ? (
        <>
          <SideBySideCheck
            companyId={companyId}
            name={c.provider_name}
            bringing={c.bring}
            canManage={canManage}
            onSwitch={async () => {
              await sendJson('PUT', 'accounting/sync/settings', {
                company_id: companyId,
                start_on: c.start_on,
                send: c.send,
                bring: false,
                sales_account: c.sales_account,
                bank_account: c.bank_account,
                bank_account_name: c.bank_account_name,
              });
              await queryClient.invalidateQueries({ queryKey: ['accounting-sync'] });
            }}
          />
          <MoveOver
            companyId={companyId}
            name={c.provider_name}
            startsOn={startsOn}
            connected
            canPost={canPost}
          />
        </>
      ) : null}
    </Connected>
  );
}

function useConnect(companyId: string) {
  const form = useSubmit();
  async function connect(provider: string) {
    const r = await form.run(() =>
      sendJson<{ data: { url: string } }>('POST', 'accounting/sync/connect', {
        company_id: companyId,
        provider,
        redirect_uri: `${window.location.origin}/accounting/sync-return`,
      }),
    );
    if (r) window.location.assign(r.data.url);
  }
  return { form, connect };
}

function Start({
  companyId,
  status,
  canManage,
}: {
  companyId: string;
  status: SyncStatus;
  canManage: boolean;
}) {
  const { form, connect } = useConnect(companyId);
  return (
    <div className="flex flex-col gap-4">
      <section className="rounded-lg border border-border bg-surface p-5">
        <h2 className="text-lg font-semibold">Keep your accounting software in step</h2>
        <p className="mt-1 max-w-2xl text-sm text-text-muted">
          If your accountant works in Xero, Sage or QuickBooks, keep using it. Each side gets the
          other’s invoices and payments, so nobody types anything twice.
        </p>
        <ul className="mt-4 grid gap-3 text-sm sm:grid-cols-3">
          <li className="flex gap-2">
            <ArrowUpRight aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-brand" />
            Invoices, credit notes and payments made here appear there.
          </li>
          <li className="flex gap-2">
            <ArrowDownLeft aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-brand" />
            Invoices and payments made there come here, and post to these books.
          </li>
          <li className="flex gap-2">
            <Link2 aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-brand" />
            Anything already in both is matched, not copied.
          </li>
        </ul>
      </section>
      <div className="grid gap-3 sm:grid-cols-3">
        {status.available.map((p) => (
          <div
            key={p.key}
            className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
          >
            <div className="flex items-center gap-3">
              <Mark provider={p.key} />
              <div>
                <p className="font-semibold">{p.name}</p>
                <p className="text-xs text-text-muted">Invoices and payments, both ways</p>
              </div>
            </div>
            {!p.keys_connected ? (
              <p className="text-sm text-text-muted">
                An admin connects {p.name} once for the group under{' '}
                <Link to="/settings/integrations" className="font-semibold text-brand underline">
                  Integrations → Accounting software
                </Link>
                .
              </p>
            ) : canManage && p.sign_in === 'login' ? (
              <LoginForm companyId={companyId} provider={p.key} name={p.name} />
            ) : canManage ? (
              <button
                type="button"
                onClick={() => void connect(p.key)}
                disabled={form.busy}
                className="min-h-10 rounded-md bg-brand px-3 text-sm font-semibold text-white disabled:opacity-60"
              >
                Connect to {p.name}
              </button>
            ) : (
              <p className="text-sm text-text-muted">Ask someone who manages the books.</p>
            )}
          </div>
        ))}
      </div>
      <FormMessage message={form.message} />
    </div>
  );
}

/** Sage (South Africa) signs in with a Sage user rather than its own page. */
function LoginForm({
  companyId,
  provider,
  name,
  again = false,
}: {
  companyId: string;
  provider: string;
  name: string;
  again?: boolean;
}) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  async function submit(e: React.FormEvent) {
    e.preventDefault();
    const r = await form.run(() =>
      sendJson('POST', 'accounting/sync/login', {
        company_id: companyId,
        provider,
        username,
        password,
      }),
    );
    if (r !== undefined) void queryClient.invalidateQueries({ queryKey: ['accounting-sync'] });
  }
  return (
    <form onSubmit={(e) => void submit(e)} className="flex w-full flex-col gap-2 text-sm">
      <label className="flex flex-col gap-1">
        <span className="text-xs text-text-muted">{name} user’s email address</span>
        <input
          type="email"
          autoComplete="off"
          value={username}
          onChange={(e) => setUsername(e.target.value)}
          className="min-h-10 rounded-md border border-border bg-surface px-2"
          required
        />
      </label>
      <label className="flex flex-col gap-1">
        <span className="text-xs text-text-muted">Password</span>
        <PasswordInput
          type="password"
          autoComplete="new-password"
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          className="min-h-10 rounded-md border border-border bg-surface px-2"
          required
        />
      </label>
      <p className="text-xs text-text-muted">
        A {name} user just for the sync is best. The password is kept encrypted.
      </p>
      <button
        type="submit"
        disabled={form.busy}
        className="min-h-10 rounded-md bg-brand px-3 font-semibold text-white disabled:opacity-60"
      >
        {again ? 'Sign in again' : `Connect to ${name}`}
      </button>
      <FormMessage message={form.message} />
    </form>
  );
}

function ChooseOrganisation({ companyId, name }: { companyId: string; name: string }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const orgs = useQuery({
    queryKey: ['accounting-sync-orgs', companyId],
    queryFn: async () =>
      (
        await getJson<{ data: { id: string; name: string }[] }>(
          `accounting/sync/organisations?${new URLSearchParams({ company_id: companyId }).toString()}`,
        )
      ).data,
  });
  const [picked, setPicked] = useState('');
  async function save() {
    const r = await form.run(() =>
      sendJson('PUT', 'accounting/sync/organisation', {
        company_id: companyId,
        organisation_id: picked,
      }),
    );
    if (r !== undefined) void queryClient.invalidateQueries({ queryKey: ['accounting-sync'] });
  }
  return (
    <section className="max-w-xl rounded-lg border border-border bg-surface p-5">
      <h2 className="text-lg font-semibold">Which {name} organisation is this company?</h2>
      <p className="mt-1 text-sm text-text-muted">You shared more than one when you signed in.</p>
      <fieldset className="mt-4 flex flex-col gap-2">
        <legend className="sr-only">Organisation</legend>
        {(orgs.data ?? []).map((o) => (
          <label
            key={o.id}
            className={`flex min-h-11 cursor-pointer items-center gap-3 rounded-md border px-3 text-sm ${picked === o.id ? 'border-brand bg-brand/5' : 'border-border'}`}
          >
            <input
              type="radio"
              name="organisation"
              value={o.id}
              checked={picked === o.id}
              onChange={() => setPicked(o.id)}
            />
            {o.name}
          </label>
        ))}
      </fieldset>
      <button
        type="button"
        disabled={!picked || form.busy}
        onClick={() => void save()}
        className="mt-4 min-h-10 rounded-md bg-brand px-4 text-sm font-semibold text-white disabled:opacity-50"
      >
        Continue
      </button>
      <FormMessage message={form.message} />
    </section>
  );
}

function Settings({
  companyId,
  status,
  canManage,
  onDone,
  onCancel,
}: {
  companyId: string;
  status: SyncStatus;
  canManage: boolean;
  onDone: () => void;
  onCancel: (() => void) | undefined;
}) {
  const c = status.connection!;
  const queryClient = useQueryClient();
  const form = useSubmit();
  const accounts = useQuery({
    queryKey: ['accounting-sync-accounts', companyId],
    queryFn: async () =>
      (
        await getJson<{
          data: { sales: { code: string; name: string }[]; bank: { id: string; name: string }[] };
        }>(`accounting/sync/accounts?${new URLSearchParams({ company_id: companyId }).toString()}`)
      ).data,
  });
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  const [startOn, setStartOn] = useState(c.start_on ?? `${today.slice(0, 8)}01`);
  const [send, setSend] = useState(c.send);
  const [bring, setBring] = useState(c.bring);
  const [sales, setSales] = useState(c.sales_account ?? '');
  const [bank, setBank] = useState(c.bank_account ?? '');
  const salesList = accounts.data?.sales ?? [];
  const bankList = accounts.data?.bank ?? [];
  const salesValue = sales || salesList[0]?.code || '';
  const bankValue = bank || bankList[0]?.id || '';

  async function save() {
    const r = await form.run(() =>
      sendJson('PUT', 'accounting/sync/settings', {
        company_id: companyId,
        start_on: startOn,
        send,
        bring,
        sales_account: send ? salesValue : null,
        bank_account: send ? bankValue : null,
        bank_account_name: send ? (bankList.find((b) => b.id === bankValue)?.name ?? null) : null,
      }),
    );
    if (r === undefined) return;
    if (c.status === 'setup')
      await form.run(() => sendJson('POST', 'accounting/sync/run', { company_id: companyId }));
    void queryClient.invalidateQueries({ queryKey: ['accounting-sync'] });
    onDone();
  }

  const name = c.provider_name;
  return (
    <section className="max-w-2xl rounded-lg border border-border bg-surface p-5">
      <div className="flex items-center gap-3">
        <Mark provider={c.provider} />
        <div>
          <h2 className="text-lg font-semibold">
            {c.status === 'setup' ? `Connected to ${name}` : 'What syncs'}
          </h2>
          <p className="text-sm text-text-muted">{c.organisation}</p>
        </div>
      </div>

      <label className="mt-5 flex max-w-xs flex-col gap-1 text-sm">
        <span className="font-semibold">Start from</span>
        <input
          type="date"
          value={startOn}
          onChange={(e) => e.target.value && setStartOn(e.target.value)}
          className="min-h-10 rounded-md border border-border bg-surface px-2"
        />
        <span className="text-xs text-text-muted">
          Invoices and payments from this date sync. Earlier ones stay where they are.
        </span>
      </label>

      <fieldset className="mt-5 grid gap-3 sm:grid-cols-2">
        <legend className="mb-2 text-sm font-semibold">Which way</legend>
        {[
          {
            on: send,
            set: setSend,
            icon: ArrowUpRight,
            title: `Send to ${name}`,
            text: 'Invoices, credit notes and payments made here.',
          },
          {
            on: bring,
            set: setBring,
            icon: ArrowDownLeft,
            title: `Bring from ${name}`,
            text: `Invoices and payments made in ${name}.`,
          },
        ].map((w) => (
          <label
            key={w.title}
            className={`flex cursor-pointer items-start gap-3 rounded-md border p-3 text-sm ${w.on ? 'border-brand bg-brand/5' : 'border-border'}`}
          >
            <input
              type="checkbox"
              checked={w.on}
              onChange={(e) => w.set(e.target.checked)}
              className="mt-0.5 h-4 w-4 shrink-0"
            />
            <span className="flex flex-col">
              <span className="flex items-center gap-1 font-semibold">
                <w.icon aria-hidden className="h-4 w-4 text-brand" /> {w.title}
              </span>
              <span className="text-text-muted">{w.text}</span>
            </span>
          </label>
        ))}
      </fieldset>

      {send ? (
        <div className="mt-5 grid gap-3 sm:grid-cols-2">
          <label className="flex flex-col gap-1 text-sm">
            <span className="font-semibold">Income goes to</span>
            <select
              value={salesValue}
              onChange={(e) => setSales(e.target.value)}
              className="min-h-10 rounded-md border border-border bg-surface px-2"
            >
              {salesList.map((a) => (
                <option key={a.code} value={a.code}>
                  {a.name}
                </option>
              ))}
            </select>
            <span className="text-xs text-text-muted">An income account in {name}.</span>
          </label>
          <label className="flex flex-col gap-1 text-sm">
            <span className="font-semibold">Payments go into</span>
            <select
              value={bankValue}
              onChange={(e) => setBank(e.target.value)}
              className="min-h-10 rounded-md border border-border bg-surface px-2"
            >
              {bankList.map((a) => (
                <option key={a.id} value={a.id}>
                  {a.name}
                </option>
              ))}
            </select>
            <span className="text-xs text-text-muted">
              The bank account in {name}, so payments reconcile there.
            </span>
          </label>
        </div>
      ) : null}

      {!send && !bring ? (
        <p className="mt-3 text-sm text-amber-900">Choose at least one way.</p>
      ) : null}
      {canManage ? (
        <div className="mt-5 flex items-center gap-3">
          <button
            type="button"
            onClick={() => void save()}
            disabled={form.busy || (!send && !bring)}
            className="min-h-10 rounded-md bg-brand px-4 text-sm font-semibold text-white disabled:opacity-50"
          >
            {c.status === 'setup' ? 'Start syncing' : 'Save'}
          </button>
          {onCancel ? (
            <button type="button" onClick={onCancel} className="text-sm underline">
              Cancel
            </button>
          ) : null}
        </div>
      ) : null}
      <FormMessage message={form.message} />
    </section>
  );
}

const kindLabel = {
  invoice: 'Invoice',
  credit_note: 'Credit note',
  payment: 'Payment on',
} as const;

function Connected({
  companyId,
  status,
  canManage,
  onEdit,
  children,
}: {
  companyId: string;
  status: SyncStatus;
  canManage: boolean;
  onEdit: () => void;
  children?: React.ReactNode;
}) {
  const c = status.connection!;
  const name = c.provider_name;
  const signIn = status.available.find((p) => p.key === c.provider)?.sign_in ?? 'page';
  const queryClient = useQueryClient();
  const form = useSubmit();
  const { form: reconnectForm, connect } = useConnect(companyId);
  const [result, setResult] = useState<SyncResult | null>(null);
  const [confirmOff, setConfirmOff] = useState(false);
  const [now] = useState(() => Date.now());
  const k = status.counts;

  async function run() {
    const r = await form.run(() =>
      sendJson<{ data: { result: SyncResult } }>('POST', 'accounting/sync/run', {
        company_id: companyId,
      }),
    );
    if (r) setResult(r.data.result);
    void queryClient.invalidateQueries({ queryKey: ['accounting-sync'] });
  }
  async function dismiss(id: string) {
    await form.run(() =>
      sendJson(
        'DELETE',
        `accounting/sync/issues/${id}?${new URLSearchParams({ company_id: companyId }).toString()}`,
      ),
    );
    void queryClient.invalidateQueries({ queryKey: ['accounting-sync'] });
  }
  async function disconnect() {
    const r = await form.run(() =>
      sendJson(
        'DELETE',
        `accounting/sync?${new URLSearchParams({ company_id: companyId }).toString()}`,
      ),
    );
    if (r !== undefined) void queryClient.invalidateQueries({ queryKey: ['accounting-sync'] });
  }

  const tiles = [
    {
      icon: ArrowUpRight,
      title: `Sent to ${name}`,
      main: k.sent_invoices,
      extra: k.sent_payments,
    },
    {
      icon: ArrowDownLeft,
      title: `Brought from ${name}`,
      main: k.brought_invoices,
      extra: k.brought_payments,
    },
  ];

  return (
    <div className="flex flex-col gap-4">
      <section className="flex flex-wrap items-center gap-3 rounded-lg border border-border bg-surface p-4">
        <Mark provider={c.provider} />
        <div className="min-w-0 flex-1 basis-56">
          {c.status === 'reconnect' ? (
            <p className="flex items-center gap-1.5 font-semibold text-amber-900">
              <CircleAlert aria-hidden className="h-4 w-4" /> {name} asked you to sign in again
            </p>
          ) : (
            <p className="flex items-center gap-1.5 font-semibold">
              <span aria-hidden className="h-2 w-2 rounded-full bg-emerald-500" /> In step with{' '}
              {name}
            </p>
          )}
          <p className="text-sm text-text-muted">
            {c.organisation} · from {longDate(c.start_on ?? '')} · last synced{' '}
            {ago(c.last_synced_at, now)}
            {c.send && c.bring
              ? ' · both ways'
              : c.send
                ? ` · to ${name} only`
                : ` · from ${name} only`}
          </p>
        </div>
        {canManage ? (
          <div className="flex w-full flex-wrap items-center gap-2 sm:w-auto">
            {c.status === 'reconnect' && signIn === 'login' ? (
              <LoginForm companyId={companyId} provider={c.provider} name={name} again />
            ) : c.status === 'reconnect' ? (
              <button
                type="button"
                onClick={() => void connect(c.provider)}
                disabled={reconnectForm.busy}
                className="min-h-10 rounded-md bg-brand px-3 text-sm font-semibold text-white"
              >
                Reconnect
              </button>
            ) : (
              <button
                type="button"
                onClick={() => void run()}
                disabled={form.busy}
                className="inline-flex min-h-10 items-center gap-1.5 rounded-md bg-brand px-3 text-sm font-semibold text-white disabled:opacity-60"
              >
                <RefreshCw aria-hidden className={`h-4 w-4 ${form.busy ? 'animate-spin' : ''}`} />
                {form.busy ? 'Syncing…' : 'Sync now'}
              </button>
            )}
            <button
              type="button"
              onClick={onEdit}
              className="inline-flex min-h-10 items-center gap-1.5 rounded-md border border-border px-3 text-sm"
            >
              <Settings2 aria-hidden className="h-4 w-4" /> What syncs
            </button>
          </div>
        ) : null}
      </section>

      {result ? (
        <p role="status" className="flex items-center gap-2 text-sm text-emerald-800">
          <CheckCircle2 aria-hidden className="h-4 w-4" /> {syncSummary(result, name)}
        </p>
      ) : null}
      {c.last_error && c.status !== 'reconnect' ? (
        <p className="text-sm text-amber-900">{c.last_error}</p>
      ) : null}
      <FormMessage message={form.message ?? reconnectForm.message} />

      <div className="grid gap-3 sm:grid-cols-3">
        {tiles.map((t) => (
          <div key={t.title} className="rounded-lg border border-border bg-surface p-4">
            <p className="flex items-center gap-1.5 text-sm text-text-muted">
              <t.icon aria-hidden className="h-4 w-4 text-brand" /> {t.title}
            </p>
            <p className="mt-1 text-2xl font-semibold tabular-nums">
              {t.main}{' '}
              <span className="text-sm font-normal text-text-muted">
                invoice{t.main === 1 ? '' : 's'}
              </span>
            </p>
            <p className="text-sm text-text-muted">
              {t.extra} payment{t.extra === 1 ? '' : 's'}
            </p>
          </div>
        ))}
        <div className="rounded-lg border border-border bg-surface p-4">
          <p className="flex items-center gap-1.5 text-sm text-text-muted">
            <Link2 aria-hidden className="h-4 w-4 text-brand" /> Matched, already in both
          </p>
          <p className="mt-1 text-2xl font-semibold tabular-nums">{k.matched}</p>
          <p className="text-sm text-text-muted">linked instead of copied</p>
        </div>
      </div>

      {status.issues.length > 0 ? (
        <section className="rounded-lg border border-amber-300 bg-amber-50 p-4">
          <h3 className="flex items-center gap-1.5 font-semibold text-amber-900">
            <CircleAlert aria-hidden className="h-4 w-4" /> Needs a look ({status.issues.length})
          </h3>
          <ul className="mt-2 divide-y divide-amber-200">
            {status.issues.map((i) => (
              <li key={i.id} className="flex flex-wrap items-start gap-x-3 gap-y-1 py-2 text-sm">
                <span className="font-semibold">{i.label}</span>
                <span className="min-w-0 flex-1">{i.message}</span>
                {canManage ? (
                  <button
                    type="button"
                    onClick={() => void dismiss(i.id)}
                    className="text-xs text-text-muted underline"
                  >
                    Dismiss
                  </button>
                ) : null}
              </li>
            ))}
          </ul>
        </section>
      ) : null}

      <section className="rounded-lg border border-border bg-surface">
        <h3 className="border-b border-border px-4 py-2 text-sm font-semibold">Latest</h3>
        {status.activity.length === 0 ? (
          <p className="px-4 py-3 text-sm text-text-muted">
            Nothing yet. New invoices and payments sync every half hour, or press Sync now.
          </p>
        ) : (
          <ul className="divide-y divide-border">
            {status.activity.map((a, n) => {
              const Icon =
                a.origin === 'here' ? ArrowUpRight : a.origin === 'there' ? ArrowDownLeft : Link2;
              const where =
                a.origin === 'here'
                  ? `sent to ${name}`
                  : a.origin === 'there'
                    ? `brought from ${name}`
                    : 'matched, was in both';
              return (
                <li key={n} className="flex items-start gap-3 px-4 py-2 text-sm sm:items-center">
                  <Icon aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-brand sm:mt-0" />
                  <span className="min-w-0 flex-1">
                    {kindLabel[a.kind]} <span className="font-semibold">{a.label}</span> {where}
                    <span className="block text-xs text-text-muted sm:hidden">
                      {ago(a.at, now)}
                    </span>
                  </span>
                  {a.amount_minor !== null ? (
                    <span className="whitespace-nowrap tabular-nums">{money(a.amount_minor)}</span>
                  ) : null}
                  <span className="hidden w-28 text-right text-xs text-text-muted sm:inline">
                    {ago(a.at, now)}
                  </span>
                </li>
              );
            })}
          </ul>
        )}
      </section>

      {children}

      {canManage ? (
        <div className="text-sm">
          {confirmOff ? (
            <p className="flex flex-wrap items-center gap-3">
              Stop syncing with {name}? Nothing already synced is removed from either side.
              <button
                type="button"
                onClick={() => void disconnect()}
                className="font-semibold text-red-700 underline"
              >
                Stop syncing
              </button>
              <button type="button" onClick={() => setConfirmOff(false)} className="underline">
                Keep it
              </button>
            </p>
          ) : (
            <button
              type="button"
              onClick={() => setConfirmOff(true)}
              className="text-text-muted underline"
            >
              Disconnect {name}
            </button>
          )}
        </div>
      ) : null}
    </div>
  );
}

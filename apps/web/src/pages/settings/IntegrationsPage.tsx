import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  AlertTriangle,
  CheckCircle2,
  ChevronDown,
  Copy,
  ExternalLink,
  Lightbulb,
  Lock,
  Mail,
  Plug,
  RefreshCw,
  Search,
  Trash2,
  X,
} from 'lucide-react';
import { Button, PasswordInput } from '../../components/ui';
import { SupplierRequestsBanner, SupplierSystems } from './SupplierSystems';
import { DriveCopiesCard } from './DriveCopiesCard';
import { moduleOn } from '../../lib/modules';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { api, unwrap, useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import {
  connectionFor,
  stateOf,
  useIntegrations,
  type IntegrationConnection,
  type IntegrationEntry,
  type IntegrationField,
} from '../../lib/integrations';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';
import { useKeepTyping } from '../../lib/useKeepTyping';

const input = 'min-h-11 w-full rounded-md border bg-surface px-3 text-sm';

/**
 * One place to connect email, WhatsApp, calendars, payments and sending email
 * (Sprint 21A, ADR-0043). Every connection is three steps: get your keys,
 * paste them, test. Nothing is saved until the test passes.
 */
export function IntegrationsPage() {
  const me = useMe();
  const page = useIntegrations();
  const [params, setParams] = useSearchParams();
  const [query, setQuery] = useState('');
  const [category, setCategory] = useState<string>('all');
  const search = useRef<HTMLInputElement>(null);

  const companies = memberCompanies(me.data);
  const manage = page.data?.manage;
  const scopes = [
    ...(manage?.group ? [{ id: null as string | null, name: 'Every company (the group)' }] : []),
    ...companies
      .filter((c) => manage?.companies.includes(c.id))
      .map((c) => ({ id: c.id as string | null, name: c.name })),
  ];
  const [scope, setScope] = useState<string | null | undefined>(undefined);
  const companyId = scope === undefined ? (scopes[0]?.id ?? companies[0]?.id ?? null) : scope;
  const canManage = scopes.some((s) => s.id === companyId);

  const openKey = params.get('connect');
  const open = page.data?.entries.find((e) => e.key === openKey);
  const setOpen = (key: string | null) => {
    const next = new URLSearchParams(params);
    if (key) next.set('connect', key);
    else next.delete('connect');
    setParams(next, { replace: true });
  };

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      const typing = (e.target as HTMLElement | null)?.closest('input, textarea, select');
      if (e.key === '/' && !typing) {
        e.preventDefault();
        search.current?.focus();
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  const entries = (page.data?.entries ?? []).filter((e) => {
    const text = `${e.name} ${e.summary} ${e.best_for}`.toLowerCase();
    return (
      (category === 'all' || e.category === category) && text.includes(query.trim().toLowerCase())
    );
  });
  const connected = (page.data?.entries ?? []).flatMap((e) =>
    (e.personal
      ? e.connections
      : e.connections.filter((c) => c.company_id === companyId || c.company_id === null)
    ).map((c) => ({ entry: e, connection: c })),
  );

  return (
    <div className="mx-auto flex max-w-6xl flex-col gap-5">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Plug aria-hidden className="h-6 w-6 text-brand" /> Integrations
          </h1>
          <p className="text-sm text-text-muted">
            Connect email, WhatsApp, payments and more. Paste your keys and test. No technical
            setup.
          </p>
        </div>
        {scopes.length > 1 ? (
          <label className="flex items-center gap-2 text-sm">
            <span className="font-semibold">Connecting for</span>
            <select
              className="min-h-10 rounded-md border border-border bg-surface px-2"
              value={companyId ?? ''}
              onChange={(e) => setScope(e.target.value === '' ? null : e.target.value)}
            >
              {scopes.map((s) => (
                <option key={s.id ?? 'group'} value={s.id ?? ''}>
                  {s.name}
                </option>
              ))}
            </select>
          </label>
        ) : null}
      </header>

      <SupplierRequestsBanner companyId={companyId} />
      {companyId &&
      moduleOn(me.data, 'drives', companyId) &&
      companiesWhere(me.data, 'drives.copies.manage').includes(companyId) ? (
        <DriveCopiesCard companyId={companyId} />
      ) : null}
      {connected.length > 0 ? (
        <section aria-label="Connected" className="flex flex-wrap gap-2">
          {connected.map(({ entry, connection }) => (
            <button
              key={connection.id}
              type="button"
              onClick={() => setOpen(entry.key)}
              className="flex items-center gap-2 rounded-full border border-border bg-surface py-1 pl-1 pr-3 text-sm shadow-sm hover:border-brand"
            >
              <Mark entry={entry} size="sm" />
              <span className="font-semibold">{entry.name}</span>
              {connection.status === 'connected' ? (
                <CheckCircle2 aria-label="Working" className="h-4 w-4 text-success" />
              ) : (
                <AlertTriangle aria-label="Needs attention" className="h-4 w-4 text-warning" />
              )}
            </button>
          ))}
        </section>
      ) : null}

      <div className="flex flex-wrap items-center gap-2">
        <label className="relative min-w-60 flex-1">
          <span className="sr-only">Search integrations</span>
          <Search aria-hidden className="absolute left-3 top-3 h-4 w-4 text-text-muted" />
          <input
            ref={search}
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder="Search, e.g. Paystack or Gmail  ( / )"
            className={`${input} border-border pl-9`}
          />
        </label>
        <div role="tablist" aria-label="Kinds" className="flex flex-wrap gap-1">
          {[{ key: 'all', name: 'All' }, ...(page.data?.categories ?? [])].map((c) => (
            <button
              key={c.key}
              role="tab"
              aria-selected={category === c.key}
              type="button"
              onClick={() => setCategory(c.key)}
              className={`min-h-9 rounded-full border px-3 text-sm ${category === c.key ? 'border-brand bg-brand text-brand-contrast' : 'border-border bg-surface'}`}
            >
              {c.name}
            </button>
          ))}
        </div>
      </div>

      {page.isLoading ? <p className="text-sm text-text-muted">Loading…</p> : null}
      {(page.data?.categories ?? []).map((cat) => {
        const items = entries.filter((e) => e.category === cat.key);
        if (items.length === 0) return null;
        return (
          <section key={cat.key} aria-labelledby={`cat-${cat.key}`} className="flex flex-col gap-3">
            <div>
              <h2 id={`cat-${cat.key}`} className="text-lg font-semibold">
                {cat.name}
              </h2>
              <p className="text-sm text-text-muted">{cat.summary}</p>
            </div>
            {cat.key === 'payments' ? (
              <p className="flex items-start gap-2 rounded-lg border border-brand/30 bg-brand/5 p-3 text-sm">
                <Lightbulb aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-brand" />
                <span>
                  <strong>Our tip:</strong> connect one card option (Paystack, Payfast, Yoco or
                  Peach) and Ozow for bank payments. Bank payments usually cost you less, and
                  clients choose how to pay.
                </span>
              </p>
            ) : null}
            <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
              {items.map((entry) => (
                <li key={entry.key}>
                  <EntryCard
                    entry={entry}
                    companyId={companyId}
                    onOpen={() => setOpen(entry.key)}
                  />
                </li>
              ))}
            </ul>
          </section>
        );
      })}
      {page.data && entries.length === 0 ? (
        <p className="rounded-lg border border-dashed border-border p-6 text-center text-sm text-text-muted">
          Nothing matches “{query}”. Try another word, or{' '}
          <Link to="/ideas" className="text-brand underline">
            ask us to add it
          </Link>
          .
        </p>
      ) : null}

      <SupplierSystems companyId={companyId} />

      {open ? (
        <ConnectDrawer
          entry={open}
          companyId={companyId}
          companyName={scopes.find((s) => s.id === companyId)?.name ?? ''}
          canManage={canManage}
          onClose={() => setOpen(null)}
        />
      ) : null}
    </div>
  );
}

function Mark({ entry, size = 'md' }: { entry: IntegrationEntry; size?: 'sm' | 'md' }) {
  return (
    <span
      aria-hidden
      className={`inline-flex shrink-0 items-center justify-center rounded-lg font-bold text-white ${size === 'sm' ? 'h-7 w-7 text-[10px]' : 'h-11 w-11 text-sm'}`}
      style={{ background: entry.mark.color }}
    >
      {entry.mark.initials}
    </span>
  );
}

function StatePill({ entry, companyId }: { entry: IntegrationEntry; companyId: string | null }) {
  const s = stateOf(entry, companyId);
  const style = {
    ok: 'bg-green-100 text-success',
    warn: 'bg-amber-100 text-warning',
    none: 'bg-slate-100 text-text-muted',
    off: 'bg-slate-100 text-text-muted',
    soon: 'bg-violet-100 text-violet-700',
  }[s.tone];
  const icon = { ok: '✓', warn: '▲', none: '○', off: '–', soon: '…' }[s.tone];
  return (
    <span
      className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold ${style}`}
    >
      <span aria-hidden>{icon}</span>
      {s.label}
    </span>
  );
}

function EntryCard({
  entry,
  companyId,
  onOpen,
}: {
  entry: IntegrationEntry;
  companyId: string | null;
  onOpen: () => void;
}) {
  const s = stateOf(entry, companyId);
  return (
    <article className="flex h-full flex-col gap-3 rounded-lg border border-border bg-surface p-4 shadow-sm">
      <div className="flex items-start gap-3">
        <Mark entry={entry} />
        <div className="min-w-0 flex-1">
          <h3 className="font-semibold">{entry.name}</h3>
          <StatePill entry={entry} companyId={companyId} />
        </div>
      </div>
      <p className="text-sm">{entry.summary}</p>
      <p className="text-xs text-text-muted">
        <span className="font-semibold">Best for:</span> {entry.best_for}
      </p>
      <div className="mt-auto">
        <Button
          type="button"
          variant={s.tone === 'none' ? 'primary' : 'secondary'}
          className="w-full"
          disabled={s.tone === 'soon' || s.tone === 'off'}
          onClick={onOpen}
          aria-label={
            s.tone === 'soon' || s.tone === 'off'
              ? `${entry.name}: ${s.tone === 'soon' ? entry.soon : 'not switched on yet'}`
              : `${s.tone === 'none' ? 'Connect' : 'Manage'} ${entry.name}`
          }
        >
          {s.tone === 'soon'
            ? entry.soon
            : s.tone === 'off'
              ? 'Not switched on yet'
              : s.tone === 'none'
                ? 'Connect'
                : 'Manage'}
        </Button>
      </div>
    </article>
  );
}

function ConnectDrawer({
  entry,
  companyId,
  companyName,
  canManage,
  onClose,
}: {
  entry: IntegrationEntry;
  companyId: string | null;
  companyName: string;
  canManage: boolean;
  onClose: () => void;
}) {
  const keep = useKeepTyping(onClose); // a stray tap outside doesn't lose typing
  const { closeUnlessTyped } = keep;
  const queryClient = useQueryClient();
  const form = useSubmit();
  const actions = useSubmit();
  const existing = entry.personal ? entry.connections[0] : connectionFor(entry, companyId);
  const own = entry.connections.find((c) => c.company_id === companyId);
  const [preset, setPreset] = useState(entry.presets?.[0]?.value ?? '');
  const [values, setValues] = useState<Record<string, string>>(() => initialValues(entry, own));
  const [done, setDone] = useState<string>();
  const [forwardingAddress, setForwardingAddress] = useState<string>();
  const [showAdvanced, setShowAdvanced] = useState(false);
  const closeRef = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    closeRef.current?.focus();
    // Escape is a stray key too; the "discard?" question handles its own Escape first.
    const onKey = (e: KeyboardEvent) =>
      e.key === 'Escape' && !e.defaultPrevented && closeUnlessTyped();
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [closeUnlessTyped]);

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['integrations'] });
  const fields = entry.fields ?? [];
  const chosen = entry.presets?.find((p) => p.value === preset);

  function choosePreset(value: string) {
    setPreset(value);
    const p = entry.presets?.find((x) => x.value === value);
    if (!p) return;
    setValues((v) => {
      const next = { ...v };
      for (const f of fields) {
        const pv = p[f.key];
        if (pv !== undefined && pv !== '') next[f.key] = pv;
      }
      return next;
    });
  }

  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setDone(undefined);
    const result = await form.run(async () => {
      if (entry.connect === 'keys') {
        return unwrap(
          await api.PUT('/integrations/{provider}', {
            params: { path: { provider: entry.key as never } },
            body: { company_id: companyId, values } as never,
          }),
        ) as unknown as { data: { message: string } };
      }
      if (entry.connect === 'imap') {
        unwrap(
          await api.POST('/inbox/mailboxes/imap', {
            body: { company_id: companyId, values } as never,
          }),
        );
        return { data: { message: 'Connected. Email starts arriving in a few minutes.' } };
      }
      if (entry.connect === 'whatsapp') {
        unwrap(
          await api.POST('/inbox/mailboxes/whatsapp', {
            body: {
              company_id: companyId,
              name: values.name || 'WhatsApp',
              phone_number_id: values.phone_number_id,
              account_id: values.account_id,
              access_token: values.access_token,
            } as never,
          }),
        );
        return { data: { message: 'Connected. WhatsApp messages now arrive in the inbox.' } };
      }
      const box = unwrap(
        await api.POST('/inbox/mailboxes', {
          body: {
            company_id: companyId,
            name: values.name || 'Inbox',
            public_address: null,
          } as never,
        }),
      ) as unknown as { data: { address: string } };
      setForwardingAddress(box.data.address);
      return { data: { message: 'Your forwarding address is ready.' } };
    });
    if (result) {
      setDone(result.data.message);
      await refresh();
    }
  }

  async function signIn() {
    const result = await form.run(async () =>
      entry.connect === 'calendar'
        ? (unwrap(
            await api.POST('/calendar/connection', {
              body: { provider: entry.key.replace('_calendar', '') } as never,
            }),
          ) as unknown as { url: string })
        : (unwrap(
            await api.POST('/inbox/mailboxes/connect', {
              body: {
                provider: entry.key.replace('_mail', ''),
                company_id: companyId,
                name: entry.key === 'google_mail' ? 'Gmail' : 'Outlook',
              } as never,
            }),
          ) as unknown as { url: string }),
    );
    if (result?.url) window.location.assign(result.url);
  }

  async function retest(c: IntegrationConnection) {
    const r = await actions.run(
      async () =>
        unwrap(
          await api.POST('/integrations/connections/{connection}/test', {
            params: { path: { connection: c.id } },
          }),
        ) as unknown as { data: { message: string } },
    );
    if (r) setDone(r.data.message);
    await refresh();
  }

  async function remove(c: IntegrationConnection) {
    if (!(await confirmAction(`Remove ${entry.name}? You can connect it again any time.`))) return;
    const ok = await actions.run(async () => {
      unwrap(
        await api.DELETE('/integrations/connections/{connection}', {
          params: { path: { connection: c.id } },
        }),
      );
      return true;
    });
    if (ok) {
      setDone(undefined);
      setValues(initialValues(entry, undefined));
      await refresh();
    }
  }

  async function testEmail() {
    const r = await actions.run(
      async () =>
        unwrap(
          await api.POST('/integrations/test-email', { body: { company_id: companyId } as never }),
        ) as unknown as {
          data: { sent_to: string };
        },
    );
    if (r)
      setDone(`Test email sent to ${r.data.sent_to}. Check your inbox (and spam, the first time).`);
  }

  const visibleFields = fields.filter(
    (f) => !f.advanced || showAdvanced || entry.connect !== 'imap',
  );
  const advancedCount = fields.filter((f) => f.advanced).length;
  const fieldError = (key: string) => form.fieldErrors[`values.${key}`] ?? form.fieldErrors[key];

  return (
    <div
      className="fixed inset-0 z-40 flex justify-end bg-black/30"
      onClick={keep.closeUnlessTyped}
    >
      <aside
        role="dialog"
        {...keep.watch}
        aria-modal="true"
        aria-label={`Connect ${entry.name}`}
        className="flex h-full w-full max-w-lg flex-col overflow-y-auto bg-background shadow-xl"
        onClick={(e) => e.stopPropagation()}
      >
        <header className="sticky top-0 z-10 flex items-center gap-3 border-b border-border bg-surface p-4">
          <Mark entry={entry} />
          <div className="min-w-0 flex-1">
            <h2 className="text-lg font-semibold">{entry.name}</h2>
            <p className="truncate text-sm text-text-muted">
              {entry.personal ? 'Just for you' : `For ${companyName || 'this company'}`}
            </p>
          </div>
          <button
            ref={closeRef}
            type="button"
            onClick={onClose}
            aria-label="Close"
            className="rounded-md p-2 hover:bg-background"
          >
            <X className="h-5 w-5" />
          </button>
        </header>

        <div className="flex flex-col gap-5 p-4">
          {existing ? (
            <section
              aria-label="Connected now"
              className="rounded-lg border border-border bg-surface p-3"
            >
              <div className="flex items-start gap-2">
                {existing.status === 'connected' ? (
                  <CheckCircle2 aria-hidden className="mt-0.5 h-5 w-5 text-success" />
                ) : (
                  <AlertTriangle aria-hidden className="mt-0.5 h-5 w-5 text-warning" />
                )}
                <div className="min-w-0 flex-1 text-sm">
                  <p className="font-semibold">
                    {existing.status === 'connected' ? 'Connected' : 'Needs attention'}:{' '}
                    {existing.label}
                    {existing.mode === 'test' ? (
                      <span className="ml-2 rounded bg-amber-100 px-1.5 text-xs text-warning">
                        Test mode
                      </span>
                    ) : null}
                  </p>
                  {existing.company_id === null && companyId !== null && !entry.personal ? (
                    <p className="text-text-muted">
                      Shared by the whole group. Connect below to use this company’s own.
                    </p>
                  ) : null}
                  {existing.detail ? <p className="text-warning">{existing.detail}</p> : null}
                  {existing.last_tested_at ? (
                    <p className="text-xs text-text-muted">
                      Last checked {new Date(existing.last_tested_at).toLocaleString()}
                    </p>
                  ) : null}
                </div>
              </div>
              {canManage && entry.connect === 'keys' && existing.company_id === companyId ? (
                <div className="mt-3 flex flex-wrap gap-2">
                  <Button
                    type="button"
                    variant="secondary"
                    onClick={() => void retest(existing)}
                    loading={actions.busy}
                  >
                    <RefreshCw aria-hidden className="h-4 w-4" /> Test again
                  </Button>
                  {entry.category === 'email_out' ? (
                    <Button
                      type="button"
                      variant="secondary"
                      onClick={() => void testEmail()}
                      loading={actions.busy}
                    >
                      <Mail aria-hidden className="h-4 w-4" /> Send me a test email
                    </Button>
                  ) : null}
                  <Button type="button" variant="ghost" onClick={() => void remove(existing)}>
                    <Trash2 aria-hidden className="h-4 w-4" /> Remove
                  </Button>
                </div>
              ) : null}
              {entry.connect !== 'keys' && entry.connect !== 'soon' ? (
                <Link
                  to={entry.connect === 'calendar' ? '/settings/calendar' : '/settings/inbox'}
                  className="mt-2 inline-block text-sm text-brand underline"
                >
                  Manage in {entry.connect === 'calendar' ? 'calendar settings' : 'inbox settings'}
                </Link>
              ) : null}
            </section>
          ) : null}

          {entry.steps && entry.steps.length > 0 ? (
            <section aria-label="How to connect">
              <h3 className="mb-2 text-sm font-semibold uppercase tracking-wide text-text-muted">
                How to connect
              </h3>
              <ol className="flex flex-col gap-2">
                {entry.steps.map((step, i) => (
                  <li key={step} className="flex gap-3 text-sm">
                    <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand text-xs font-bold text-brand-contrast">
                      {i + 1}
                    </span>
                    <span className="pt-0.5">{step}</span>
                  </li>
                ))}
              </ol>
              {entry.dashboard_url ? (
                <a
                  href={entry.dashboard_url}
                  target="_blank"
                  rel="noreferrer noopener"
                  className="mt-2 inline-flex items-center gap-1 text-sm text-brand underline"
                >
                  Open {entry.name} <ExternalLink aria-hidden className="h-3.5 w-3.5" />
                </a>
              ) : null}
            </section>
          ) : null}

          {entry.tip ? (
            <p className="flex gap-2 rounded-md bg-brand/5 p-2 text-sm">
              <Lightbulb aria-hidden className="h-4 w-4 shrink-0 text-brand" /> {entry.tip}
            </p>
          ) : null}

          {!canManage && entry.connect !== 'calendar' ? (
            <p className="flex items-center gap-2 rounded-md border border-border bg-surface p-3 text-sm text-text-muted">
              <Lock aria-hidden className="h-4 w-4" /> Ask an admin to connect this.
            </p>
          ) : entry.connect === 'oauth' || entry.connect === 'calendar' ? (
            <div className="flex flex-col gap-2">
              <Button type="button" onClick={() => void signIn()} loading={form.busy}>
                {existing ? 'Connect another' : 'Connect'} with{' '}
                {entry.key.startsWith('google') ? 'Google' : 'Microsoft'}
              </Button>
              <FormMessage message={form.message} />
            </div>
          ) : entry.connect !== 'soon' ? (
            <form onSubmit={(e) => void submit(e)} className="flex flex-col gap-3" noValidate>
              {entry.presets ? (
                <fieldset>
                  <legend className="mb-1 text-sm font-semibold">Where is it from?</legend>
                  <div className="flex flex-wrap gap-1">
                    {entry.presets.map((p) => (
                      <button
                        key={p.value}
                        type="button"
                        aria-pressed={preset === p.value}
                        onClick={() => choosePreset(p.value)}
                        className={`min-h-9 rounded-full border px-3 text-sm ${preset === p.value ? 'border-brand bg-brand text-brand-contrast' : 'border-border bg-surface'}`}
                      >
                        {p.label}
                      </button>
                    ))}
                  </div>
                  {chosen?.note ? (
                    <p className="mt-1 text-xs text-text-muted">{chosen.note}</p>
                  ) : null}
                </fieldset>
              ) : null}
              {visibleFields.map((f) => (
                <FieldInput
                  key={f.key}
                  field={f}
                  value={values[f.key] ?? ''}
                  saved={f.kind === 'secret' && own !== undefined && entry.connect === 'keys'}
                  error={fieldError(f.key)}
                  onChange={(v) => setValues((old) => ({ ...old, [f.key]: v }))}
                />
              ))}
              {entry.connect === 'imap' && advancedCount > 0 ? (
                <button
                  type="button"
                  onClick={() => setShowAdvanced((s) => !s)}
                  className="flex items-center gap-1 self-start text-sm text-brand underline"
                  aria-expanded={showAdvanced}
                >
                  <ChevronDown
                    aria-hidden
                    className={`h-4 w-4 transition ${showAdvanced ? 'rotate-180' : ''}`}
                  />
                  {showAdvanced ? 'Hide server details' : 'Server details'}
                </button>
              ) : null}
              <FormMessage message={form.message} />
              <Button type="submit" loading={form.busy}>
                {entry.connect === 'forwarding'
                  ? 'Make my address'
                  : own
                    ? 'Test and save changes'
                    : 'Test and connect'}
              </Button>
              <p className="flex items-center gap-1 text-xs text-text-muted">
                <Lock aria-hidden className="h-3.5 w-3.5" /> Keys are encrypted and never shown
                again. We save nothing until the test passes.
              </p>
            </form>
          ) : (
            <p className="text-sm text-text-muted">{entry.soon}. We’ll tell you when it’s ready.</p>
          )}

          {done ? (
            <p
              role="status"
              className="flex items-start gap-2 rounded-md border border-success/40 bg-green-50 p-3 text-sm text-success"
            >
              <CheckCircle2 aria-hidden className="mt-0.5 h-4 w-4 shrink-0" /> {done}
            </p>
          ) : null}
          {actions.message ? <FormMessage message={actions.message} /> : null}
          {forwardingAddress ? <CopyAddress address={forwardingAddress} /> : null}
        </div>
      </aside>
    </div>
  );
}

function initialValues(
  entry: IntegrationEntry,
  own: IntegrationConnection | undefined,
): Record<string, string> {
  const values: Record<string, string> = {};
  const preset = entry.presets?.[0];
  for (const f of entry.fields ?? []) {
    const fromConnection = own?.settings[f.key];
    values[f.key] = fromConnection ?? (preset?.[f.key] || f.default || '');
  }
  return values;
}

function FieldInput({
  field,
  value,
  saved,
  error,
  onChange,
}: {
  field: IntegrationField;
  value: string;
  saved: boolean;
  error: string | undefined;
  onChange: (value: string) => void;
}) {
  const id = `f-${field.key}`;
  const help = saved ? 'Saved. Leave empty to keep it.' : field.help;
  return (
    <div className="flex flex-col gap-1">
      <label htmlFor={id} className="text-sm font-semibold">
        {field.label}
        {field.required === false ? (
          <span className="font-normal text-text-muted"> (optional)</span>
        ) : null}
      </label>
      {field.kind === 'select' ? (
        <select
          id={id}
          value={value}
          onChange={(e) => onChange(e.target.value)}
          className={`${input} ${error ? 'border-danger' : 'border-border'}`}
        >
          {(field.options ?? []).map((o) => (
            <option key={o.value} value={o.value}>
              {o.label}
            </option>
          ))}
        </select>
      ) : (
        <PasswordInput
          id={id}
          type={field.kind === 'secret' ? 'password' : 'text'}
          autoComplete={field.kind === 'secret' ? 'new-password' : 'off'}
          spellCheck={false}
          value={value}
          placeholder={saved ? '••••••••' : field.placeholder}
          onChange={(e) => onChange(e.target.value)}
          aria-invalid={error ? true : undefined}
          aria-describedby={help || error ? `${id}-help` : undefined}
          className={`${input} ${error ? 'border-danger' : 'border-border'}`}
        />
      )}
      {error ? (
        <p id={`${id}-help`} role="alert" className="text-xs font-semibold text-danger">
          {error}
        </p>
      ) : help ? (
        <p id={`${id}-help`} className="text-xs text-text-muted">
          {help}
        </p>
      ) : null}
    </div>
  );
}

function CopyAddress({ address }: { address: string }) {
  const [copied, setCopied] = useState(false);
  return (
    <div className="rounded-lg border border-brand bg-surface p-3 text-sm">
      <p className="font-semibold">Forward your email to:</p>
      <div className="mt-1 flex items-center gap-2">
        <code className="min-w-0 flex-1 truncate rounded bg-background px-2 py-1">{address}</code>
        <Button
          type="button"
          variant="secondary"
          onClick={() => {
            void navigator.clipboard?.writeText(address);
            setCopied(true);
          }}
        >
          <Copy aria-hidden className="h-4 w-4" /> {copied ? 'Copied' : 'Copy'}
        </Button>
      </div>
    </div>
  );
}

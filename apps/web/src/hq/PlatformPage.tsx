import { createElement, useEffect, useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  AlertTriangle,
  Bot,
  Building2,
  CheckCircle2,
  CircleDashed,
  Copy,
  CreditCard,
  ExternalLink,
  KeyRound,
  MessageCircle,
  Plug,
  Server,
  ShieldCheck,
  Wand2,
  X,
  type LucideIcon,
} from 'lucide-react';
import { Button, PasswordInput } from '../components/ui';
import { useSubmit } from '../lib/forms';
import { FormMessage } from '../pages/auth/AuthLayout';
import { hq } from './client';

interface PlatformField {
  key: string;
  label: string;
  kind: 'text' | 'secret';
  help?: string;
  default?: string;
  optional?: boolean;
  generate?: boolean;
  hidden?: boolean;
  options?: { value: string; label: string }[];
  source: 'hq' | 'server' | null;
  value: string | null;
  updated_at: string | null;
}

interface PlatformGroup {
  key: string;
  category: string;
  status: 'connected' | 'failing' | 'not_set';
  last_test: { ok: boolean; message: string; at: string } | null;
  name: string;
  used_for: string;
  console_url: string;
  steps: string[];
  redirects: string[];
  ready: boolean;
  fields: PlatformField[];
}

/** The sections of the Integrations page, in the order owners usually set them up (Sprint 56A). */
const CATEGORIES: { key: string; name: string; icon: LucideIcon; intro: string }[] = [
  {
    key: 'ai',
    name: 'AI and voice',
    icon: Bot,
    intro: 'Setup from a description, My Buddy, building by chat, Ask HQ and voice.',
  },
  {
    key: 'payments',
    name: 'Payments',
    icon: CreditCard,
    intro: 'How customers pay you for their subscription, and what your invoices say.',
  },
  {
    key: 'messaging',
    name: 'WhatsApp, email and notifications',
    icon: MessageCircle,
    intro: 'Every message the hub sends and receives.',
  },
  {
    key: 'signin',
    name: 'Sign-in with Microsoft and Google',
    icon: KeyRound,
    intro: 'One-click sign-in, Outlook and Gmail mailboxes, calendars.',
  },
  {
    key: 'security',
    name: 'Bot protection',
    icon: ShieldCheck,
    intro: 'Stops scripted sign-ups and password guessing.',
  },
  {
    key: 'business',
    name: 'Your business details',
    icon: Building2,
    intro: 'Contact numbers, POPIA officer and rewards shown to customers.',
  },
  { key: 'platform', name: 'Platform', icon: Server, intro: 'Building new servers.' },
];

const STATUS: Record<PlatformGroup['status'], { label: string; className: string }> = {
  connected: { label: 'Connected', className: 'bg-green-100 text-success' },
  failing: { label: 'Needs attention', className: 'bg-amber-100 text-warning' },
  not_set: { label: 'Not set up', className: 'bg-slate-100 text-text-muted' },
};

type StatusKey = PlatformGroup['status'];

/**
 * What must work before anyone tests sign-up end to end. Payments aren't on it: on test
 * (the default) subscriptions work with no keys and no money moves (Sprint 57F).
 */
const NEEDED = ['email'];

/**
 * Integrations (Sprint 21A, ADR-0043; one easy list in Sprint 57A): every outside service the
 * platform uses. The number tiles and category chips filter the list; Set up opens the steps
 * and fields in a side panel. Saved keys go to every server straight away.
 */
export function PlatformPage() {
  const groups = useQuery({
    queryKey: ['hq-platform'],
    queryFn: async () => (await hq<{ data: PlatformGroup[] }>('GET', 'platform')).data,
  });
  const all = groups.data ?? [];
  const [status, setStatus] = useState<StatusKey | null>(null);
  const [category, setCategory] = useState<string | null>(null);
  const [search, setSearch] = useState('');
  const [openKey, setOpenKey] = useState<string | null>(null);
  const count = (st: StatusKey) => all.filter((g) => g.status === st).length;
  const order = (g: PlatformGroup) => CATEGORIES.findIndex((c) => c.key === g.category);
  const words = search.trim().toLowerCase();
  const shown = all
    .filter((g) => !status || g.status === status)
    .filter((g) => !category || g.category === category)
    .filter((g) => !words || `${g.name} ${g.used_for}`.toLowerCase().includes(words))
    .sort(
      (a, b) =>
        Number(NEEDED.includes(b.key) && b.status !== 'connected') -
          Number(NEEDED.includes(a.key) && a.status !== 'connected') || order(a) - order(b),
    );
  const missing = all.filter((g) => NEEDED.includes(g.key) && g.status !== 'connected');
  const open = all.find((g) => g.key === openKey);
  const chip = (on: boolean) =>
    `inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3 text-sm ${on ? 'border-brand bg-brand text-white' : 'border-border bg-surface hover:bg-background'}`;

  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="flex items-center gap-2 text-2xl font-bold">
          <Plug aria-hidden className="h-6 w-6" /> Integrations
        </h1>
        <p className="text-sm text-text-muted">
          The outside services the platform uses. Click a number or a category to filter.
        </p>
      </header>
      {missing.length > 0 ? (
        <p className="rounded-lg border border-border bg-amber-50 p-3 text-sm text-amber-900">
          <strong>Needed before testing:</strong> {missing.map((g) => g.name).join(' and ')}.{' '}
          <span className="opacity-80">
            Payments work on test with no keys; add Paystack or Stripe test keys to try real card
            pages.
          </span>
        </p>
      ) : null}
      {groups.data ? (
        <div className="grid grid-cols-3 gap-3" role="group" aria-label="Filter by status">
          {(['connected', 'failing', 'not_set'] as const).map((st) => (
            <button
              key={st}
              type="button"
              aria-pressed={status === st}
              onClick={() => setStatus((cur) => (cur === st ? null : st))}
              className={`rounded-lg border bg-surface p-4 text-left shadow-sm hover:border-brand ${status === st ? 'border-brand ring-2 ring-brand/30' : 'border-border'}`}
            >
              <span className="block text-2xl font-bold tabular-nums">{count(st)}</span>
              <span className="block text-sm text-text-muted">{STATUS[st].label}</span>
            </button>
          ))}
        </div>
      ) : null}
      <div className="flex flex-wrap items-center gap-2">
        <div role="group" aria-label="Filter by category" className="flex flex-wrap gap-2">
          <button
            type="button"
            aria-pressed={!category}
            onClick={() => setCategory(null)}
            className={chip(!category)}
          >
            All <span className="tabular-nums opacity-70">{all.length}</span>
          </button>
          {CATEGORIES.filter((c) => all.some((g) => g.category === c.key)).map((c) => (
            <button
              key={c.key}
              type="button"
              aria-pressed={category === c.key}
              onClick={() => setCategory((cur) => (cur === c.key ? null : c.key))}
              className={chip(category === c.key)}
            >
              {createElement(c.icon, { 'aria-hidden': true, className: 'h-4 w-4' })} {c.name}{' '}
              <span className="tabular-nums opacity-70">
                {all.filter((g) => g.category === c.key).length}
              </span>
            </button>
          ))}
        </div>
        <input
          type="search"
          aria-label="Search integrations"
          placeholder="Search…"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          className="min-h-9 w-48 rounded-md border border-border bg-surface px-3 text-sm sm:ml-auto"
        />
      </div>
      {groups.data ? (
        shown.length === 0 ? (
          <p className="rounded-lg border border-border bg-surface p-4 text-sm text-text-muted">
            Nothing matches.{' '}
            <button
              type="button"
              className="underline"
              onClick={() => {
                setStatus(null);
                setCategory(null);
                setSearch('');
              }}
            >
              Show everything
            </button>
          </p>
        ) : (
          <ul className="divide-y divide-border overflow-hidden rounded-lg border border-border bg-surface shadow-sm">
            {shown.map((g) => (
              <li key={g.key} className="flex items-center gap-3 p-4">
                {g.status === 'connected' ? (
                  <CheckCircle2 aria-hidden className="h-6 w-6 shrink-0 text-success" />
                ) : g.status === 'failing' ? (
                  <AlertTriangle aria-hidden className="h-6 w-6 shrink-0 text-warning" />
                ) : (
                  <CircleDashed aria-hidden className="h-6 w-6 shrink-0 text-text-muted" />
                )}
                <span className="min-w-0 flex-1">
                  <span className="flex flex-wrap items-center gap-2 font-semibold">
                    {g.name}
                    {NEEDED.includes(g.key) && g.status !== 'connected' ? (
                      <span className="rounded-full bg-amber-100 px-2 text-xs text-warning">
                        Needed
                      </span>
                    ) : null}
                  </span>
                  <span className="block text-sm text-text-muted">{g.used_for}</span>
                  {g.status === 'failing' && g.last_test ? (
                    <span className="mt-1 block text-xs text-warning">
                      Last test: {g.last_test.message}
                    </span>
                  ) : null}
                </span>
                <span
                  className={`hidden rounded-full px-2.5 py-1 text-xs font-semibold sm:inline ${STATUS[g.status].className}`}
                >
                  {STATUS[g.status].label}
                </span>
                <Button
                  type="button"
                  variant={g.status === 'not_set' ? 'primary' : 'secondary'}
                  onClick={() => setOpenKey(g.key)}
                  aria-label={`${g.status === 'not_set' ? 'Set up' : 'Change'} ${g.name}`}
                >
                  {g.status === 'not_set' ? 'Set up' : 'Change'}
                </Button>
              </li>
            ))}
          </ul>
        )
      ) : (
        <p className="text-sm text-text-muted">Loading…</p>
      )}
      <p className="rounded-lg border border-border bg-brand/10 p-4 text-sm">
        <strong>Looking for Stripe, Yoco, PayFast or another payment gateway?</strong> Each company
        connects its own, so its clients pay it directly: in the workspace, Settings → Integrations.
        Here you only set how customers pay you for their subscription.
      </p>
      {open ? <SetupPanel key={open.key} group={open} onClose={() => setOpenKey(null)} /> : null}
    </div>
  );
}

/** The side panel with one service's steps and fields. Escape or the cross closes it. */
function SetupPanel({ group, onClose }: { group: PlatformGroup; onClose: () => void }) {
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [onClose]);
  return (
    <div className="fixed inset-0 z-40 flex justify-end">
      <button
        type="button"
        aria-label="Close"
        tabIndex={-1}
        onClick={onClose}
        className="absolute inset-0 bg-slate-900/30"
      />
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby={`panel-${group.key}`}
        className="relative flex h-full w-full max-w-md flex-col overflow-y-auto bg-surface shadow-2xl"
      >
        <div className="flex items-start justify-between gap-3 border-b border-border p-5">
          <div>
            <h2 id={`panel-${group.key}`} className="text-lg font-bold">
              {group.name}
            </h2>
            <p className="text-sm text-text-muted">{group.used_for}</p>
          </div>
          <button
            type="button"
            aria-label="Close panel"
            autoFocus
            onClick={onClose}
            className="rounded p-1 hover:bg-background"
          >
            <X aria-hidden className="h-5 w-5" />
          </button>
        </div>
        <GroupCard group={group} />
      </div>
    </div>
  );
}

function GroupCard({ group }: { group: PlatformGroup }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [values, setValues] = useState<Record<string, string>>(() =>
    Object.fromEntries(
      group.fields.map((f) => [
        f.key,
        f.kind === 'text' && f.source === 'hq' ? (f.value ?? '') : '',
      ]),
    ),
  );
  const [result, setResult] = useState<{ ok: boolean; message: string }>();

  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const r = await form.run(() =>
      hq<{ cells: { reached: number; failed: string[] } }>('PUT', `platform/${group.key}`, {
        values,
      }),
    );
    if (r) {
      setResult({
        ok: r.cells.failed.length === 0,
        message:
          r.cells.failed.length === 0
            ? 'Saved. It works straight away.'
            : `Saved. ${r.cells.failed.join(', ')} didn’t answer yet; it picks the change up within ten minutes.`,
      });
      await queryClient.invalidateQueries({ queryKey: ['hq-platform'] });
    }
  }

  async function test() {
    const r = await form.run(() =>
      hq<{ data: { ok: boolean; message: string } }>('POST', `platform/${group.key}/test`),
    );
    if (r) {
      setResult(r.data);
      await queryClient.invalidateQueries({ queryKey: ['hq-platform'] });
    }
  }

  return (
    <>
      {
        <form onSubmit={(e) => void save(e)} className="flex flex-col gap-4 p-5">
          <h3 className="text-sm font-semibold">How to set it up</h3>
          <ol className="flex flex-col gap-2 text-sm">
            {group.steps.map((s, i) => (
              <li key={s} className="flex gap-3">
                <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-800 text-xs font-bold text-white">
                  {i + 1}
                </span>
                <span className="pt-0.5">{s}</span>
              </li>
            ))}
          </ol>
          <a
            href={group.console_url}
            target="_blank"
            rel="noreferrer noopener"
            className="inline-flex items-center gap-1 self-start text-sm text-brand underline"
          >
            Open the page <ExternalLink aria-hidden className="h-3.5 w-3.5" />
          </a>
          {group.redirects.length > 0 ? (
            <div className="rounded-md bg-background p-3 text-sm">
              <p className="mb-1 font-semibold">Redirect addresses to add</p>
              {group.redirects.map((r) => (
                <div key={r} className="flex items-center gap-2">
                  <code className="min-w-0 flex-1 truncate">{r}</code>
                  <button
                    type="button"
                    aria-label={`Copy ${r}`}
                    onClick={() => void navigator.clipboard?.writeText(r)}
                    className="rounded p-1 hover:bg-surface"
                  >
                    <Copy aria-hidden className="h-4 w-4" />
                  </button>
                </div>
              ))}
            </div>
          ) : null}
          {group.fields
            .filter((f) => !f.hidden)
            .map((f) => (
              <div key={f.key} className="flex flex-col gap-1">
                <label
                  htmlFor={`${group.key}-${f.key}`}
                  className="flex items-center gap-2 text-sm font-semibold"
                >
                  {f.label}
                  {f.source ? (
                    <span className="rounded bg-green-100 px-1.5 text-xs font-normal text-success">
                      already set
                    </span>
                  ) : null}
                </label>
                <div className="flex gap-2">
                  {f.options ? (
                    <select
                      id={`${group.key}-${f.key}`}
                      value={values[f.key] || f.value || f.default || ''}
                      onChange={(e) => setValues((v) => ({ ...v, [f.key]: e.target.value }))}
                      className="min-h-11 min-w-0 flex-1 rounded-md border border-border bg-surface px-3 text-sm"
                    >
                      {f.options.map((o) => (
                        <option key={o.value} value={o.value}>
                          {o.label}
                        </option>
                      ))}
                    </select>
                  ) : (
                    <PasswordInput
                      id={`${group.key}-${f.key}`}
                      type={f.kind === 'secret' ? 'password' : 'text'}
                      autoComplete="off"
                      spellCheck={false}
                      value={values[f.key] ?? ''}
                      placeholder={
                        f.kind === 'secret' && f.source
                          ? '•••••••• (leave empty to keep)'
                          : (f.value ?? f.default ?? '')
                      }
                      onChange={(e) => setValues((v) => ({ ...v, [f.key]: e.target.value }))}
                      className={`min-h-11 min-w-0 flex-1 rounded-md border bg-surface px-3 text-sm ${form.fieldErrors[`values.${f.key}`] ? 'border-danger' : 'border-border'}`}
                    />
                  )}
                  {f.generate ? (
                    <Button
                      type="button"
                      variant="secondary"
                      onClick={() =>
                        setValues((v) => ({
                          ...v,
                          [f.key]: crypto.randomUUID().replaceAll('-', ''),
                        }))
                      }
                    >
                      <Wand2 aria-hidden className="h-4 w-4" /> Make one
                    </Button>
                  ) : null}
                </div>
                {form.fieldErrors[`values.${f.key}`] ? (
                  <p role="alert" className="text-xs font-semibold text-danger">
                    {form.fieldErrors[`values.${f.key}`]}
                  </p>
                ) : f.help ? (
                  <p className="text-xs text-text-muted">{f.help}</p>
                ) : null}
              </div>
            ))}
          <FormMessage message={form.message} />
          {result ? (
            <p
              role="status"
              className={`rounded-md p-2 text-sm ${result.ok ? 'bg-green-50 text-success' : 'bg-amber-50 text-warning'}`}
            >
              {result.message}
            </p>
          ) : null}
          <div className="flex flex-wrap gap-2">
            <Button type="submit" loading={form.busy}>
              Save
            </Button>
            <Button type="button" variant="secondary" onClick={() => void test()}>
              Test
            </Button>
          </div>
        </form>
      }
    </>
  );
}

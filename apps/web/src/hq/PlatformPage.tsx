import { createElement, useState, type FormEvent } from 'react';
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
  { key: 'platform', name: 'Platform', icon: Server, intro: 'Building new cells.' },
];

const STATUS: Record<PlatformGroup['status'], { label: string; className: string }> = {
  connected: { label: 'Connected', className: 'bg-green-100 text-success' },
  failing: { label: 'Needs attention', className: 'bg-amber-100 text-warning' },
  not_set: { label: 'Not set up', className: 'bg-slate-100 text-text-muted' },
};

/**
 * Integrations (Sprint 21A, ADR-0043; grouped with steps and status in Sprint 56A): every
 * outside service the platform uses, set here instead of in server files. Saving sends the
 * keys to every cell; nothing needs restarting.
 */
export function PlatformPage() {
  const groups = useQuery({
    queryKey: ['hq-platform'],
    queryFn: async () => (await hq<{ data: PlatformGroup[] }>('GET', 'platform')).data,
  });
  const all = groups.data ?? [];
  const count = (st: PlatformGroup['status']) => all.filter((g) => g.status === st).length;

  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-6">
      <header className="flex flex-col gap-1">
        <h1 className="flex items-center gap-2 text-2xl font-bold">
          <Plug aria-hidden className="h-6 w-6" /> Integrations
        </h1>
        <p className="text-sm text-text-muted">
          Every outside service the hub uses. Follow the steps on each card to get the keys, paste
          them in, then press Test. Saved keys go to every cell straight away; secrets are never
          shown again.
        </p>
      </header>
      {groups.data ? (
        <dl className="grid grid-cols-3 gap-3">
          {(['connected', 'failing', 'not_set'] as const).map((st) => (
            <div key={st} className="rounded-lg border border-border bg-surface p-4 shadow-sm">
              <dt className="text-sm text-text-muted">{STATUS[st].label}</dt>
              <dd className="text-2xl font-bold tabular-nums">{count(st)}</dd>
            </div>
          ))}
        </dl>
      ) : null}
      <nav aria-label="Sections" className="flex flex-wrap gap-2">
        {CATEGORIES.filter((c) => all.some((g) => g.category === c.key)).map((c) => (
          <a
            key={c.key}
            href={`#${c.key}`}
            className="inline-flex items-center gap-1.5 rounded-full border border-border bg-surface px-3 py-1.5 text-sm hover:bg-background"
          >
            {createElement(c.icon, { 'aria-hidden': true, className: 'h-4 w-4' })} {c.name}
          </a>
        ))}
      </nav>
      {CATEGORIES.map((c) => {
        const inCat = all.filter((g) => g.category === c.key);
        if (inCat.length === 0) return null;
        return (
          <section
            key={c.key}
            id={c.key}
            aria-labelledby={`cat-${c.key}`}
            className="flex flex-col gap-3"
          >
            <div>
              <h2 id={`cat-${c.key}`} className="flex items-center gap-2 text-lg font-bold">
                {createElement(c.icon, { 'aria-hidden': true, className: 'h-5 w-5' })} {c.name}
              </h2>
              <p className="text-sm text-text-muted">{c.intro}</p>
            </div>
            {inCat.map((g) => (
              <GroupCard key={g.key} group={g} />
            ))}
          </section>
        );
      })}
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
  const [open, setOpen] = useState(false);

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
            ? `Saved and sent to ${r.cells.reached} cell${r.cells.reached === 1 ? '' : 's'}.`
            : `Saved. ${r.cells.failed.join(', ')} didn’t answer; they pick the keys up within ten minutes.`,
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
    <section className="rounded-lg border border-border bg-surface shadow-sm">
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        aria-expanded={open}
        className="flex w-full items-center gap-3 p-4 text-left"
      >
        {group.status === 'connected' ? (
          <CheckCircle2 aria-hidden className="h-6 w-6 shrink-0 text-success" />
        ) : group.status === 'failing' ? (
          <AlertTriangle aria-hidden className="h-6 w-6 shrink-0 text-warning" />
        ) : (
          <CircleDashed aria-hidden className="h-6 w-6 shrink-0 text-text-muted" />
        )}
        <span className="min-w-0 flex-1">
          <span className="block font-semibold">{group.name}</span>
          <span className="block text-sm text-text-muted">{group.used_for}</span>
          {group.status === 'failing' && group.last_test ? (
            <span className="mt-1 block text-xs text-warning">
              Last test: {group.last_test.message}
            </span>
          ) : null}
        </span>
        <span
          className={`rounded-full px-2.5 py-1 text-xs font-semibold ${STATUS[group.status].className}`}
        >
          {STATUS[group.status].label}
        </span>
        <span className="text-sm text-brand underline">
          {open ? 'Close' : group.status === 'not_set' ? 'Set up' : 'Change'}
        </span>
      </button>
      {open ? (
        <form
          onSubmit={(e) => void save(e)}
          className="flex flex-col gap-4 border-t border-border p-4"
        >
          <h3 className="text-sm font-semibold">How to get the keys</h3>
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
            Open the {group.name} page to get the keys{' '}
            <ExternalLink aria-hidden className="h-3.5 w-3.5" />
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
          {group.fields.map((f) => (
            <div key={f.key} className="flex flex-col gap-1">
              <label
                htmlFor={`${group.key}-${f.key}`}
                className="flex items-center gap-2 text-sm font-semibold"
              >
                {f.label}
                {f.source === 'server' ? (
                  <span className="inline-flex items-center gap-1 rounded bg-slate-100 px-1.5 text-xs font-normal text-text-muted">
                    <Server aria-hidden className="h-3 w-3" /> from the server file
                  </span>
                ) : f.source === 'hq' ? (
                  <span className="rounded bg-green-100 px-1.5 text-xs font-normal text-success">
                    set here
                  </span>
                ) : null}
              </label>
              <div className="flex gap-2">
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
                {f.generate ? (
                  <Button
                    type="button"
                    variant="secondary"
                    onClick={() =>
                      setValues((v) => ({ ...v, [f.key]: crypto.randomUUID().replaceAll('-', '') }))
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
              Save and send to cells
            </Button>
            <Button type="button" variant="secondary" onClick={() => void test()}>
              Test
            </Button>
          </div>
        </form>
      ) : null}
    </section>
  );
}

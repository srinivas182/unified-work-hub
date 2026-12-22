import { useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  CheckCircle2,
  CircleDashed,
  Copy,
  ExternalLink,
  KeyRound,
  Server,
  Wand2,
} from 'lucide-react';
import { Button } from '../components/ui';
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
  name: string;
  used_for: string;
  console_url: string;
  steps: string[];
  redirects: string[];
  ready: boolean;
  fields: PlatformField[];
}

/**
 * Platform keys (Sprint 21A, ADR-0043): Microsoft and Google apps, Meta, AI,
 * voice to text and phone notifications, set here instead of in server files.
 * Saving sends them to every cell; nothing needs restarting.
 */
export function PlatformPage() {
  const groups = useQuery({
    queryKey: ['hq-platform'],
    queryFn: async () => (await hq<{ data: PlatformGroup[] }>('GET', 'platform')).data,
  });
  const ready = groups.data?.filter((g) => g.ready).length ?? 0;

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-5">
      <header>
        <h1 className="flex items-center gap-2 text-2xl font-bold">
          <KeyRound aria-hidden className="h-6 w-6" /> Platform keys
        </h1>
        <p className="text-sm text-text-muted">
          The keys every customer’s sign-in, mailboxes, WhatsApp and AI rely on. Saved here, sent to
          every cell, no server files or restarts.{' '}
          {groups.data ? `${ready} of ${groups.data.length} ready.` : ''}
        </p>
      </header>
      {groups.data?.map((g) => (
        <GroupCard key={g.key} group={g} />
      ))}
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
  const [open, setOpen] = useState(!group.ready);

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
    if (r) setResult(r.data);
  }

  return (
    <section className="rounded-lg border border-border bg-surface shadow-sm">
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        aria-expanded={open}
        className="flex w-full items-center gap-3 p-4 text-left"
      >
        {group.ready ? (
          <CheckCircle2 aria-label="Ready" className="h-6 w-6 text-success" />
        ) : (
          <CircleDashed aria-label="Not set" className="h-6 w-6 text-text-muted" />
        )}
        <span className="min-w-0 flex-1">
          <span className="block font-semibold">{group.name}</span>
          <span className="block text-sm text-text-muted">{group.used_for}</span>
        </span>
        <span className="text-sm font-semibold">{group.ready ? 'Ready' : 'Not set'}</span>
      </button>
      {open ? (
        <form
          onSubmit={(e) => void save(e)}
          className="flex flex-col gap-4 border-t border-border p-4"
        >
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
            Open {group.name} console <ExternalLink aria-hidden className="h-3.5 w-3.5" />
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
                <input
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

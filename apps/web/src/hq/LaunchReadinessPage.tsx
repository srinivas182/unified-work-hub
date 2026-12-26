import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Circle, ExternalLink, Gauge, PlayCircle, Rocket } from 'lucide-react';
import { Button } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { hq } from './client';
import { useHqCan } from './hooks';

interface Check {
  key: string;
  label: string;
  why: string;
  kind: 'built' | 'manual' | 'worked_out';
  done: boolean;
  note?: string | null;
  link?: string | null;
  done_by?: string | null;
  done_at?: string | null;
  started_at?: string | null;
}

interface Board {
  done: number;
  total: number;
  ready: boolean;
  checks: Check[];
}

const kindWords = {
  built: 'Built in',
  manual: 'Confirmed with evidence',
  worked_out: 'Worked out by the platform',
} as const;

/**
 * HQ → Launch readiness (Sprint 51, ADR-0144): "all launch checks passed" in one list.
 * Platform checks update themselves; the rest are confirmed with a note and a link to the
 * evidence. The load test runs on staging from here, with no command run by hand.
 */
export function LaunchReadinessPage() {
  const board = useQuery({
    queryKey: ['hq-readiness'],
    queryFn: () => hq<{ data: Board }>('GET', 'launch-readiness'),
  });
  const canManage = useHqCan('platform.manage');
  const b = board.data?.data;
  if (!b)
    return (
      <div
        role="status"
        aria-label="Loading"
        className="h-64 animate-pulse rounded-xl bg-border/40"
      />
    );
  const percent = Math.round((b.done / b.total) * 100);

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-center gap-4">
        <div
          role="img"
          aria-label={`${b.done} of ${b.total} launch checks passed`}
          className="grid h-20 w-20 shrink-0 place-items-center rounded-full"
          style={{
            background: `conic-gradient(${b.ready ? '#059669' : '#0f766e'} ${percent * 3.6}deg, rgb(226 232 240) 0deg)`,
          }}
        >
          <span className="grid h-16 w-16 place-items-center rounded-full bg-surface text-lg font-bold">
            {b.done}/{b.total}
          </span>
        </div>
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-semibold">
            <Rocket aria-hidden className="h-6 w-6 text-brand" /> Launch readiness
          </h1>
          <p className="text-sm text-text-muted">
            {b.ready
              ? 'All launch checks passed. Ready to open the doors.'
              : `${b.total - b.done} checks to go before the public launch.`}
          </p>
        </div>
      </header>
      <ul
        aria-label="Launch checks"
        className="flex flex-col divide-y divide-border rounded-xl border border-border bg-surface"
      >
        {b.checks.map((c) => (
          <CheckRow key={c.key} c={c} canManage={canManage} />
        ))}
      </ul>
    </div>
  );
}

function CheckRow({ c, canManage }: { c: Check; canManage: boolean }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [editing, setEditing] = useState(false);
  const [note, setNote] = useState(c.note ?? '');
  const [link, setLink] = useState(c.link ?? '');
  const [started, setStarted] = useState<string>();

  async function save(done: boolean) {
    const ok = await form.run(async () => {
      await hq('PUT', `launch-readiness/${c.key}`, {
        done,
        note: note || null,
        link: link || null,
      });
      return true;
    });
    if (ok) {
      setEditing(false);
      await queryClient.invalidateQueries({ queryKey: ['hq-readiness'] });
    }
  }

  async function runLoadTest() {
    await form.run(async () => {
      const r = await hq<{ data: { started: boolean; message: string } }>(
        'POST',
        'launch-readiness/load-test',
        { people: 200, vus: 200, duration: '10m' },
      );
      setStarted(r.data.message);
      await queryClient.invalidateQueries({ queryKey: ['hq-readiness'] });
      return true;
    });
  }

  return (
    <li className="flex flex-col gap-2 p-4 text-sm">
      <div className="flex flex-wrap items-start gap-3">
        {c.done ? (
          <CheckCircle2 aria-hidden className="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" />
        ) : (
          <Circle aria-hidden className="mt-0.5 h-5 w-5 shrink-0 text-text-muted" />
        )}
        <div className="min-w-60 flex-1">
          <p className="font-semibold">
            {c.label}
            <span className="sr-only">: {c.done ? 'passed' : 'not yet'}</span>
          </p>
          <p className="text-text-muted">{c.why}</p>
          {c.done && c.note ? (
            <p className="mt-1">
              {c.note}
              {c.done_by ? <span className="text-text-muted"> · {c.done_by}</span> : null}
              {c.link ? (
                <a
                  href={c.link}
                  target="_blank"
                  rel="noreferrer"
                  className="ml-2 inline-flex items-center gap-1 font-semibold text-brand"
                >
                  Evidence <ExternalLink aria-hidden className="h-3.5 w-3.5" />
                </a>
              ) : null}
            </p>
          ) : null}
          {c.key === 'load_test' && c.started_at ? (
            <p className="mt-1 flex items-center gap-1 text-xs text-text-muted">
              <Gauge aria-hidden className="h-3.5 w-3.5" /> Last started{' '}
              {new Date(c.started_at).toLocaleString('en-ZA', {
                day: 'numeric',
                month: 'short',
                hour: '2-digit',
                minute: '2-digit',
              })}
            </p>
          ) : null}
        </div>
        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-text-muted dark:bg-slate-800">
          {kindWords[c.kind]}
        </span>
      </div>
      {canManage && c.kind === 'manual' ? (
        <div className="flex flex-col gap-2 pl-8">
          {c.key === 'load_test' && !c.done ? (
            <Button
              variant="secondary"
              className="self-start"
              loading={form.busy && !editing}
              onClick={() => void runLoadTest()}
            >
              <PlayCircle aria-hidden className="h-4 w-4" /> Run on staging (200 people, 10 minutes)
            </Button>
          ) : null}
          {started ? <p role="status">{started}</p> : null}
          {editing ? (
            <div className="flex flex-col gap-2">
              <input
                aria-label={`What was done: ${c.label}`}
                placeholder="What was done, and the result"
                className="min-h-10 rounded-md border border-border px-2"
                value={note}
                onChange={(e) => setNote(e.target.value)}
              />
              <input
                aria-label={`Link to the evidence: ${c.label}`}
                placeholder="https:// link to the report or run"
                className="min-h-10 rounded-md border border-border px-2"
                value={link}
                onChange={(e) => setLink(e.target.value)}
              />
              <div className="flex gap-2">
                <Button
                  disabled={note.trim().length < 5}
                  loading={form.busy}
                  onClick={() => void save(true)}
                >
                  Confirm passed
                </Button>
                <Button variant="secondary" onClick={() => setEditing(false)}>
                  Cancel
                </Button>
              </div>
            </div>
          ) : c.done ? (
            <Button variant="ghost" className="self-start" onClick={() => void save(false)}>
              Reopen
            </Button>
          ) : (
            <Button variant="secondary" className="self-start" onClick={() => setEditing(true)}>
              Confirm with evidence
            </Button>
          )}
          <FormMessage message={form.message} />
        </div>
      ) : null}
    </li>
  );
}

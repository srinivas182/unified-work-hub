import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { BadgeCheck, CheckCheck, ClipboardCheck, Factory, Puzzle } from 'lucide-react';
import { Button } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { hq } from './client';
import { useHqCan } from './hooks';
import { plain } from './words';

type Decision = 'in' | 'later' | 'out';

interface Item {
  key: string;
  kind: 'module' | 'pack';
  name: string;
  about: string;
  core: boolean;
  decision: Decision | null;
  note: string | null;
  decided_by: string | null;
  fit: { business: string; on: string | null; note: string | null } | null;
}

interface Board {
  items: Item[];
  counts: {
    in: number;
    later: number;
    out: number;
    undecided: number;
    fit_confirmed: number;
    packs: number;
  };
  confirmed: { at: string; by: string; in: number; later: number; out: number } | null;
}

const words: Record<Decision, string> = { in: 'In', later: 'Later', out: 'Out' };
const tones: Record<Decision, string> = {
  in: 'border-emerald-500 bg-emerald-50 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200',
  later: 'border-amber-400 bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
  out: 'border-slate-400 bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200',
};

/**
 * HQ → Launch scope (Sprint 50, ADR-0143): every module and industry marked in, later or out
 * for the public launch, then confirmed (milestone M8). Sprint 51 adds which founding
 * business confirmed each industry fits.
 */
export function LaunchScopePage() {
  const board = useQuery({
    queryKey: ['hq-scope'],
    queryFn: () => hq<{ data: Board }>('GET', 'launch-scope'),
  });
  const canDecide = useHqCan('packages.manage');
  const canFit = useHqCan('pilot.manage');
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [tab, setTab] = useState<'module' | 'pack'>('module');
  const [show, setShow] = useState<'open' | 'decided' | 'core' | null>(null);
  const b = board.data?.data;

  async function run(fn: () => Promise<unknown>) {
    const ok = await form.run(async () => {
      await fn();
      return true;
    });
    if (ok) await queryClient.invalidateQueries({ queryKey: ['hq-scope'] });
  }

  if (!b)
    return (
      <div
        role="status"
        aria-label="Loading"
        className="h-64 animate-pulse rounded-xl bg-border/40"
      />
    );
  const ofKind = b.items.filter((i) => i.kind === tab);
  const groups = {
    open: ofKind.filter((i) => i.decision === null && !i.core),
    decided: ofKind.filter((i) => i.decision !== null && !i.core),
    core: ofKind.filter((i) => i.core),
  };
  // Start on what still needs a decision; the always-in parts stay out of the way.
  const view = show ?? (groups.open.length > 0 ? 'open' : 'decided');
  const items = groups[view];
  const open = b.items.filter((i) => i.decision === null);

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-semibold">
            <ClipboardCheck aria-hidden className="h-6 w-6 text-brand" /> What’s in at launch
          </h1>
          <p className="text-sm text-text-muted">
            What’s in the public launch, module by module and industry by industry.
          </p>
        </div>
        {canDecide ? (
          <div className="flex flex-wrap gap-2">
            {open.length > 0 ? (
              <Button
                variant="secondary"
                onClick={() =>
                  void run(() =>
                    hq('PUT', 'launch-scope/items', {
                      items: open.map((i) => ({ key: i.key, decision: 'in' })),
                    }),
                  )
                }
              >
                <CheckCheck aria-hidden className="h-4 w-4" /> Mark the {open.length} still open as
                in
              </Button>
            ) : null}
            <Button
              disabled={b.counts.undecided > 0}
              loading={form.busy}
              onClick={() => void run(() => hq('POST', 'launch-scope/confirm'))}
            >
              <BadgeCheck aria-hidden className="h-4 w-4" /> Confirm launch scope
            </Button>
          </div>
        ) : null}
      </header>
      <FormMessage message={form.message} />

      {b.confirmed ? (
        <p
          role="status"
          className="flex items-center gap-2 rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-950 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100"
        >
          <BadgeCheck aria-hidden className="h-5 w-5" />
          Confirmed by {b.confirmed.by} on{' '}
          {new Date(b.confirmed.at).toLocaleDateString('en-ZA', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
          })}
          : {b.confirmed.in} in, {b.confirmed.later} later, {b.confirmed.out} out.
        </p>
      ) : null}

      <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
        {(['in', 'later', 'out'] as Decision[]).map((d) => (
          <div key={d} className="rounded-xl border border-border bg-surface p-4">
            <p className="text-3xl font-bold">{b.counts[d]}</p>
            <p className="text-sm text-text-muted">{words[d]}</p>
          </div>
        ))}
        <div className="rounded-xl border border-border bg-surface p-4">
          <p className={`text-3xl font-bold ${b.counts.undecided > 0 ? 'text-amber-600' : ''}`}>
            {b.counts.undecided}
          </p>
          <p className="text-sm text-text-muted">Still to decide</p>
        </div>
        <div className="rounded-xl border border-border bg-surface p-4">
          <p className="text-3xl font-bold">
            {b.counts.fit_confirmed}
            <span className="text-lg text-text-muted"> / {b.counts.packs}</span>
          </p>
          <p className="text-sm text-text-muted">Industries confirmed by a founding business</p>
        </div>
      </div>

      <div
        role="tablist"
        aria-label="Kind"
        className="flex gap-1 self-start rounded-md border border-border bg-surface p-1"
      >
        {(
          [
            ['module', 'Modules', Puzzle],
            ['pack', 'Industries', Factory],
          ] as const
        ).map(([k, label, Icon]) => (
          <button
            key={k}
            role="tab"
            type="button"
            aria-selected={tab === k}
            onClick={() => {
              setTab(k);
              setShow(null);
            }}
            className={`flex min-h-9 items-center gap-1.5 rounded px-3 text-sm font-semibold ${tab === k ? 'bg-brand text-white' : ''}`}
          >
            <Icon aria-hidden className="h-4 w-4" /> {label}
          </button>
        ))}
      </div>

      <div role="group" aria-label="Show" className="flex flex-wrap gap-2">
        {(
          [
            ['open', 'Still to decide'],
            ['decided', 'Decided'],
            ['core', 'Always in'],
          ] as const
        ).map(([k, label]) =>
          groups[k].length > 0 || k === 'open' ? (
            <button
              key={k}
              type="button"
              aria-pressed={view === k}
              onClick={() => setShow(k)}
              className={`inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3 text-sm ${view === k ? 'border-brand bg-brand text-white' : 'border-border bg-surface hover:bg-background'}`}
            >
              {label} <span className="tabular-nums opacity-70">{groups[k].length}</span>
            </button>
          ) : null,
        )}
      </div>

      {items.length === 0 ? (
        <p className="rounded-xl border border-border bg-surface p-4 text-sm text-text-muted">
          Nothing left to decide here.
        </p>
      ) : null}
      <ul
        aria-label={tab === 'module' ? 'Modules' : 'Industries'}
        className="flex flex-col divide-y divide-border rounded-xl border border-border bg-surface empty:hidden"
      >
        {items.map((i) => (
          <li key={i.key} className="flex flex-wrap items-center gap-3 p-3 text-sm">
            <div className="min-w-56 flex-1">
              <p className="font-semibold">
                {i.name}
                {i.core ? (
                  <span className="ml-2 rounded bg-slate-100 px-1.5 py-0.5 text-xs font-normal text-text-muted dark:bg-slate-800">
                    always in
                  </span>
                ) : null}
              </p>
              <p className="text-xs text-text-muted">{i.note ?? plain(i.about)}</p>
              {i.kind === 'pack' ? (
                <p className="text-xs">
                  {i.fit ? (
                    <span className="text-emerald-700 dark:text-emerald-300">
                      Fit confirmed by {i.fit.business}
                    </span>
                  ) : (
                    <span className="text-text-muted">
                      No founding business has confirmed it fits yet
                    </span>
                  )}
                </p>
              ) : null}
            </div>
            {i.kind === 'pack' && canFit ? (
              <FitButton
                item={i}
                onSave={(business) =>
                  run(() => hq('PUT', `launch-scope/items/${i.key}/fit`, { business }))
                }
              />
            ) : null}
            <div role="radiogroup" aria-label={`${i.name} in the launch`} className="flex gap-1">
              {(['in', 'later', 'out'] as Decision[]).map((d) => (
                <button
                  key={d}
                  type="button"
                  role="radio"
                  aria-checked={i.decision === d}
                  disabled={!canDecide || i.core}
                  onClick={() =>
                    void run(() => hq('PUT', `launch-scope/items/${i.key}`, { decision: d }))
                  }
                  className={`min-h-9 min-w-14 rounded-full border px-3 text-xs font-semibold disabled:cursor-not-allowed ${i.decision === d ? tones[d] : 'border-border text-text-muted'}`}
                >
                  {words[d]}
                </button>
              ))}
            </div>
          </li>
        ))}
      </ul>
    </div>
  );
}

function FitButton({
  item,
  onSave,
}: {
  item: Item;
  onSave: (business: string | null) => Promise<void>;
}) {
  const [open, setOpen] = useState(false);
  const [business, setBusiness] = useState('');
  if (item.fit) {
    return (
      <Button variant="ghost" onClick={() => void onSave(null)}>
        Take back
      </Button>
    );
  }
  return open ? (
    <span className="flex items-center gap-2">
      <input
        aria-label={`Founding business for ${item.name}`}
        placeholder="Founding business"
        className="min-h-9 rounded-md border border-border px-2"
        value={business}
        onChange={(e) => setBusiness(e.target.value)}
      />
      <Button
        disabled={business.trim().length < 2}
        onClick={() => void onSave(business.trim()).then(() => setOpen(false))}
      >
        Save
      </Button>
    </span>
  ) : (
    <Button variant="secondary" onClick={() => setOpen(true)}>
      Confirm fit
    </Button>
  );
}

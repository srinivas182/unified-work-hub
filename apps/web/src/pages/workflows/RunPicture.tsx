import { createElement, useState } from 'react';
import {
  ArrowRightLeft,
  Ban,
  Check,
  ChevronDown,
  ClipboardCheck,
  GitBranch,
  Hourglass,
  ListChecks,
  MessageSquare,
  Siren,
  X,
  Zap,
  type LucideIcon,
} from 'lucide-react';
import type { RunInfo, StepType, TraceLine } from '../../lib/workflows';

const stepIcon: Record<StepType, LucideIcon> = {
  trigger: Zap,
  task: ListChecks,
  condition: GitBranch,
  approval: ClipboardCheck,
  message: MessageSquare,
  escalation: Siren,
  handover: ArrowRightLeft,
};

type Look = 'done' | 'waiting' | 'failed' | 'skipped';

function lookOf(outcome: string): Look {
  if (outcome === 'failed' || outcome === 'rejected') return 'failed';
  if (outcome === 'waiting') return 'waiting';
  if (outcome === 'skipped' || outcome === 'no') return 'skipped';
  return 'done';
}

const lookStyle: Record<Look, { node: string; line: string; dot: string; word: string }> = {
  done: {
    node: 'bg-emerald-600 text-white',
    line: 'bg-emerald-300',
    dot: 'bg-emerald-500',
    word: 'Done',
  },
  waiting: {
    node: 'bg-amber-500 text-white ring-4 ring-amber-200',
    line: 'bg-slate-200',
    dot: 'bg-amber-500',
    word: 'Waiting',
  },
  failed: {
    node: 'bg-red-600 text-white',
    line: 'bg-slate-200',
    dot: 'bg-red-600',
    word: 'Stopped',
  },
  skipped: {
    node: 'bg-white text-slate-400 border-2 border-dashed border-slate-300',
    line: 'bg-slate-200',
    dot: 'bg-slate-300',
    word: 'Skipped',
  },
};

const clock = (iso: string) =>
  new Date(iso).toLocaleTimeString('en-ZA', { hour: '2-digit', minute: '2-digit' });

function gap(from: string, to: string): string | null {
  const minutes = Math.round((new Date(to).getTime() - new Date(from).getTime()) / 60_000);
  if (minutes < 1) return null;
  if (minutes < 60) return `${minutes} min later`;
  const hours = Math.round(minutes / 60);
  return hours < 48 ? `${hours} h later` : `${Math.round(hours / 24)} days later`;
}

/**
 * What a workflow did, as a picture (Sprint 20E): one node per step with its
 * icon, coloured by what happened, with times and how long each wait took.
 */
export function RunPicture({ lines }: { lines: (TraceLine & { at?: string })[] }) {
  return (
    <ol className="flex flex-col">
      {lines.map((l, i) => {
        const look = lookOf(l.outcome);
        const style = lookStyle[look];
        const prevAt = lines[i - 1]?.at;
        const after = l.at && prevAt ? gap(prevAt, l.at) : null;
        return (
          <li key={i} className="relative flex gap-3 pb-4 last:pb-0">
            {i < lines.length - 1 ? (
              <span
                aria-hidden
                className={`absolute top-8 bottom-0 left-[15px] w-0.5 ${style.line}`}
              />
            ) : null}
            <span
              className={`relative z-10 grid h-8 w-8 shrink-0 place-items-center rounded-full ${style.node}`}
            >
              {look === 'failed'
                ? createElement(X, { 'aria-hidden': true, className: 'h-4 w-4' })
                : look === 'waiting'
                  ? createElement(Hourglass, { 'aria-hidden': true, className: 'h-4 w-4' })
                  : look === 'skipped'
                    ? createElement(Ban, { 'aria-hidden': true, className: 'h-4 w-4' })
                    : createElement(stepIcon[l.type] ?? Check, {
                        'aria-hidden': true,
                        className: 'h-4 w-4',
                      })}
            </span>
            <span className="min-w-0 flex-1 pt-1">
              <span className={`block text-sm ${look === 'skipped' ? 'text-text-muted' : ''}`}>
                {l.summary}
              </span>
              <span className="text-xs text-text-muted">
                {style.word}
                {l.at ? ` · ${clock(l.at)}` : ''}
                {after ? ` · ${after}` : ''}
              </span>
            </span>
          </li>
        );
      })}
    </ol>
  );
}

/** One coloured dot per step: a run at a glance. */
export function RunStrip({ lines }: { lines: TraceLine[] }) {
  return (
    <span className="flex items-center gap-1" aria-hidden>
      {lines.map((l, i) => (
        <span key={i} className="flex items-center gap-1">
          {i > 0 ? <span className="h-0.5 w-2 bg-slate-200" /> : null}
          <span className={`h-2.5 w-2.5 rounded-full ${lookStyle[lookOf(l.outcome)].dot}`} />
        </span>
      ))}
    </span>
  );
}

const runWord: Record<RunInfo['status'], { label: string; tone: string }> = {
  done: { label: 'Finished', tone: 'bg-emerald-50 text-emerald-800' },
  waiting: { label: 'Waiting', tone: 'bg-amber-50 text-amber-900' },
  running: { label: 'Running', tone: 'bg-sky-50 text-sky-800' },
  failed: { label: 'Stopped', tone: 'bg-red-50 text-red-800' },
};

/** A list of runs: each a card with its dots; open one to see the picture. */
export function RunList({
  runs,
  showWorkflow = false,
}: {
  runs: RunInfo[];
  showWorkflow?: boolean;
}) {
  const [open, setOpen] = useState<string | null>(runs[0]?.id ?? null);
  return (
    <ul className="flex flex-col gap-2">
      {runs.map((r) => {
        const word = runWord[r.status];
        const expanded = open === r.id;
        return (
          <li key={r.id} className="rounded-lg border border-border">
            <button
              type="button"
              aria-expanded={expanded}
              onClick={() => setOpen(expanded ? null : r.id)}
              className="flex w-full flex-wrap items-center gap-3 px-3 py-2 text-left text-sm"
            >
              <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${word.tone}`}>
                {word.label}
              </span>
              <span className="min-w-0 flex-1 truncate">
                {showWorkflow && r.workflow ? (
                  <span className="font-semibold">{r.workflow} · </span>
                ) : null}
                <span className="text-text-muted">
                  {new Date(r.started_at).toLocaleString('en-ZA', {
                    day: 'numeric',
                    month: 'short',
                    hour: '2-digit',
                    minute: '2-digit',
                  })}{' '}
                  · version {r.version}
                </span>
              </span>
              <RunStrip lines={r.steps} />
              <ChevronDown
                aria-hidden
                className={`h-4 w-4 text-text-muted transition ${expanded ? 'rotate-180' : ''}`}
              />
            </button>
            {expanded ? (
              <div className="border-t border-border px-3 py-3">
                <RunPicture lines={r.steps} />
              </div>
            ) : null}
          </li>
        );
      })}
    </ul>
  );
}

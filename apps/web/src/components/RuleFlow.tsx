import { Fragment } from 'react';
import { ChevronRight, type LucideIcon } from 'lucide-react';

export interface FlowChip {
  label: string;
  hint?: string;
  icon?: LucideIcon;
  tone?: 'when' | 'who' | 'then' | 'warn';
}

const tones = {
  when: 'bg-amber-50 text-amber-900 border-amber-200',
  who: 'bg-sky-50 text-sky-900 border-sky-200',
  then: 'bg-green-50 text-green-900 border-green-200',
  warn: 'bg-red-50 text-red-800 border-red-200',
} as const;

/** A rule as a row of chips with arrows: what starts it → who → then who (Sprint 20C). */
export function RuleFlow({ chips, label }: { chips: FlowChip[]; label: string }) {
  return (
    <ol aria-label={label} className="flex flex-wrap items-center gap-1.5">
      {chips.map((c, i) => (
        <Fragment key={i}>
          {i > 0 ? (
            <li aria-hidden className="text-text-muted">
              <ChevronRight className="h-4 w-4" />
            </li>
          ) : null}
          <li
            className={`inline-flex items-center gap-1.5 rounded-lg border px-2 py-1 text-sm ${tones[c.tone ?? 'who']}`}
          >
            {c.icon ? <c.icon aria-hidden className="h-4 w-4" /> : null}
            <span className="font-semibold">{c.label}</span>
            {c.hint ? <span className="text-xs opacity-75">{c.hint}</span> : null}
          </li>
        </Fragment>
      ))}
    </ol>
  );
}

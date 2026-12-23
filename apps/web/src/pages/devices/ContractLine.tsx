import { ShieldCheck } from 'lucide-react';
import { hoursWords, type SupportContract } from '../../lib/clientIt';

/** "Gold · 11 h of 10 h this month · reply in 1 h, fix in 8 h" (Sprint 28C). */
export function ContractLine({ contract: c }: { contract: SupportContract }) {
  const pct = c.monthly_minutes
    ? Math.min(100, Math.round((c.used_minutes / c.monthly_minutes) * 100))
    : 0;
  return (
    <div className="flex flex-col gap-2">
      <p className="flex flex-wrap items-center gap-2 text-sm">
        <ShieldCheck aria-hidden className="h-4 w-4 text-brand" />
        <span className="font-semibold">{c.plan} contract</span>
        {c.respond_minutes ? (
          <span className="text-text-muted">· reply within {hoursWords(c.respond_minutes)}</span>
        ) : null}
        {c.resolve_minutes ? (
          <span className="text-text-muted">· fix within {hoursWords(c.resolve_minutes)}</span>
        ) : null}
        {c.after_hours ? (
          <span className="rounded-full bg-sky-100 px-2 py-0.5 text-xs font-semibold text-sky-900">
            After hours
          </span>
        ) : null}
        {!c.active ? (
          <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold">
            Not running now
          </span>
        ) : null}
      </p>
      {c.monthly_minutes ? (
        <div>
          <div
            className="h-2 overflow-hidden rounded-full bg-background"
            role="progressbar"
            aria-label="Hours used this month"
            aria-valuenow={c.used_minutes}
            aria-valuemax={c.monthly_minutes}
          >
            <div
              className={`h-full ${c.over ? 'bg-red-500' : pct >= 80 ? 'bg-amber-500' : 'bg-brand'}`}
              style={{ width: `${pct}%` }}
            />
          </div>
          <p
            className={`mt-1 text-xs ${c.over ? 'font-semibold text-red-800' : 'text-text-muted'}`}
          >
            {hoursWords(c.used_minutes)} of {hoursWords(c.monthly_minutes)} used this month
            {c.over ? ': over, extra time can be billed' : ''}
          </p>
        </div>
      ) : null}
    </div>
  );
}

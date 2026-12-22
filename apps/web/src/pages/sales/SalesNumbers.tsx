import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { X } from 'lucide-react';
import { BarList, SeriesBars } from '../../components/charts';
import { getJson } from '../../lib/jobs';
import { rands } from '../../lib/sales';

interface Numbers {
  months: {
    month: string;
    won_count: number;
    won_minor: number;
    lost_count: number;
    lost_minor: number;
  }[];
  forecast: { month: string | null; count: number; weighted_minor: number }[];
  people: { id: string; name: string; open_minor: number; won_minor: number; won_count: number }[];
  lost_reasons: { reason: string; count: number; value_minor: number }[];
  totals: {
    win_rate: number | null;
    average_won_minor: number | null;
    won_minor: number;
    won_count: number;
    average_days_to_win: number | null;
  };
}

interface DrillDeal {
  id: string;
  title: string;
  value_minor: number;
  status: string;
  stage: string | null;
  owner: string | null;
  lost_reason: string | null;
}

type Drill = { title: string; query: string };

const monthName = (m: string | null) =>
  m === null
    ? 'No date'
    : new Date(`${m}-01T00:00:00`).toLocaleDateString('en-ZA', { month: 'short', year: '2-digit' });

/**
 * The sales numbers (Sprint 21E): every bar and row opens the deals behind it.
 */
export function SalesNumbers({ companyId }: { companyId: string }) {
  const numbers = useQuery({
    queryKey: ['sales-numbers', companyId],
    queryFn: async () =>
      (await getJson<{ data: Numbers }>(`sales/dashboard?company_id=${companyId}`)).data,
  });
  const [drill, setDrill] = useState<Drill>();
  const n = numbers.data;
  if (!n) return <p className="text-sm text-text-muted">Loading…</p>;

  return (
    <div className="flex flex-col gap-4">
      <section aria-label="Totals" className="grid gap-3 sm:grid-cols-4">
        <Tile
          label="Win rate (6 months)"
          value={n.totals.win_rate === null ? '–' : `${n.totals.win_rate}%`}
          hint="Won out of all closed deals"
        />
        <Tile
          label="Won (6 months)"
          value={rands(n.totals.won_minor)}
          hint={`${n.totals.won_count} deals`}
        />
        <Tile
          label="Average deal won"
          value={n.totals.average_won_minor === null ? '–' : rands(n.totals.average_won_minor)}
        />
        <Tile
          label="Days to win"
          value={n.totals.average_days_to_win === null ? '–' : String(n.totals.average_days_to_win)}
          hint="From adding the deal to winning it"
        />
      </section>

      <div className="grid gap-4 lg:grid-cols-2">
        <section className="rounded-lg border border-border bg-surface p-4 shadow-sm">
          <WonLost
            months={n.months}
            onPick={(month, status) =>
              setDrill({
                title: `${status === 'won' ? 'Won' : 'Lost'} in ${monthName(month)}`,
                query: `status=${status}&month=${month}`,
              })
            }
          />
        </section>
        <section className="rounded-lg border border-border bg-surface p-4 shadow-sm">
          <SeriesBars
            title="Likely to close, by expected month"
            unit=""
            format={(v) => rands(v * 100)}
            points={n.forecast.map((f) => ({
              key: f.month ?? 'none',
              value: Math.round(f.weighted_minor / 100),
            }))}
            label={(k) => monthName(k === 'none' ? null : k)}
            onPick={(k) =>
              setDrill({
                title: `Expected to close: ${monthName(k === 'none' ? null : k)}`,
                query: `status=open&close_month=${k}`,
              })
            }
          />
        </section>
        <section className="rounded-lg border border-border bg-surface p-4 shadow-sm">
          <BarList
            title="Won by person (6 months)"
            unit=""
            format={(v) => rands(v * 100)}
            rows={n.people.map((p) => ({
              key: p.id,
              label: p.name,
              value: Math.round(p.won_minor / 100),
              note: `${rands(p.open_minor)} still open`,
            }))}
            onPick={(id) =>
              setDrill({
                title: `${n.people.find((p) => p.id === id)?.name ?? ''}: open deals`,
                query: `status=open&owner_id=${id}`,
              })
            }
          />
        </section>
        <section className="rounded-lg border border-border bg-surface p-4 shadow-sm">
          {n.lost_reasons.length === 0 ? (
            <p className="text-sm text-text-muted">No deals lost in the last 6 months.</p>
          ) : (
            <BarList
              title="Why deals were lost"
              unit="deals"
              rows={n.lost_reasons.map((r) => ({
                key: r.reason,
                label: r.reason,
                value: r.count,
                note: rands(r.value_minor),
              }))}
              onPick={() => setDrill({ title: 'Lost deals', query: 'status=lost' })}
            />
          )}
        </section>
      </div>
      {drill ? (
        <DrillPanel companyId={companyId} drill={drill} onClose={() => setDrill(undefined)} />
      ) : null}
    </div>
  );
}

function Tile({ label, value, hint }: { label: string; value: string; hint?: string }) {
  return (
    <div className="rounded-lg border border-border bg-surface p-4 shadow-sm">
      <p className="text-xs font-semibold uppercase tracking-wide text-text-muted">{label}</p>
      <p className="text-2xl font-bold">{value}</p>
      {hint ? <p className="text-xs text-text-muted">{hint}</p> : null}
    </div>
  );
}

/** Won (green, ✓) and lost (red, ✕) side by side per month; click a bar for its deals. */
function WonLost({
  months,
  onPick,
}: {
  months: Numbers['months'];
  onPick: (month: string, status: 'won' | 'lost') => void;
}) {
  const max = Math.max(1, ...months.flatMap((m) => [m.won_minor, m.lost_minor]));
  return (
    <figure className="flex flex-col gap-2">
      <figcaption className="flex items-center justify-between text-sm font-semibold">
        Won and lost by month
        <span className="flex gap-3 text-xs font-normal">
          <span className="flex items-center gap-1">
            <span aria-hidden className="h-2.5 w-2.5 rounded-sm bg-success" /> ✓ Won
          </span>
          <span className="flex items-center gap-1">
            <span aria-hidden className="h-2.5 w-2.5 rounded-sm bg-danger" /> ✕ Lost
          </span>
        </span>
      </figcaption>
      <div className="flex h-44 items-end gap-3 border-b border-border pb-1">
        {months.map((m) => (
          <div key={m.month} className="flex flex-1 flex-col items-center gap-1">
            <div className="flex h-36 w-full items-end justify-center gap-1">
              {(['won', 'lost'] as const).map((status) => {
                const value = status === 'won' ? m.won_minor : m.lost_minor;
                const count = status === 'won' ? m.won_count : m.lost_count;
                return (
                  <button
                    key={status}
                    type="button"
                    onClick={() => onPick(m.month, status)}
                    aria-label={`${status === 'won' ? 'Won' : 'Lost'} in ${monthName(m.month)}: ${count} deals, ${rands(value)}`}
                    title={`${count} · ${rands(value)}`}
                    className={`w-4 rounded-t ${status === 'won' ? 'bg-success' : 'bg-danger'} hover:opacity-80`}
                    style={{ height: `${Math.max(2, (value / max) * 100)}%` }}
                  />
                );
              })}
            </div>
          </div>
        ))}
      </div>
      <div className="flex gap-3 text-xs text-text-muted">
        {months.map((m) => (
          <span key={m.month} className="flex-1 text-center">
            {monthName(m.month)}
          </span>
        ))}
      </div>
    </figure>
  );
}

function DrillPanel({
  companyId,
  drill,
  onClose,
}: {
  companyId: string;
  drill: Drill;
  onClose: () => void;
}) {
  const deals = useQuery({
    queryKey: ['sales-drill', companyId, drill.query],
    queryFn: async () =>
      (await getJson<{ data: DrillDeal[] }>(`sales/deals?company_id=${companyId}&${drill.query}`))
        .data,
  });
  return (
    <div className="fixed inset-0 z-40 flex justify-end bg-black/30" onClick={onClose}>
      <aside
        role="dialog"
        aria-modal="true"
        aria-label={drill.title}
        className="flex h-full w-full max-w-md flex-col gap-3 overflow-y-auto bg-background p-4 shadow-xl"
        onClick={(e) => e.stopPropagation()}
      >
        <header className="flex items-start gap-2">
          <h2 className="flex-1 text-lg font-semibold">{drill.title}</h2>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close"
            className="rounded p-1 hover:bg-surface"
          >
            <X aria-hidden className="h-5 w-5" />
          </button>
        </header>
        {deals.data?.length === 0 ? (
          <p className="text-sm text-text-muted">No deals here.</p>
        ) : null}
        <ul className="flex flex-col gap-2">
          {deals.data?.map((d) => (
            <li key={d.id} className="rounded-md border border-border bg-surface p-3 text-sm">
              <p className="flex justify-between gap-2 font-semibold">
                <span>{d.title}</span>
                <span>{rands(d.value_minor)}</span>
              </p>
              <p className="text-xs text-text-muted">
                {[d.stage, d.owner, d.lost_reason ? `Lost: ${d.lost_reason}` : null]
                  .filter(Boolean)
                  .join(' · ')}
              </p>
            </li>
          ))}
        </ul>
      </aside>
    </div>
  );
}

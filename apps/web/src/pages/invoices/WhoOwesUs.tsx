import { useState } from 'react';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { BellRing, PartyPopper } from 'lucide-react';
import { EmptyState } from '../../components/ui';
import { bucketNames, useReceivables, type Bucket } from '../../lib/invoices';
import { money, sendJson } from '../../lib/quotes';
import { whenWords } from '../quotes/paperUtils';

const tones: Record<Bucket, string> = {
  not_due: 'border-slate-200',
  days_1_30: 'border-amber-300',
  days_31_60: 'border-orange-400',
  days_61_90: 'border-rose-400',
  days_90_plus: 'border-rose-600',
};

/**
 * "Who owes us" (Sprint 22D): unpaid invoices in columns by how late they
 * are, the clients who owe most, and a polite "Remind" on each.
 */
export function WhoOwesUs({ companyId }: { companyId: string }) {
  const board = useReceivables(companyId);
  const queryClient = useQueryClient();
  const [said, setSaid] = useState<Record<string, string>>({});

  async function remind(id: string) {
    try {
      const res = await sendJson<{ data: { channel: string } }>(
        'POST',
        `billing/invoices/${id}/remind`,
      );
      setSaid((s) => ({
        ...s,
        [id]: res.data.channel === 'whatsapp' ? 'Sent on WhatsApp' : 'Sent by email',
      }));
      void queryClient.invalidateQueries({ queryKey: ['receivables', companyId] });
    } catch (e) {
      setSaid((s) => ({ ...s, [id]: (e as { detail?: string }).detail ?? 'Didn’t send' }));
    }
  }

  if (!board.data) return <p className="text-sm text-text-muted">Adding it up…</p>;
  if (board.data.total_minor === 0) {
    return (
      <EmptyState
        title="Nobody owes you anything"
        message="Every issued invoice is paid or credited."
        icon={PartyPopper}
      />
    );
  }
  const columns = Object.keys(bucketNames) as Bucket[];

  return (
    <div className="flex flex-col gap-4">
      <section className="flex flex-wrap gap-3">
        <div className="rounded-lg border border-brand/40 bg-brand/5 p-4">
          <p className="text-sm text-text-muted">Owed to you</p>
          <p className="text-2xl font-bold tabular-nums">{money(board.data.total_minor)}</p>
        </div>
        <div className="flex-1 rounded-lg border border-border bg-surface p-4 text-sm">
          <p className="mb-1 text-text-muted">Owes the most</p>
          <ul className="flex flex-wrap gap-x-6 gap-y-1">
            {board.data.clients.slice(0, 4).map((c) => (
              <li key={c.key}>
                <strong>{c.name}</strong> {money(c.owed_minor)}
                {c.late_minor > 0 ? (
                  <span className="text-danger"> · {money(c.late_minor)} late</span>
                ) : null}
              </li>
            ))}
          </ul>
        </div>
      </section>
      <div className="grid gap-3 lg:grid-cols-5">
        {columns.map((b) => {
          const rows = board.data!.invoices.filter((i) => i.bucket === b);
          return (
            <section
              key={b}
              aria-label={bucketNames[b]}
              className={`flex min-h-32 flex-col gap-2 rounded-lg border-t-4 bg-surface p-3 shadow-sm ${tones[b]}`}
            >
              <header className="flex items-baseline justify-between">
                <h3 className="text-sm font-semibold">{bucketNames[b]}</h3>
                <span className="text-sm tabular-nums text-text-muted">
                  {money(board.data!.buckets[b])}
                </span>
              </header>
              {rows.map((r) => (
                <article
                  key={r.id}
                  className="flex flex-col gap-1 rounded-md border border-border bg-background p-2 text-sm"
                >
                  <Link to={`/invoices/${r.id}`} className="font-semibold hover:text-brand">
                    {r.client}
                  </Link>
                  <span className="flex justify-between text-text-muted">
                    <span>{r.number}</span>
                    <span className="font-semibold text-text tabular-nums">
                      {money(r.owed_minor)}
                    </span>
                  </span>
                  {r.days_late > 0 ? (
                    <span className="text-xs text-danger">{r.days_late} days late</span>
                  ) : null}
                  {r.last_reminder_at ? (
                    <span className="text-xs text-text-muted">
                      Reminded {whenWords(r.last_reminder_at)}
                    </span>
                  ) : null}
                  {board.data!.can_manage ? (
                    said[r.id] ? (
                      <span role="status" className="text-xs text-success">
                        {said[r.id]}
                      </span>
                    ) : r.can_remind ? (
                      <button
                        type="button"
                        onClick={() => void remind(r.id)}
                        className="inline-flex items-center gap-1 self-start text-xs font-semibold text-brand"
                      >
                        <BellRing aria-hidden className="h-3 w-3" /> Remind
                      </button>
                    ) : (
                      <span className="text-xs text-text-muted">
                        Add their email or cell number to remind them
                      </span>
                    )
                  ) : null}
                </article>
              ))}
            </section>
          );
        })}
      </div>
    </div>
  );
}

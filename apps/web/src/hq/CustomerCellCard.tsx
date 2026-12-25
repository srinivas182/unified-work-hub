import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowRight, CheckCircle2, Circle, Loader2, XCircle, type LucideIcon } from 'lucide-react';
import { Button, Card } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { hq } from './client';
import { useHqCan } from './hooks';

type StepStatus = 'waiting' | 'done' | 'later' | 'stopped';

interface Move {
  id: string;
  from: string;
  to: string;
  status: 'waiting' | 'copying' | 'switching' | 'done' | 'failed';
  steps: { step: string; status: StepStatus }[];
  rows: number;
  error: string | null;
  requested_by: string | null;
  created_at: string;
  finished_at: string | null;
}

interface Destination {
  id: string;
  key: string;
  kind: 'shared' | 'enterprise';
  dedicated_group_id: string | null;
}

const stepWords: Record<string, string> = {
  export: 'Pause changes and pack up',
  carry: 'Carry it over',
  import: 'Unpack and check every table',
  switch: 'Point every address at the new cell',
  clear: 'Clear the old copy',
};
const look: Record<StepStatus | 'running', { icon: LucideIcon; tone: string }> = {
  waiting: { icon: Circle, tone: 'text-text-muted' },
  running: { icon: Loader2, tone: 'animate-spin text-sky-600' },
  done: { icon: CheckCircle2, tone: 'text-emerald-600' },
  later: { icon: CheckCircle2, tone: 'text-amber-600' },
  stopped: { icon: XCircle, tone: 'text-red-600' },
};

/**
 * Where a customer's workspace lives, and moving it to another cell
 * (Sprint 47A-2, ADR-0134). Changes pause while it's copied;
 * if anything fails, nothing moves.
 */
export function CustomerCellCard({ groupId, cell }: { groupId: string; cell: string }) {
  const canMove = useHqCan('cells.manage');
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [to, setTo] = useState('');
  const [confirming, setConfirming] = useState(false);
  const moves = useQuery({
    queryKey: ['hq-moves', groupId],
    queryFn: () =>
      hq<{ data: Move[]; destinations: Destination[] }>('GET', `customers/${groupId}/moves`),
    refetchInterval: (q) =>
      q.state.data?.data.some((m) => ['waiting', 'copying', 'switching'].includes(m.status))
        ? 5000
        : false,
  });
  const list = moves.data?.data ?? [];
  const destinations = moves.data?.destinations ?? [];
  const latest = list[0];
  const open = latest && ['waiting', 'copying', 'switching'].includes(latest.status);
  const target = destinations.find((d) => d.id === to);

  async function move() {
    const ok = await form.run(async () => {
      await hq('POST', `customers/${groupId}/move`, { to_cell_id: to });
      return true;
    });
    if (ok) {
      setConfirming(false);
      setTo('');
      await queryClient.invalidateQueries({ queryKey: ['hq-moves', groupId] });
      await queryClient.invalidateQueries({ queryKey: ['hq-customer', groupId] });
    }
  }

  return (
    <Card title="Where it lives">
      <div className="flex flex-col gap-3 text-sm">
        <p>
          In cell <span className="font-mono font-semibold">{cell}</span>.
        </p>
        {latest ? (
          <section
            aria-label="Latest move"
            className="flex flex-col gap-2 rounded-md border border-border p-3"
          >
            <p className="flex flex-wrap items-center gap-1.5 font-semibold">
              <span className="font-mono">{latest.from}</span>
              <ArrowRight aria-hidden className="h-4 w-4" />
              <span className="font-mono">{latest.to}</span>
              <span className="font-normal text-text-muted">
                ·{' '}
                {latest.status === 'done'
                  ? `moved ${latest.rows.toLocaleString('en-ZA')} records`
                  : latest.status === 'failed'
                    ? 'called off, nothing moved'
                    : 'moving now: changes are paused until it finishes'}
              </span>
            </p>
            <ol className="grid gap-1 sm:grid-cols-5">
              {latest.steps.map((s, i) => {
                const firstWaiting = latest.steps.findIndex((x) => x.status === 'waiting');
                const state =
                  open && s.status === 'waiting' && i === firstWaiting ? 'running' : s.status;
                const L = look[state];
                const Icon = L.icon;
                return (
                  <li key={s.step} className="flex items-start gap-1.5">
                    <Icon aria-hidden className={`mt-0.5 h-4 w-4 shrink-0 ${L.tone}`} />
                    <span>
                      {stepWords[s.step] ?? s.step}
                      <span className="sr-only">: {state}</span>
                    </span>
                  </li>
                );
              })}
            </ol>
            {latest.error ? <p className="text-danger">{latest.error}</p> : null}
          </section>
        ) : null}
        {canMove && !open && destinations.length > 0 ? (
          <div className="flex flex-col gap-2">
            <label className="flex flex-col gap-1">
              Move to
              <select
                className="min-h-10 rounded-md border border-border bg-surface px-2"
                value={to}
                onChange={(e) => {
                  setTo(e.target.value);
                  setConfirming(false);
                }}
              >
                <option value="">Choose a cell</option>
                {destinations.map((d) => (
                  <option key={d.id} value={d.id}>
                    {d.key} · {d.dedicated_group_id === groupId ? 'their own cell' : 'shared'}
                  </option>
                ))}
              </select>
            </label>
            {to && !confirming ? (
              <Button
                variant="secondary"
                className="self-start"
                onClick={() => setConfirming(true)}
              >
                Move to {target?.key}
              </Button>
            ) : null}
            {confirming ? (
              <div
                role="alertdialog"
                aria-label="Confirm the move"
                className="flex flex-col gap-2 rounded-md bg-amber-50 p-3 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100"
              >
                <p>
                  While it moves, people can still look at everything but can’t change anything
                  until the copy finishes. Some people may need to sign in again afterwards. If
                  anything fails, nothing moves.
                </p>
                <div className="flex gap-2">
                  <Button loading={form.busy} onClick={() => void move()}>
                    Move now
                  </Button>
                  <Button variant="secondary" onClick={() => setConfirming(false)}>
                    Not now
                  </Button>
                </div>
              </div>
            ) : null}
            <FormMessage message={form.message} />
          </div>
        ) : null}
      </div>
    </Card>
  );
}

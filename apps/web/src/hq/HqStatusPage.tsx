import { useState } from 'react';
import { ModuleKpis } from '../components/ModuleKpis';
import type { ModuleInsights } from '../lib/insights';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../components/ui';
import { hq } from './client';
import { useHqCan } from './hooks';

type State = 'ok' | 'slow' | 'down';

interface Incident {
  id: string;
  title: string;
  status: string;
  impact: 'minor' | 'major';
  resolved_at: string | null;
  updates: { at: string; status: string; message: string }[];
}

interface Snapshot {
  state: State;
  regions: { name: string; state: State }[];
  incidents: Incident[];
  cells: string[];
}

const words: Record<State, string> = {
  ok: 'Working normally',
  slow: 'Some problems',
  down: 'Not working',
};
const tone: Record<State, string> = {
  ok: 'text-emerald-700',
  slow: 'text-amber-700',
  down: 'text-red-700',
};

/** The public status page from HQ (Sprint 31B): cells checked each minute, and incidents written here in plain words. */
export function HqStatusPage() {
  const canWrite = useHqCan('customers.pause');
  const queryClient = useQueryClient();
  const status = useQuery({
    queryKey: ['hq-status'],
    queryFn: () => hq<{ data: Snapshot }>('GET', 'status'),
    refetchInterval: 60_000,
  });
  const [draft, setDraft] = useState({
    title: '',
    message: '',
    impact: 'minor' as 'minor' | 'major',
  });
  const [next, setNext] = useState<Record<string, { status: string; message: string }>>({});
  const s = status.data?.data;
  const set = (data: { data: Snapshot }) => queryClient.setQueryData(['hq-status'], data);

  async function open() {
    set(await hq('POST', 'status/incidents', { ...draft, cells: [] }));
    setDraft({ title: '', message: '', impact: 'minor' });
  }

  async function update(id: string) {
    const n = next[id];
    if (!n) return;
    set(await hq('PUT', `status/incidents/${id}`, n));
    setNext((v) => ({ ...v, [id]: { status: n.status, message: '' } }));
  }

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4">
      <div>
        <h1 className="text-2xl font-bold">Status page</h1>
        <p className="text-sm text-text-muted">
          Every cell is checked each minute; three misses in a row shows it as down. Customers see
          this at /status, and a copy is published to separate storage so it stays up if we don’t.
        </p>
      </div>
      <ModuleKpis
        module="hq-status"
        load={async () => (await hq<{ data: ModuleInsights }>('GET', 'insights/status')).data}
      />
      <Card title={s ? `Right now: ${words[s.state]}` : 'Right now'}>
        <ul className="flex flex-col divide-y divide-border text-sm">
          {(s?.regions ?? []).map((r) => (
            <li key={r.name} className="flex justify-between py-2">
              <span>{r.name}</span>
              <b className={tone[r.state]}>{words[r.state]}</b>
            </li>
          ))}
        </ul>
      </Card>
      {canWrite ? (
        <Card title="Tell customers about a problem">
          <div className="flex flex-col gap-2 text-sm">
            <input
              aria-label="What’s wrong"
              value={draft.title}
              onChange={(e) => setDraft({ ...draft, title: e.target.value })}
              placeholder="For example: WhatsApp messages are slow"
              className="min-h-10 rounded-md border border-border bg-surface px-2"
            />
            <textarea
              aria-label="First update"
              rows={2}
              value={draft.message}
              onChange={(e) => setDraft({ ...draft, message: e.target.value })}
              placeholder="What people will notice, and what we’re doing."
              className="rounded-md border border-border bg-surface p-2"
            />
            <div className="flex gap-2">
              {(['minor', 'major'] as const).map((i) => (
                <button
                  key={i}
                  type="button"
                  aria-pressed={draft.impact === i}
                  onClick={() => setDraft({ ...draft, impact: i })}
                  className={`rounded-md border px-3 py-1.5 ${draft.impact === i ? 'border-brand bg-brand text-brand-contrast' : 'border-border'}`}
                >
                  {i === 'minor' ? 'Some things slow or failing' : 'Not working'}
                </button>
              ))}
            </div>
            <Button
              className="self-start"
              disabled={draft.title.trim().length < 4 || draft.message.trim().length < 4}
              onClick={() => void open()}
            >
              Publish to the status page
            </Button>
          </div>
        </Card>
      ) : null}
      <Card title="Incidents (last 14 days)">
        <ul className="flex flex-col divide-y divide-border text-sm">
          {(s?.incidents ?? []).map((i) => (
            <li key={i.id} className="flex flex-col gap-1 py-3">
              <p className="font-semibold">
                {i.title}{' '}
                <span className="font-normal text-text-muted">
                  · {i.resolved_at ? 'resolved' : i.status}
                </span>
              </p>
              {i.updates.map((u) => (
                <p key={u.at} className="text-text-muted">
                  <b className="capitalize text-text">{u.status}</b> ·{' '}
                  {new Date(u.at).toLocaleString('en-ZA')} — {u.message}
                </p>
              ))}
              {canWrite && !i.resolved_at ? (
                <div className="mt-1 flex flex-wrap gap-2">
                  <select
                    aria-label={`Status of ${i.title}`}
                    value={next[i.id]?.status ?? i.status}
                    onChange={(e) =>
                      setNext((v) => ({
                        ...v,
                        [i.id]: { status: e.target.value, message: v[i.id]?.message ?? '' },
                      }))
                    }
                    className="min-h-9 rounded-md border border-border bg-surface px-2"
                  >
                    {['investigating', 'identified', 'monitoring', 'resolved'].map((st) => (
                      <option key={st} value={st}>
                        {st}
                      </option>
                    ))}
                  </select>
                  <input
                    aria-label={`Update on ${i.title}`}
                    value={next[i.id]?.message ?? ''}
                    onChange={(e) =>
                      setNext((v) => ({
                        ...v,
                        [i.id]: { status: v[i.id]?.status ?? i.status, message: e.target.value },
                      }))
                    }
                    placeholder="A sentence for customers"
                    className="min-h-9 min-w-64 flex-1 rounded-md border border-border bg-surface px-2"
                  />
                  <Button
                    disabled={(next[i.id]?.message ?? '').trim().length < 4}
                    onClick={() => void update(i.id)}
                  >
                    Post update
                  </Button>
                </div>
              ) : null}
            </li>
          ))}
          {s && s.incidents.length === 0 ? (
            <li className="py-2 text-text-muted">No incidents.</li>
          ) : null}
        </ul>
      </Card>
    </div>
  );
}

import { useQuery } from '@tanstack/react-query';
import { CheckCircle2, AlertTriangle, XCircle, type LucideIcon } from 'lucide-react';
import { getJson } from '../../lib/jobs';

type State = 'ok' | 'slow' | 'down';

interface Status {
  state?: State;
  regions?: { name: string; state: State }[];
  incidents?: {
    id: string;
    title: string;
    status: string;
    started_at: string;
    resolved_at: string | null;
    updates: { at: string; status: string; message: string }[];
  }[];
  updated_at?: string;
}

const look: Record<State, { words: string; icon: LucideIcon; tone: string }> = {
  ok: { words: 'Working normally', icon: CheckCircle2, tone: 'bg-emerald-700' },
  slow: { words: 'Some problems', icon: AlertTriangle, tone: 'bg-amber-700' },
  down: { words: 'Not working', icon: XCircle, tone: 'bg-red-700' },
};

const when = (iso: string) =>
  new Date(iso).toLocaleString('en-ZA', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  });

/** The public status page (Sprint 31B, ADR-0083): each region's state and incidents in plain words. */
export function StatusPage() {
  const status = useQuery({
    queryKey: ['website-status'],
    queryFn: () => getJson<{ data: Status }>('website/status'),
    refetchInterval: 60_000,
  });
  const s = status.data?.data;
  const state = s?.state ?? 'ok';
  const Icon = look[state].icon;
  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-6 px-4 py-10">
      <header className={`flex items-center gap-3 rounded-xl p-5 text-white ${look[state].tone}`}>
        <Icon aria-hidden className="h-8 w-8" />
        <div>
          <h1 className="text-2xl font-bold">{s?.state ? look[state].words : 'Checking…'}</h1>
          <p className="text-sm opacity-90">
            Every region is checked each minute
            {s?.updated_at ? ` · updated ${when(s.updated_at)}` : ''}.
          </p>
        </div>
      </header>
      <section aria-label="Regions" className="rounded-xl border border-border bg-surface">
        <ul className="divide-y divide-border">
          {(s?.regions ?? []).map((r) => {
            const RIcon = look[r.state].icon;
            return (
              <li key={r.name} className="flex items-center justify-between px-4 py-3">
                <span>{r.name}</span>
                <span className="flex items-center gap-1.5 text-sm font-semibold">
                  <RIcon aria-hidden className="h-4 w-4" /> {look[r.state].words}
                </span>
              </li>
            );
          })}
        </ul>
      </section>
      <section aria-label="Incidents" className="flex flex-col gap-3">
        <h2 className="text-lg font-semibold">Incidents</h2>
        {(s?.incidents ?? []).length === 0 ? (
          <p className="text-sm text-text-muted">No incidents in the last 14 days.</p>
        ) : null}
        {(s?.incidents ?? []).map((i) => (
          <article key={i.id} className="rounded-xl border border-border bg-surface p-4">
            <h3 className="font-semibold">
              {i.title}{' '}
              <span className="text-sm font-normal text-text-muted">
                {i.resolved_at ? `· resolved ${when(i.resolved_at)}` : '· ongoing'}
              </span>
            </h3>
            <ol className="mt-2 flex flex-col gap-1.5 text-sm">
              {i.updates.map((u) => (
                <li key={u.at}>
                  <b className="capitalize">{u.status}</b>{' '}
                  <span className="text-text-muted">· {when(u.at)}</span> — {u.message}
                </li>
              ))}
            </ol>
          </article>
        ))}
      </section>
    </div>
  );
}

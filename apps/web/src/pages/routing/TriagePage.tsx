import { useState } from 'react';
import { Shuffle as ShuffleIcon } from 'lucide-react';
import { Link } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, EmptyState } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useCompanies } from '../../lib/branding-context';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { statusLabel, timeLeft, type RoutedRequest } from '../../lib/routing';
import { FormMessage } from '../auth/AuthLayout';
import { Loading } from '../../components/PageState';

/** Requests nobody could place: pick the company (or companies), or mark as not work. */
export function TriagePage() {
  const [tab, setTab] = useState<'triage' | 'done'>('triage');
  const list = useQuery({
    queryKey: ['routing-requests', tab],
    queryFn: () =>
      getJson<{ data: RoutedRequest[]; waiting: number }>(`routing/requests?status=${tab}`),
    refetchInterval: 60_000,
  });

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4">
      <div>
        <h1 className="text-2xl font-bold">Requests to sort</h1>
        <p className="text-sm text-text-muted">
          New emails and WhatsApps in the group’s inbox go to the right company by your rules. The
          ones the rules can’t place wait here. Choose the company, or more than one for linked
          jobs.
        </p>
      </div>
      <div role="tablist" className="flex gap-2">
        {(['triage', 'done'] as const).map((t) => (
          <button
            key={t}
            role="tab"
            aria-selected={tab === t}
            onClick={() => setTab(t)}
            className={`rounded-md px-3 py-1.5 text-sm font-semibold ${tab === t ? 'bg-brand text-brand-contrast' : 'border border-border'}`}
          >
            {t === 'triage'
              ? `To sort${list.data && tab === 'triage' ? ` (${list.data.waiting})` : ''}`
              : 'Recently sent'}
          </button>
        ))}
      </div>
      {list.isLoading ? <Loading /> : null}
      {list.data?.data.length === 0 ? (
        <EmptyState
          icon={ShuffleIcon}
          title={tab === 'triage' ? 'Nothing to sort' : 'Nothing yet'}
          message={
            tab === 'triage'
              ? 'Every request found its company.'
              : 'Requests routed by your rules show here.'
          }
        />
      ) : null}
      {list.data?.data.map((r) =>
        tab === 'triage' ? <ToSort key={r.id} request={r} /> : <Sent key={r.id} request={r} />,
      )}
    </div>
  );
}

function ToSort({ request: r }: { request: RoutedRequest }) {
  const companies = useCompanies();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [chosen, setChosen] = useState<string[]>(r.suggested.map((s) => s.id));
  const [remember, setRemember] = useState(false);

  async function send(path: 'sort' | 'dismiss') {
    const ok = await form.run(async () =>
      path === 'sort'
        ? unwrap(
            await api.POST('/routing/requests/{routed}/sort', {
              params: { path: { routed: r.id } },
              body: { company_ids: chosen, remember_client: remember } as never,
            }),
          )
        : unwrap(
            await api.POST('/routing/requests/{routed}/dismiss', {
              params: { path: { routed: r.id } },
            }),
          ),
    );
    if (ok) void queryClient.invalidateQueries({ queryKey: ['routing-requests'] });
  }

  return (
    <Card
      title={r.conversation?.subject ?? 'Request'}
      actions={
        <span
          className={`rounded-full px-2 py-0.5 text-xs font-semibold ${r.late ? 'bg-red-100 text-danger' : 'bg-amber-100 text-warning'}`}
        >
          {timeLeft(r.due_at)}
          {r.escalated ? ' · escalated' : ''}
        </span>
      }
    >
      <div className="flex flex-col gap-3 text-sm">
        <p className="text-text-muted">
          {r.conversation?.channel === 'whatsapp' ? 'WhatsApp' : 'Email'} from{' '}
          {r.conversation?.contact ?? 'unknown'} ·{' '}
          <Link className="underline" to={`/inbox/${r.conversation?.id ?? ''}`}>
            open
          </Link>
        </p>
        {r.conversation?.snippet ? (
          <p className="whitespace-pre-wrap rounded-md bg-slate-50 p-2">{r.conversation.snippet}</p>
        ) : null}
        <p className="text-xs text-text-muted">{r.reason}</p>
        <fieldset className="flex flex-wrap gap-3">
          <legend className="mb-1 font-semibold">Send to</legend>
          {companies.data?.data.map((c) => (
            <label key={c.id} className="flex items-center gap-1">
              <input
                type="checkbox"
                checked={chosen.includes(c.id)}
                onChange={(e) =>
                  setChosen(e.target.checked ? [...chosen, c.id] : chosen.filter((x) => x !== c.id))
                }
              />
              {c.name}
            </label>
          ))}
        </fieldset>
        {chosen.length === 1 ? (
          <label className="flex items-center gap-2">
            <input
              type="checkbox"
              checked={remember}
              onChange={(e) => setRemember(e.target.checked)}
            />
            Remember {r.conversation?.contact ?? 'them'} as this company’s client, so next time it
            goes straight there
          </label>
        ) : null}
        <FormMessage message={form.message ?? form.fieldErrors.company_ids} />
        <div className="flex gap-2">
          <Button
            disabled={chosen.length === 0}
            loading={form.busy}
            onClick={() => void send('sort')}
          >
            {chosen.length > 1 ? `Send to ${chosen.length} companies` : 'Send'}
          </Button>
          <Button variant="ghost" onClick={() => void send('dismiss')}>
            Not work
          </Button>
        </div>
      </div>
    </Card>
  );
}

function Sent({ request: r }: { request: RoutedRequest }) {
  return (
    <div className="flex flex-col gap-1 rounded-md border border-border bg-surface p-3 text-sm">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <span className="font-semibold">{r.conversation?.subject ?? 'Request'}</span>
        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold">
          {statusLabel[r.status]}
        </span>
      </div>
      <span className="text-xs text-text-muted">{r.reason}</span>
      <span className="flex flex-wrap gap-2">
        {r.jobs.map((j) => (
          <Link key={j.id} to={`/jobs/${j.id}`} className="underline">
            {j.reference} · {j.company}
          </Link>
        ))}
        {r.decided_by ? <span className="text-xs text-text-muted">by {r.decided_by}</span> : null}
      </span>
    </div>
  );
}

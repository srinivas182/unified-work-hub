import { useState } from 'react';
import { Flag } from 'lucide-react';
import { ModuleKpis } from '../components/ModuleKpis';
import type { ModuleInsights } from '../lib/insights';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { hq, type Customer } from './client';
import { useHqCan, useHqMe } from './hooks';

interface Quarantine {
  id: string;
  group_id: string;
  workspace: string | null;
  status: 'requested' | 'active' | 'released' | 'cancelled';
  reason: string;
  evidence: string;
  message: string;
  release_note: string | null;
  requested_by: string | null;
  requested_by_id: string;
  approved_by: string | null;
  released_by: string | null;
  requested_at: string;
  approved_at: string | null;
  released_at: string | null;
}

const label: Record<Quarantine['status'], string> = {
  requested: 'Waiting for a second person',
  active: 'In place',
  released: 'Lifted',
  cancelled: 'Withdrawn',
};

const field = 'rounded-md border border-border bg-surface p-2';

/**
 * Quarantines (Sprint 31C, ADR-0084): one person asks with the reason and
 * evidence, someone else approves, and it's lifted with a note. The
 * workspace stays readable; nothing can be changed or sent meanwhile.
 */
interface AbuseReport {
  id: string;
  group_id: string | null;
  workspace: string | null;
  reports_30_days: number;
  kind: 'phishing' | 'spam' | 'scam' | 'other';
  details: string | null;
  reporter_email: string | null;
  created_at: string;
}

export function QuarantinesPage() {
  const canAct = useHqCan('customers.pause');
  const me = useHqMe();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const list = useQuery({
    queryKey: ['hq-quarantines'],
    queryFn: () => hq<{ data: Quarantine[] }>('GET', 'quarantines'),
  });
  const [search, setSearch] = useState('');
  const customers = useQuery({
    queryKey: ['hq-customers-search', search],
    queryFn: () => hq<{ data: Customer[] }>('GET', `customers?q=${encodeURIComponent(search)}`),
    enabled: canAct && search.trim().length >= 2,
  });
  const [draft, setDraft] = useState({ group_id: '', reason: '', evidence: '', message: '' });
  const reports = useQuery({
    queryKey: ['hq-abuse-reports'],
    queryFn: () => hq<{ data: AbuseReport[] }>('GET', 'abuse-reports'),
  });
  async function closeReport(id: string, status: 'handled' | 'dismissed') {
    const ok = await form.run(() => hq('PATCH', `abuse-reports/${id}`, { status }));
    if (ok) await queryClient.invalidateQueries({ queryKey: ['hq-abuse-reports'] });
  }
  /** Starts a quarantine request from a report: the workspace and the evidence filled in. */
  function fromReport(r: AbuseReport) {
    setSearch(r.workspace ?? '');
    setDraft({
      group_id: r.group_id ?? '',
      reason: `People reported its emails as ${r.kind} (${r.reports_30_days} in 30 days).`,
      evidence: `Abuse report ${r.id} on ${new Date(r.created_at).toLocaleDateString('en-ZA')}: ${r.details ?? 'no details given'}`,
      message: '',
    });
    void closeReport(r.id, 'handled');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  const [notes, setNotes] = useState<Record<string, string>>({});
  const set = (data: { data: Quarantine[] }) => queryClient.setQueryData(['hq-quarantines'], data);

  async function ask() {
    const r = await form.run(() => hq<{ data: Quarantine[] }>('POST', 'quarantines', draft));
    if (r) {
      set(r);
      setDraft({ group_id: '', reason: '', evidence: '', message: '' });
    }
  }
  const act = async (id: string, what: 'approve' | 'cancel' | 'release') => {
    const r = await form.run(() =>
      hq<{ data: Quarantine[] }>(
        'POST',
        `quarantines/${id}/${what}`,
        what === 'release' ? { note: notes[id] ?? '' } : {},
      ),
    );
    if (r) set(r);
  };

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4">
      <div>
        <h1 className="text-2xl font-bold">Quarantines</h1>
        <p className="text-sm text-text-muted">
          A quarantined workspace is read-only: its people can sign in, look and download, messages
          keep arriving, but nothing can be changed or sent and automations wait. It needs a second
          person to approve. The owners get your message by email.
        </p>
      </div>
      <ModuleKpis
        module="hq-quarantines"
        load={async () => (await hq<{ data: ModuleInsights }>('GET', 'insights/quarantines')).data}
      />
      <FormMessage message={form.message} />
      <Card title={`Reports from the public (${reports.data?.data.length ?? 0})`}>
        <p className="mb-2 text-sm text-text-muted">
          From the “Report it” link in emails our customers send. Reports never quarantine anyone by
          themselves; you decide.
        </p>
        {(reports.data?.data ?? []).length === 0 ? (
          <p className="text-sm text-text-muted">Nothing waiting.</p>
        ) : (
          <ul className="divide-y divide-border text-sm">
            {(reports.data?.data ?? []).map((r) => (
              <li key={r.id} className="flex flex-wrap items-start gap-3 py-2">
                <Flag aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-danger" />
                <div className="min-w-48 flex-1">
                  <p className="font-semibold">
                    {r.workspace ?? 'Unknown sender (link not genuine)'}{' '}
                    <span className="rounded-full bg-danger/10 px-2 py-0.5 text-xs text-danger capitalize">
                      {r.kind}
                    </span>
                    {r.reports_30_days > 1 ? (
                      <span className="ml-1 text-xs text-text-muted">
                        {r.reports_30_days} reports in 30 days
                      </span>
                    ) : null}
                  </p>
                  {r.details ? <p className="text-text-muted">{r.details}</p> : null}
                  <p className="text-xs text-text-muted">
                    {new Date(r.created_at).toLocaleString('en-ZA')}
                    {r.reporter_email ? ` · from ${r.reporter_email}` : ''}
                  </p>
                </div>
                {canAct ? (
                  <div className="flex gap-2">
                    {r.group_id ? (
                      <Button type="button" variant="secondary" onClick={() => fromReport(r)}>
                        Ask to quarantine
                      </Button>
                    ) : null}
                    <Button
                      type="button"
                      variant="ghost"
                      onClick={() => void closeReport(r.id, 'dismissed')}
                    >
                      Dismiss
                    </Button>
                  </div>
                ) : null}
              </li>
            ))}
          </ul>
        )}
      </Card>
      {canAct ? (
        <Card title="Ask to quarantine a workspace">
          <div className="flex flex-col gap-2 text-sm">
            <input
              aria-label="Find the workspace"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Find the workspace by name"
              className={`min-h-10 ${field}`}
            />
            <div role="radiogroup" aria-label="Workspace" className="flex flex-wrap gap-1.5">
              {(customers.data?.data ?? []).slice(0, 8).map((c) => (
                <button
                  key={c.id}
                  type="button"
                  role="radio"
                  aria-checked={draft.group_id === c.id}
                  onClick={() => setDraft({ ...draft, group_id: c.id })}
                  className={`rounded-md border px-2 py-1 text-xs ${draft.group_id === c.id ? 'border-brand bg-brand text-brand-contrast' : 'border-border'}`}
                >
                  {c.name ?? c.slug}
                </button>
              ))}
            </div>
            <textarea
              aria-label="Why (for HQ)"
              rows={2}
              value={draft.reason}
              onChange={(e) => setDraft({ ...draft, reason: e.target.value })}
              placeholder="Why, for HQ: what's wrong and what could happen if we wait"
              className={field}
            />
            <textarea
              aria-label="Evidence"
              rows={2}
              value={draft.evidence}
              onChange={(e) => setDraft({ ...draft, evidence: e.target.value })}
              placeholder="What you saw: audit log times, ticket numbers, links"
              className={field}
            />
            <textarea
              aria-label="Message to the owners"
              rows={2}
              value={draft.message}
              onChange={(e) => setDraft({ ...draft, message: e.target.value })}
              placeholder="What the owners are told, in plain words"
              className={field}
            />
            <Button
              className="self-start"
              loading={form.busy}
              disabled={
                !draft.group_id ||
                draft.reason.length < 10 ||
                draft.evidence.length < 10 ||
                draft.message.length < 10
              }
              onClick={() => void ask()}
            >
              Ask for approval
            </Button>
          </div>
        </Card>
      ) : null}
      <Card title="All quarantines">
        <ul className="flex flex-col divide-y divide-border text-sm">
          {(list.data?.data ?? []).map((q) => (
            <li key={q.id} className="flex flex-col gap-1.5 py-3">
              <p className="flex flex-wrap items-center gap-2 font-semibold">
                {q.workspace ?? q.group_id}
                <span
                  className={`rounded-full px-2 text-xs font-normal ${q.status === 'active' ? 'bg-red-100 text-red-800' : q.status === 'requested' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700'}`}
                >
                  {label[q.status]}
                </span>
              </p>
              <p>
                <b>Why:</b> {q.reason}
              </p>
              <p className="whitespace-pre-wrap">
                <b>Evidence:</b> {q.evidence}
              </p>
              <p>
                <b>Owners told:</b> {q.message}
              </p>
              <p className="text-xs text-text-muted">
                Asked by {q.requested_by ?? 'someone'}{' '}
                {new Date(q.requested_at).toLocaleString('en-ZA')}
                {q.approved_by ? ` · approved by ${q.approved_by}` : ''}
                {q.released_by
                  ? ` · ${q.status === 'cancelled' ? 'withdrawn' : 'lifted'} by ${q.released_by}`
                  : ''}
                {q.release_note ? ` — “${q.release_note}”` : ''}
              </p>
              {canAct && q.status === 'requested' ? (
                <div className="flex gap-2">
                  {me.data?.data.id === q.requested_by_id ? (
                    <span className="self-center text-xs text-text-muted">
                      Someone else has to approve.
                    </span>
                  ) : (
                    <Button onClick={() => void act(q.id, 'approve')}>
                      Approve: make it read-only
                    </Button>
                  )}
                  <Button variant="ghost" onClick={() => void act(q.id, 'cancel')}>
                    Withdraw
                  </Button>
                </div>
              ) : null}
              {canAct && q.status === 'active' ? (
                <div className="flex flex-wrap gap-2">
                  <input
                    aria-label={`Note for lifting ${q.workspace ?? ''}`}
                    value={notes[q.id] ?? ''}
                    onChange={(e) => setNotes((n) => ({ ...n, [q.id]: e.target.value }))}
                    placeholder="What we found and why it's safe now"
                    className={`min-h-9 min-w-72 flex-1 ${field}`}
                  />
                  <Button
                    disabled={(notes[q.id] ?? '').length < 10}
                    onClick={() => void act(q.id, 'release')}
                  >
                    Lift the quarantine
                  </Button>
                </div>
              ) : null}
            </li>
          ))}
          {list.data?.data.length === 0 ? (
            <li className="py-2 text-text-muted">None yet.</li>
          ) : null}
        </ul>
      </Card>
    </div>
  );
}

import { useState } from 'react';
import { ModuleKpis } from '../components/ModuleKpis';
import type { ModuleInsights } from '../lib/insights';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Circle, ExternalLink } from 'lucide-react';
import { Button, Card } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { hq, type Customer } from './client';
import { useHqCan } from './hooks';

interface Compromise {
  id: string;
  title: string;
  status: 'open' | 'contained' | 'closed';
  what_happened: string;
  data_kinds: string;
  ours: boolean;
  people_estimate: number | null;
  what_to_do: string | null;
  workspaces: { id: string; name: string }[];
  found_at: string;
  customers_told: number;
  customers_told_at: string | null;
  regulator_ref: string | null;
  regulator_told_at: string | null;
  regulator_note: string | null;
  contained_at: string | null;
  closed_at: string | null;
  close_note: string | null;
  recorded_by: string;
  hours_open: number;
}

type List = { data: Compromise[] };
const field = 'rounded-md border border-border bg-surface p-2';
const ESERVICES = 'https://eservices.inforegulator.org.za/';
const when = (iso: string | null) =>
  iso
    ? new Date(iso).toLocaleString('en-ZA', {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
      })
    : '';
const empty = {
  title: '',
  found_at: '',
  what_happened: '',
  data_kinds: '',
  what_to_do: '',
  ours: false,
  people_estimate: '',
};

/**
 * Security compromises (Sprint 31D, ADR-0085): write it down, tell the
 * affected customers at once, tell the Regulator on eServices when the data is
 * ours, contain, close. Each one shows the steps left and how long it's been.
 */
export function SecurityCompromisesPage() {
  const canAct = useHqCan('customers.pause');
  const queryClient = useQueryClient();
  const form = useSubmit();
  const list = useQuery({
    queryKey: ['hq-compromises'],
    queryFn: () => hq<List>('GET', 'security-compromises'),
  });
  const [search, setSearch] = useState('');
  const customers = useQuery({
    queryKey: ['hq-customers-search', search],
    queryFn: () => hq<{ data: Customer[] }>('GET', `customers?q=${encodeURIComponent(search)}`),
    enabled: canAct && search.trim().length >= 2,
  });
  const [draft, setDraft] = useState(empty);
  const [picked, setPicked] = useState<Record<string, string>>({});
  const set = (data: List) => queryClient.setQueryData(['hq-compromises'], data);

  async function record() {
    const r = await form.run(() =>
      hq<List>('POST', 'security-compromises', {
        ...draft,
        found_at: draft.found_at ? new Date(draft.found_at).toISOString() : '',
        people_estimate: draft.people_estimate === '' ? null : Number(draft.people_estimate),
        group_ids: Object.keys(picked),
      }),
    );
    if (r) {
      set(r);
      setDraft(empty);
      setPicked({});
    }
  }

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4">
      <div>
        <h1 className="text-2xl font-bold">Security compromises</h1>
        <p className="text-sm text-text-muted">
          When someone may have reached personal information they shouldn’t have, write it down here
          first. POPIA says to tell the business whose data it is at once, and the Regulator and the
          people affected as soon as reasonably possible. The runbook is in
          docs/operations/security-compromise.md.
        </p>
      </div>
      <ModuleKpis
        module="hq-security-compromises"
        load={async () =>
          (await hq<{ data: ModuleInsights }>('GET', 'insights/security-compromises')).data
        }
      />
      <FormMessage message={form.message} />
      {(list.data?.data ?? []).map((c) => (
        <CompromiseCard key={c.id} c={c} canAct={canAct} onChange={set} />
      ))}
      {canAct ? (
        <Card title="Write down a new one">
          <div className="flex flex-col gap-2 text-sm">
            <input
              aria-label="Short title"
              value={draft.title}
              onChange={(e) => setDraft({ ...draft, title: e.target.value })}
              placeholder="Short title, like: backup bucket briefly public"
              className={`min-h-10 ${field}`}
            />
            <label className="flex items-center gap-2">
              <span className="w-40">When we found it</span>
              <input
                type="datetime-local"
                aria-label="When we found it"
                value={draft.found_at}
                onChange={(e) => setDraft({ ...draft, found_at: e.target.value })}
                className={`min-h-10 ${field}`}
              />
            </label>
            <textarea
              aria-label="What happened"
              rows={2}
              value={draft.what_happened}
              onChange={(e) => setDraft({ ...draft, what_happened: e.target.value })}
              placeholder="What happened, in words a business owner understands. This goes in their email."
              className={field}
            />
            <input
              aria-label="Information that may be affected"
              value={draft.data_kinds}
              onChange={(e) => setDraft({ ...draft, data_kinds: e.target.value })}
              placeholder="Information that may be affected, like: staff names and cell numbers"
              className={`min-h-10 ${field}`}
            />
            <textarea
              aria-label="What we suggest they do"
              rows={2}
              value={draft.what_to_do}
              onChange={(e) => setDraft({ ...draft, what_to_do: e.target.value })}
              placeholder="What we suggest they do (optional)"
              className={field}
            />
            <input
              aria-label="Find affected workspaces"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Find affected workspaces by name"
              className={`min-h-10 ${field}`}
            />
            <div role="group" aria-label="Affected workspaces" className="flex flex-wrap gap-1.5">
              {(customers.data?.data ?? []).slice(0, 10).map((w) => (
                <button
                  key={w.id}
                  type="button"
                  aria-pressed={w.id in picked}
                  onClick={() => {
                    const next = { ...picked };
                    if (w.id in next) delete next[w.id];
                    else next[w.id] = w.name ?? w.slug;
                    setPicked(next);
                  }}
                  className={`rounded-md border px-2 py-1 text-xs ${w.id in picked ? 'border-brand bg-brand text-brand-contrast' : 'border-border'}`}
                >
                  {w.name ?? w.slug}
                </button>
              ))}
            </div>
            <label className="flex items-center gap-2">
              <input
                type="checkbox"
                checked={draft.ours}
                onChange={(e) => setDraft({ ...draft, ours: e.target.checked })}
              />
              It includes our own customers’ account or billing details (we report it to the
              Regulator ourselves)
            </label>
            <Button
              className="self-start"
              loading={form.busy}
              disabled={
                draft.title.length < 5 ||
                !draft.found_at ||
                draft.what_happened.length < 10 ||
                draft.data_kinds.length < 3
              }
              onClick={() => void record()}
            >
              Write it down
            </Button>
          </div>
        </Card>
      ) : null}
    </div>
  );
}

function Step({ done, children }: { done: boolean; children: React.ReactNode }) {
  const Icon = done ? CheckCircle2 : Circle;
  return (
    <li className="flex items-start gap-2">
      <Icon
        aria-hidden
        className={`mt-0.5 h-4 w-4 shrink-0 ${done ? 'text-success' : 'text-text-muted'}`}
      />
      <span className={done ? '' : 'font-semibold'}>{children}</span>
      <span className="sr-only">{done ? '(done)' : '(to do)'}</span>
    </li>
  );
}

function CompromiseCard({
  c,
  canAct,
  onChange,
}: {
  c: Compromise;
  canAct: boolean;
  onChange: (l: List) => void;
}) {
  const form = useSubmit();
  const [ref, setRef] = useState('');
  const [why, setWhy] = useState('');
  const [note, setNote] = useState('');
  const act = async (path: string, body: object = {}) => {
    const r = await form.run(() => hq<List>('POST', `security-compromises/${c.id}/${path}`, body));
    if (r) onChange(r);
  };
  const regulatorDone = c.regulator_ref !== null || c.regulator_note !== null;
  const tone =
    c.status === 'closed'
      ? 'bg-slate-100 text-slate-700'
      : c.status === 'contained'
        ? 'bg-amber-100 text-amber-800'
        : 'bg-red-100 text-red-800';

  return (
    <Card>
      <div className="flex flex-col gap-2 text-sm">
        <div className="flex flex-wrap items-center gap-2">
          <h2 className="text-base font-semibold">{c.title}</h2>
          <span className={`rounded-full px-2 text-xs ${tone}`}>
            {c.status === 'open' ? 'Open' : c.status === 'contained' ? 'Contained' : 'Closed'}
          </span>
          <span className="text-xs text-text-muted">
            Found {when(c.found_at)} · {c.hours_open} hours{' '}
            {c.status === 'closed' ? 'to close' : 'so far'}
          </span>
        </div>
        <p>{c.what_happened}</p>
        <p className="text-text-muted">
          <b>May be affected:</b> {c.data_kinds}
          {c.people_estimate !== null ? ` · about ${c.people_estimate} people` : ''}
          {c.workspaces.length > 0 ? ` · ${c.workspaces.map((w) => w.name).join(', ')}` : ''}
        </p>
        <ol className="flex flex-col gap-1.5">
          <Step done>Written down by {c.recorded_by}</Step>
          <Step done={c.workspaces.length === 0 || c.customers_told_at !== null}>
            {c.workspaces.length === 0
              ? 'No customer workspaces affected'
              : c.customers_told_at
                ? `${c.customers_told} of ${c.workspaces.length} workspaces’ owners told, ${when(c.customers_told_at)}`
                : `Tell the owners of ${c.workspaces.length} workspace${c.workspaces.length === 1 ? '' : 's'}`}
          </Step>
          <Step done={regulatorDone}>
            {c.regulator_ref
              ? `Regulator told, reference ${c.regulator_ref}`
              : c.regulator_note
                ? `Regulator not told by us: ${c.regulator_note}`
                : c.ours
                  ? 'Report it to the Regulator on eServices, then enter the reference'
                  : 'Enter the Regulator’s reference, or why we don’t report it (usually the customer reports their own)'}
          </Step>
          <Step done={c.contained_at !== null}>
            {c.contained_at ? `Contained ${when(c.contained_at)}` : 'Contain it'}
          </Step>
          <Step done={c.closed_at !== null}>
            {c.closed_at
              ? `Closed ${when(c.closed_at)}: ${c.close_note ?? ''}`
              : 'Close it with what we changed'}
          </Step>
        </ol>
        {canAct && c.status !== 'closed' ? (
          <div className="flex flex-col gap-2 border-t border-border pt-3">
            {c.workspaces.length > 0 ? (
              <Button
                variant={c.customers_told_at ? 'ghost' : 'primary'}
                className="self-start"
                onClick={() => void act('tell-customers')}
              >
                {c.customers_told_at ? 'Tell the owners again' : 'Tell the owners now'}
              </Button>
            ) : null}
            {!regulatorDone ? (
              <div className="flex flex-col gap-2 rounded-md bg-slate-50 p-3">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="w-44 font-semibold">We reported it:</span>
                  <a
                    href={ESERVICES}
                    target="_blank"
                    rel="noreferrer"
                    className="inline-flex items-center gap-1 underline"
                  >
                    Open eServices <ExternalLink aria-hidden className="h-3.5 w-3.5" />
                  </a>
                  <input
                    aria-label="eServices reference"
                    value={ref}
                    onChange={(e) => setRef(e.target.value)}
                    placeholder="Reference"
                    className={`min-h-10 ${field}`}
                  />
                  <Button
                    variant="secondary"
                    disabled={!ref}
                    onClick={() => void act('regulator', { reference: ref })}
                  >
                    Save reference
                  </Button>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                  <span className="w-44 font-semibold">Or it’s not ours to report:</span>
                  <input
                    aria-label="Why we don't report it"
                    value={why}
                    onChange={(e) => setWhy(e.target.value)}
                    placeholder="Why, like: the customer reports their own data; we gave them the details"
                    className={`min-h-10 flex-1 ${field}`}
                  />
                  <Button
                    variant="secondary"
                    disabled={why.length < 10}
                    onClick={() => void act('regulator', { not_needed: why })}
                  >
                    Save reason
                  </Button>
                </div>
              </div>
            ) : null}
            <div className="flex flex-wrap items-center gap-2">
              {c.status === 'open' ? (
                <Button variant="secondary" onClick={() => void act('contain')}>
                  It’s contained
                </Button>
              ) : null}
              <input
                aria-label="What we changed"
                value={note}
                onChange={(e) => setNote(e.target.value)}
                placeholder="What we changed so it can’t happen again"
                className={`min-h-10 flex-1 ${field}`}
              />
              <Button
                variant="ghost"
                disabled={note.length < 10}
                onClick={() => void act('close', { note })}
              >
                Close
              </Button>
            </div>
            <FormMessage message={form.message} />
          </div>
        ) : null}
      </div>
    </Card>
  );
}

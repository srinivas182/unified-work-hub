import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link, useNavigate } from 'react-router';
import { AlarmClock, FileSignature, Paperclip, Plus, RefreshCw } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useMe } from '../../lib/api';
import { rand } from '../../lib/bookings';
import { moduleOn } from '../../lib/modules';
import { companiesWhere } from '../../lib/permissions';
import {
  kindLabel,
  niceDate,
  STARTERS,
  stateLine,
  useContracts,
  type ContractRow,
  type PartyKind,
} from '../../lib/contracts';
import { ContractDialog } from './ContractDialog';

type Filter = 'all' | 'decide' | PartyKind | 'ended';

const tone = {
  ok: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
  warn: 'bg-amber-50 text-amber-900 ring-amber-300',
  bad: 'bg-red-50 text-red-800 ring-red-300',
  muted: 'bg-surface-muted text-text-muted ring-border',
};

/** Every contract in one place (Sprint 43B): what's coming up for renewal, and the decision each needs. */
export function ContractsPage() {
  const me = useMe();
  const navigate = useNavigate();
  const companies = (me.data?.workspace?.companies ?? []).filter((c) =>
    moduleOn(me.data, 'contracts', c.id),
  );
  const [companyId, setCompanyId] = useState('');
  const company = companyId || companies[0]?.id || '';
  const manages = companiesWhere(me.data, 'contracts.contract.manage').includes(company);
  const list = useContracts(company);
  const [filter, setFilter] = useState<Filter>('all');
  const [adding, setAdding] = useState<false | 'blank' | number>(false);
  if (me.data && companies.length === 0)
    return (
      <EmptyState
        icon={FileSignature}
        title="Contracts are off"
        message="An owner can switch them on in Settings → Modules."
      />
    );
  const rows = list.data?.contracts ?? [];
  const s = list.data?.summary;
  const needs = (c: ContractRow) => c.state === 'decide' || c.state === 'overdue';
  const shown = rows.filter((c) =>
    filter === 'all'
      ? c.status !== 'ended'
      : filter === 'decide'
        ? needs(c)
        : filter === 'ended'
          ? c.status === 'ended'
          : c.party_kind === filter && c.status !== 'ended',
  );
  const count = (f: Filter) =>
    rows.filter((c) =>
      f === 'all'
        ? c.status !== 'ended'
        : f === 'decide'
          ? needs(c)
          : f === 'ended'
            ? c.status === 'ended'
            : c.party_kind === f && c.status !== 'ended',
    ).length;
  const filters: { key: Filter; label: string }[] = [
    { key: 'all', label: 'All' },
    { key: 'decide', label: 'Needs a decision' },
    { key: 'client', label: 'Clients' },
    { key: 'supplier', label: 'Suppliers' },
    { key: 'other', label: 'Other' },
    { key: 'ended', label: 'Ended' },
  ];

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-2xl font-semibold">Contracts</h1>
        {companies.length > 1 ? (
          <select
            aria-label="Company"
            value={company}
            onChange={(e) => setCompanyId(e.target.value)}
            className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
          >
            {companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        ) : null}
        {manages ? (
          <Button onClick={() => setAdding('blank')}>
            <Plus aria-hidden className="h-4 w-4" /> Add a contract
          </Button>
        ) : null}
      </header>
      {company ? (
        <ModuleKpis module="contracts" companyId={company} title="Trends" tiles={false} />
      ) : null}

      {s && rows.length > 0 ? (
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          <Tile label="Running" value={String(s.active)} />
          <Tile
            label="To decide in 90 days"
            value={String(s.decide_90)}
            warn={s.decide_90 > 0}
            onClick={() => setFilter('decide')}
          />
          <Tile
            label="Notice date passed"
            value={String(s.overdue)}
            bad={s.overdue > 0}
            onClick={() => setFilter('decide')}
          />
          <Tile label="Value a year" value={rand(s.yearly_minor) || 'R 0'} />
        </div>
      ) : null}

      {rows.length === 0 && list.isSuccess ? (
        <section className="flex flex-col items-center gap-4 rounded-lg border border-dashed border-border p-8 text-center">
          <FileSignature aria-hidden className="h-10 w-10 text-brand" />
          <div>
            <h2 className="text-lg font-semibold">Never miss a renewal again</h2>
            <p className="mx-auto max-w-md text-sm text-text-muted">
              Add your leases, subscriptions and client agreements. Before each notice date, the
              owner gets a job to decide, with reminders a week before and on the day.
            </p>
          </div>
          {manages ? (
            <div className="flex flex-wrap justify-center gap-2">
              {STARTERS.map((st, i) => (
                <Button key={st.title} variant="secondary" onClick={() => setAdding(i)}>
                  <Plus aria-hidden className="h-4 w-4" /> {st.title}
                </Button>
              ))}
            </div>
          ) : null}
        </section>
      ) : null}

      {rows.length > 0 ? (
        <>
          <div role="tablist" aria-label="Show" className="flex flex-wrap gap-2">
            {filters.map((f) => (
              <button
                key={f.key}
                type="button"
                role="tab"
                aria-selected={filter === f.key}
                onClick={() => setFilter(f.key)}
                className={`min-h-9 rounded-full border px-3 text-sm ${filter === f.key ? 'border-brand bg-brand font-semibold text-brand-contrast' : 'border-border bg-surface'}`}
              >
                {f.label} <span className="tabular-nums opacity-75">{count(f.key)}</span>
              </button>
            ))}
          </div>
          {shown.length === 0 ? (
            <p className="rounded-lg border border-dashed border-border p-6 text-center text-sm text-text-muted">
              {filter === 'decide' ? 'Nothing needs a decision right now.' : 'Nothing here.'}
            </p>
          ) : (
            <ul className="divide-y divide-border rounded-lg border border-border bg-surface">
              {shown.map((c) => {
                const line = stateLine(c);
                return (
                  <li key={c.id}>
                    <Link
                      to={`/contracts/${c.id}`}
                      className="flex flex-wrap items-center gap-x-4 gap-y-1 px-3 py-3 text-sm hover:bg-surface-muted"
                    >
                      <span className="min-w-[14rem] flex-1">
                        <span className="font-semibold">{c.title}</span>
                        {c.has_file ? (
                          <Paperclip
                            aria-label="Signed copy kept"
                            className="ml-1 inline h-3.5 w-3.5 text-text-muted"
                          />
                        ) : null}
                        <span className="block text-xs text-text-muted">
                          {kindLabel[c.party_kind]} · {c.party_name}
                          {c.ends_on ? ` · ends ${niceDate(c.ends_on)}` : ''}
                          {c.owner ? ` · ${c.owner}` : ''}
                        </span>
                      </span>
                      <span className="w-28 text-right tabular-nums text-text-muted">
                        {c.yearly_minor ? `${rand(c.yearly_minor)}/yr` : ''}
                      </span>
                      <span
                        className={`inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ${tone[line.tone]}`}
                      >
                        {c.renewal === 'auto' && c.status === 'active' ? (
                          <RefreshCw aria-hidden className="h-3.5 w-3.5" />
                        ) : line.tone === 'warn' || line.tone === 'bad' ? (
                          <AlarmClock aria-hidden className="h-3.5 w-3.5" />
                        ) : null}
                        {line.text}
                      </span>
                    </Link>
                  </li>
                );
              })}
            </ul>
          )}
        </>
      ) : null}

      {adding !== false ? (
        <ContractDialog
          companyId={company}
          starter={typeof adding === 'number' ? STARTERS[adding] : undefined}
          onClose={() => setAdding(false)}
          onSaved={(c) => {
            setAdding(false);
            void navigate(`/contracts/${c.id}`);
          }}
        />
      ) : null}
    </div>
  );
}

function Tile({
  label,
  value,
  warn,
  bad,
  onClick,
}: {
  label: string;
  value: string;
  warn?: boolean;
  bad?: boolean;
  onClick?: () => void;
}) {
  const cls = `flex flex-col items-start gap-1 rounded-lg border p-3 text-left ${bad ? 'border-red-300 bg-red-50' : warn ? 'border-amber-300 bg-amber-50' : 'border-border bg-surface'}`;
  const body = (
    <>
      <span className="text-xs text-text-muted">{label}</span>
      <span className="text-2xl font-semibold tabular-nums">{value}</span>
    </>
  );
  return onClick ? (
    <button type="button" onClick={onClick} className={`${cls} hover:ring-2 hover:ring-brand/30`}>
      {body}
    </button>
  ) : (
    <div className={cls}>{body}</div>
  );
}

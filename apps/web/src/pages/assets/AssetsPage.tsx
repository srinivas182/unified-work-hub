import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link, useNavigate } from 'react-router';
import { CalendarClock, Plus, QrCode, Search, TriangleAlert, Truck, Wrench } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useMe } from '../../lib/api';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { money } from '../../lib/quotes';
import {
  dueWords,
  kindWords,
  statusWords,
  useAssets,
  useMaintenance,
  useMoveVans,
  type AssetKind,
  type DueState,
} from '../../lib/assets';
import { AssetForm } from './AssetDialogs';
import { assetIcon } from './assetIcons';

const stateChip: Record<DueState, string> = {
  overdue: 'bg-red-100 text-red-900',
  due: 'bg-amber-100 text-amber-950',
  ok: 'bg-emerald-50 text-emerald-800',
};

/**
 * Equipment and vehicles (Sprint 41A, ADR-0115): what the company owns, who
 * has it, and what maintenance is coming up, overdue first.
 */
export function AssetsPage() {
  const me = useMe();
  const sees = [
    'assets.asset.view',
    'assets.fault.report',
    'assets.asset.manage',
    'assets.maintenance.manage',
  ].flatMap((p) => companiesWhere(me.data, p));
  const companies = memberCompanies(me.data).filter((c) => sees.includes(c.id));
  const [companyId, setCompanyId] = useState<string>();
  const company = companyId ?? companies[0]?.id;
  const manages = company
    ? companiesWhere(me.data, 'assets.asset.manage').includes(company)
    : false;
  const [view, setView] = useState<'all' | AssetKind | 'maintenance'>('all');
  const [search, setSearch] = useState('');
  const list = useAssets(company, {
    q: search.trim() || undefined,
    kind: view === 'all' || view === 'maintenance' ? undefined : view,
  });
  const plans = useMaintenance(view === 'maintenance' ? company : undefined);
  const [adding, setAdding] = useState(false);
  const navigate = useNavigate();
  const moveVans = useMoveVans();

  if (me.data && companies.length === 0)
    return (
      <EmptyState
        icon={Wrench}
        title="No equipment to see here"
        message="Ask an admin to let you see equipment and vehicles."
      />
    );

  const s = list.data?.summary;
  const empty = s !== undefined && s.assets === 0 && !search && view === 'all';

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-2xl font-semibold">Equipment and vehicles</h1>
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
        {company && !empty ? (
          <a
            href={`/api/v1/assets/labels?${new URLSearchParams({ company_id: company }).toString()}`}
            className="inline-flex min-h-11 items-center gap-2 rounded-md border border-border bg-surface px-4 text-sm font-semibold"
          >
            <QrCode aria-hidden className="h-4 w-4" /> Print labels
          </a>
        ) : null}
        {manages ? (
          <Button onClick={() => setAdding(true)}>
            <Plus aria-hidden className="h-4 w-4" /> Add
          </Button>
        ) : null}
      </header>
      {company ? <ModuleKpis module="assets" companyId={company} /> : null}

      {manages && company && (s?.vans_to_move ?? 0) > 0 ? (
        <section className="flex flex-wrap items-center gap-3 rounded-lg border border-brand/30 bg-brand/5 p-4">
          <Truck aria-hidden className="h-5 w-5 text-brand" />
          <p className="min-w-[14rem] flex-1 text-sm">
            <span className="font-semibold">
              {s?.vans_to_move === 1
                ? 'You have 1 delivery van in Delivery.'
                : `You have ${s?.vans_to_move} delivery vans in Delivery.`}
            </span>{' '}
            Bring {s?.vans_to_move === 1 ? 'it' : 'them'} here to keep services, papers and trips in
            one place. The driver, licence disc and service date come along.
          </p>
          <Button disabled={moveVans.isPending} onClick={() => moveVans.mutate(company)}>
            {moveVans.isPending ? 'Bringing them over…' : 'Bring them over'}
          </Button>
        </section>
      ) : null}
      {moveVans.data && moveVans.data.moved > 0 ? (
        <p role="status" className="text-sm text-emerald-700">
          {moveVans.data.moved === 1 ? '1 van is' : `${moveVans.data.moved} vans are`} now here,
          with
          {moveVans.data.moved === 1 ? ' its' : ' their'} reminders.
        </p>
      ) : null}

      {empty ? (
        <section className="flex flex-col items-start gap-3 rounded-lg border border-border bg-surface p-6">
          <h2 className="text-lg font-semibold">Look after what you own</h2>
          <p className="max-w-xl text-sm text-text-muted">
            Add your generator, bakkies, laptops or tools. Give each a maintenance plan (every 6
            months, or every 15 000 km) and the job is made for you when it comes due.
          </p>
          {manages ? (
            <Button onClick={() => setAdding(true)}>Add the first one</Button>
          ) : (
            <p className="text-sm text-text-muted">Ask an admin to add equipment.</p>
          )}
        </section>
      ) : (
        <>
          <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <Tile
              label="Equipment and vehicles"
              value={s ? String(s.assets) : '…'}
              note={s ? `Bought for ${money(s.value_minor)}` : undefined}
            />
            <Tile
              label="Overdue"
              value={s ? String(s.overdue) : '…'}
              tone={(s?.overdue ?? 0) > 0 ? 'bad' : undefined}
              action={
                (s?.overdue ?? 0) > 0 ? ['See them', () => setView('maintenance')] : undefined
              }
            />
            <Tile
              label="Coming due"
              value={s ? String(s.due) : '…'}
              tone={(s?.due ?? 0) > 0 ? 'warn' : undefined}
              note="Maintenance and papers; jobs are made for these"
            />
            <Tile label="In for repair" value={s ? String(s.in_repair) : '…'} />
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <div
              role="tablist"
              aria-label="Show"
              className="flex flex-wrap rounded-full border border-border bg-surface p-0.5"
            >
              {(['all', 'equipment', 'vehicle', 'tool', 'it', 'maintenance'] as const).map((v) => (
                <button
                  key={v}
                  type="button"
                  role="tab"
                  aria-selected={view === v}
                  onClick={() => setView(v)}
                  className={`min-h-9 rounded-full px-3 text-sm ${view === v ? 'bg-brand font-semibold text-brand-contrast' : ''}`}
                >
                  {v === 'all'
                    ? 'All'
                    : v === 'maintenance'
                      ? 'Maintenance'
                      : v === 'vehicle'
                        ? 'Vehicles'
                        : v === 'tool'
                          ? 'Tools'
                          : kindWords[v]}
                </button>
              ))}
            </div>
            {view !== 'maintenance' ? (
              <label className="flex min-h-10 flex-1 items-center gap-2 rounded-md border border-border bg-surface px-3 text-sm sm:max-w-xs">
                <Search aria-hidden className="h-4 w-4 text-text-muted" />
                <span className="sr-only">Search</span>
                <input
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Name, tag, registration or serial"
                  className="min-h-9 flex-1 bg-transparent outline-none"
                />
              </label>
            ) : null}
          </div>

          {view === 'maintenance' ? (
            <section className="flex flex-col gap-2">
              {(plans.data ?? []).length === 0 ? (
                <p className="rounded-lg border border-dashed border-border p-6 text-center text-sm text-text-muted">
                  No maintenance plans yet. Open an asset to plan its maintenance.
                </p>
              ) : (
                <ol className="divide-y divide-border rounded-lg border border-border">
                  {(plans.data ?? []).map((p) => {
                    const Icon = assetIcon[p.asset.kind];
                    return (
                      <li
                        key={p.id}
                        className="flex flex-wrap items-center gap-3 px-3 py-2.5 text-sm"
                      >
                        <Icon aria-hidden className="h-4 w-4 text-text-muted" />
                        <span className="min-w-[12rem] flex-1">
                          <Link
                            to={`/assets/${p.asset.id}`}
                            className="font-medium hover:underline"
                          >
                            {p.asset.name}
                          </Link>{' '}
                          <span className="text-text-muted">· {p.asset.tag}</span>
                          <span className="block text-xs text-text-muted">
                            {dueWords(p, p.meter_unit)}
                          </span>
                        </span>
                        {p.job_id ? (
                          <Link
                            to={`/jobs/${p.job_id}`}
                            className="text-xs font-semibold text-brand hover:underline"
                          >
                            Job open
                          </Link>
                        ) : null}
                        <span
                          className={`rounded-full px-2 py-0.5 text-xs font-semibold ${stateChip[p.state]}`}
                        >
                          {p.state === 'overdue'
                            ? 'Overdue'
                            : p.state === 'due'
                              ? 'Coming due'
                              : 'On track'}
                        </span>
                      </li>
                    );
                  })}
                </ol>
              )}
            </section>
          ) : (
            <div className="overflow-hidden rounded-lg border border-border">
              <table className="w-full text-sm">
                <thead className="bg-surface text-left text-xs text-text-muted">
                  <tr>
                    <th className="px-3 py-2 font-semibold">What</th>
                    <th className="hidden px-3 py-2 font-semibold md:table-cell">Who has it</th>
                    <th className="px-3 py-2 font-semibold">Next maintenance</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {(list.data?.data ?? []).map((a) => {
                    const Icon = assetIcon[a.kind];
                    return (
                      <tr
                        key={a.id}
                        className="cursor-pointer hover:bg-surface"
                        onClick={() => navigate(`/assets/${a.id}`)}
                      >
                        <td className="px-3 py-2.5">
                          <span className="flex items-center gap-2">
                            <Icon aria-hidden className="h-4 w-4 text-text-muted" />
                            <Link
                              to={`/assets/${a.id}`}
                              className="font-medium hover:underline"
                              onClick={(e) => e.stopPropagation()}
                            >
                              {a.name}
                            </Link>
                            {a.status !== 'in_use' ? (
                              <span className="rounded-full bg-surface px-2 text-xs text-text-muted ring-1 ring-border">
                                {statusWords[a.status]}
                              </span>
                            ) : null}
                          </span>
                          <span className="text-xs text-text-muted">
                            {a.tag}
                            {a.make || a.model
                              ? ` · ${[a.make, a.model].filter(Boolean).join(' ')}`
                              : ''}
                          </span>
                        </td>
                        <td className="hidden px-3 py-2.5 md:table-cell">
                          {a.holder ?? <span className="text-text-muted">{a.location ?? '—'}</span>}
                        </td>
                        <td className="px-3 py-2.5">
                          {a.next ? (
                            <span className="flex flex-wrap items-center gap-2">
                              <span
                                className={`rounded-full px-2 py-0.5 text-xs font-semibold ${stateChip[a.maintenance ?? 'ok']}`}
                              >
                                {a.maintenance === 'overdue' ? (
                                  <TriangleAlert aria-hidden className="mr-1 inline h-3 w-3" />
                                ) : (
                                  <CalendarClock aria-hidden className="mr-1 inline h-3 w-3" />
                                )}
                                {dueWords(a.next, a.meter_unit)}
                              </span>
                            </span>
                          ) : (
                            <span className="text-xs text-text-muted">No plan</span>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
              {(list.data?.data ?? []).length === 0 ? (
                <p className="p-6 text-center text-sm text-text-muted">Nothing matches.</p>
              ) : null}
            </div>
          )}
        </>
      )}
      {company && adding ? (
        <AssetForm
          companyId={company}
          onClose={() => setAdding(false)}
          onSaved={(id) => navigate(`/assets/${id}`)}
        />
      ) : null}
    </div>
  );
}

function Tile({
  label,
  value,
  note,
  tone,
  action,
}: {
  label: string;
  value: string;
  note?: string;
  tone?: 'warn' | 'bad';
  action?: [string, () => void];
}) {
  return (
    <section
      className={`flex flex-col gap-1 rounded-lg border p-3 sm:p-4 ${tone === 'bad' ? 'border-red-200 bg-red-50' : tone === 'warn' ? 'border-amber-300 bg-amber-50' : 'border-border bg-surface'}`}
    >
      <p className="text-sm text-text-muted">{label}</p>
      <p className="text-xl font-semibold tabular-nums sm:text-2xl">{value}</p>
      {note ? <p className="hidden text-xs text-text-muted sm:block">{note}</p> : null}
      {action ? (
        <button
          type="button"
          onClick={action[1]}
          className="self-start text-sm font-semibold text-brand hover:underline"
        >
          {action[0]}
        </button>
      ) : null}
    </section>
  );
}

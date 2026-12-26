import { useState } from 'react';
import { ModuleKpis } from '../components/ModuleKpis';
import type { ModuleInsights } from '../lib/insights';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Circle, Loader2, Server, XCircle, type LucideIcon } from 'lucide-react';
import { Button, Card } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { useDebounced } from '../lib/useDebounced';
import { hq, type Customer } from './client';
import { useHqCan } from './hooks';
import { SafeguardsPanel } from './SafeguardsPanel';

type StepStatus = 'waiting' | 'running' | 'done' | 'failed';

interface CellRow {
  id: string;
  key: string;
  region: string;
  kind: 'shared' | 'enterprise';
  size: string | null;
  status: 'provisioning' | 'active' | 'failed' | 'draining' | 'closed';
  accepts_new_groups: boolean;
  dedicated_group_id: string | null;
  customers: number;
  steps: { step: string; status: StepStatus; detail: string | null; at: string | null }[];
  progress: number;
  full_percent: number | null;
  safeguards_complete: boolean;
  in_country: boolean;
  requested_by: string | null;
  created_at: string | null;
  ready_at: string | null;
}

interface Size {
  key: string;
  name: string;
  for: string;
  nodes: string;
  database: string;
}

interface Capacity {
  capacity: number;
  open: number;
  room: number;
  fullest_open_percent: number;
  warn: boolean;
}

interface CellsResponse {
  data: CellRow[];
  capacity: Capacity;
  regions: Record<string, string>;
  sizes: Size[];
}

interface Started {
  cell: CellRow;
  started: boolean;
  message: string;
}

const stepWords: Record<string, string> = {
  infrastructure: 'Servers, database and storage',
  secrets: 'Keys and passwords',
  deploy: 'The app',
  migrate: 'Database tables',
  health: 'Address and health check',
};
const stepLook: Record<StepStatus, { icon: LucideIcon; tone: string }> = {
  waiting: { icon: Circle, tone: 'text-text-muted' },
  running: { icon: Loader2, tone: 'text-sky-600 animate-spin' },
  done: { icon: CheckCircle2, tone: 'text-emerald-600' },
  failed: { icon: XCircle, tone: 'text-red-600' },
};
const statusWords: Record<CellRow['status'], [string, string]> = {
  provisioning: ['Being built', 'bg-sky-100 text-sky-900'],
  active: ['Live', 'bg-emerald-100 text-emerald-900'],
  failed: ['Build failed', 'bg-red-100 text-red-900'],
  draining: ['Moving customers out', 'bg-amber-100 text-amber-900'],
  closed: ['Closed', 'bg-slate-100 text-slate-700'],
};

/**
 * HQ → Cells (Sprint 47A, ADR-0133): every cell and how full it is, and an
 * enterprise cell for one customer in one step. The build runs by itself and
 * this page shows each step as it finishes.
 */
export function CellsPage() {
  const canManage = useHqCan('cells.manage');
  const [adding, setAdding] = useState(false);
  const list = useQuery({
    queryKey: ['hq-cells'],
    queryFn: () => hq<CellsResponse>('GET', 'cells'),
    // While a cell is being built, check every 15 seconds.
    refetchInterval: (q) =>
      q.state.data?.data.some((c) => c.status === 'provisioning') ? 15_000 : false,
  });
  const cells = list.data?.data ?? [];

  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold">Cells</h1>
          <p className="max-w-2xl text-sm text-text-muted">
            Each cell is a full copy of Unified Work Hub with its own servers and database. Most
            customers share a cell; an enterprise customer can have one of their own.
          </p>
        </div>
        {canManage ? (
          <Button onClick={() => setAdding((v) => !v)}>
            <Server aria-hidden className="h-4 w-4" /> New cell
          </Button>
        ) : null}
      </div>
      <ModuleKpis
        module="hq-cells"
        load={async () => (await hq<{ data: ModuleInsights }>('GET', 'insights/cells')).data}
      />
      {list.data?.capacity ? (
        <CapacityBar
          capacity={list.data.capacity}
          onBuild={canManage ? () => setAdding(true) : undefined}
        />
      ) : null}
      {adding && list.data ? (
        <NewCell
          regions={list.data.regions}
          sizes={list.data.sizes}
          onDone={() => setAdding(false)}
        />
      ) : null}
      <ul className="flex flex-col gap-3">
        {cells.map((c) => (
          <CellCard key={c.id} cell={c} canManage={canManage} regions={list.data?.regions ?? {}} />
        ))}
      </ul>
    </div>
  );
}

function CellCard({
  cell,
  canManage,
  regions,
}: {
  cell: CellRow;
  canManage: boolean;
  regions: Record<string, string>;
}) {
  const queryClient = useQueryClient();
  const retry = useSubmit();
  const [note, setNote] = useState<string>();
  const [label, tone] = statusWords[cell.status];
  const building = cell.status === 'provisioning' || cell.status === 'failed';

  async function again() {
    const ok = await retry.run(async () => {
      const r = await hq<{ data: Started }>('POST', `cells/${cell.id}/retry`);
      setNote(r.data.message);
      return true;
    });
    if (ok) await queryClient.invalidateQueries({ queryKey: ['hq-cells'] });
  }

  return (
    <li
      aria-label={`Cell ${cell.key}`}
      className="rounded-lg border border-border bg-surface p-4 text-sm"
    >
      <div className="flex flex-wrap items-center gap-2">
        <span className="font-mono font-semibold">{cell.key}</span>
        <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${tone}`}>{label}</span>
        <span className="text-text-muted">
          {cell.kind === 'enterprise' ? 'Enterprise, one customer' : 'Shared'}
          {cell.size ? ` · ${cell.size}` : ''} ·{' '}
          {regions[cell.region]?.split(' (')[0] ?? cell.region}
        </span>
        <span className="ml-auto text-text-muted">
          {cell.customers.toLocaleString('en-ZA')} {cell.customers === 1 ? 'customer' : 'customers'}
          {cell.kind === 'shared'
            ? cell.accepts_new_groups
              ? ' · takes new sign-ups'
              : ' · closed to new sign-ups'
            : ''}
        </span>
      </div>
      {cell.kind === 'shared' && cell.status === 'active' && cell.full_percent !== null ? (
        <div className="mt-2 flex items-center gap-2 text-xs text-text-muted">
          <div
            role="meter"
            aria-label={`${cell.key} is ${cell.full_percent}% full`}
            aria-valuenow={cell.full_percent}
            aria-valuemin={0}
            aria-valuemax={100}
            className="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"
          >
            <div
              className={`h-full ${cell.full_percent >= 90 ? 'bg-red-500' : cell.full_percent >= 75 ? 'bg-amber-500' : 'bg-emerald-500'}`}
              style={{ width: `${cell.full_percent}%` }}
            />
          </div>
          {cell.full_percent}% full
        </div>
      ) : null}
      {cell.status === 'active' ? (
        <SafeguardsPanel
          cellId={cell.id}
          complete={cell.safeguards_complete}
          canManage={canManage}
        />
      ) : null}
      {building ? (
        <div className="mt-3 flex flex-col gap-2">
          <div
            role="progressbar"
            aria-label={`Building ${cell.key}`}
            aria-valuenow={cell.progress}
            aria-valuemin={0}
            aria-valuemax={100}
            className="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"
          >
            <div
              className={`h-full ${cell.status === 'failed' ? 'bg-red-500' : 'bg-brand'}`}
              style={{ width: `${Math.max(cell.progress, 4)}%` }}
            />
          </div>
          <ol className="grid gap-1 sm:grid-cols-5">
            {cell.steps.map((s) => {
              const look = stepLook[s.status];
              const Icon = look.icon;
              return (
                <li key={s.step} className="flex items-start gap-1.5">
                  <Icon aria-hidden className={`mt-0.5 h-4 w-4 shrink-0 ${look.tone}`} />
                  <span>
                    {stepWords[s.step] ?? s.step}
                    <span className="sr-only">: {s.status}</span>
                    {s.detail ? (
                      <span className="block text-xs text-text-muted">{s.detail}</span>
                    ) : null}
                  </span>
                </li>
              );
            })}
          </ol>
          {note ? <p role="status">{note}</p> : null}
          <FormMessage message={retry.message} />
          {canManage && (cell.status === 'failed' || cell.progress === 0) ? (
            <Button
              variant="secondary"
              className="self-start"
              loading={retry.busy}
              onClick={() => void again()}
            >
              Start again
            </Button>
          ) : null}
        </div>
      ) : null}
    </li>
  );
}

function NewCell({
  regions,
  sizes,
  onDone,
}: {
  regions: Record<string, string>;
  sizes: Size[];
  onDone: () => void;
}) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [search, setSearch] = useState('');
  const [customer, setCustomer] = useState<Customer>();
  const [region, setRegion] = useState(Object.keys(regions)[0] ?? '');
  const [size, setSize] = useState('small');
  const [moveIn, setMoveIn] = useState(true);
  const [result, setResult] = useState<string>();
  const q = useDebounced(search.trim(), 300);
  const found = useQuery({
    queryKey: ['hq-customers-search', q],
    queryFn: () => hq<{ data: Customer[] }>('GET', `customers?q=${encodeURIComponent(q)}`),
    enabled: q.length >= 2 && customer === undefined,
  });

  async function build() {
    const ok = await form.run(async () => {
      const r = await hq<{ data: Started }>('POST', 'cells', {
        group_id: customer?.id ?? null,
        region,
        size,
        move_when_ready: customer !== undefined && moveIn,
      });
      setResult(r.data.message);
      return true;
    });
    if (ok) await queryClient.invalidateQueries({ queryKey: ['hq-cells'] });
  }

  return (
    <Card title="New cell">
      {result ? (
        <div className="flex flex-col gap-2 text-sm">
          <p role="status">{result}</p>
          <Button variant="secondary" className="self-start" onClick={onDone}>
            Done
          </Button>
        </div>
      ) : (
        <div className="flex flex-col gap-3 text-sm">
          <label className="flex flex-col gap-1">
            For one customer?{' '}
            <span className="text-xs text-text-muted">
              Leave empty for another shared cell, for more room.
            </span>
            {customer ? (
              <span className="flex items-center gap-2">
                <span className="font-semibold">{customer.name ?? customer.slug}</span>
                <span className="text-text-muted">now in {customer.cell}</span>
                <button
                  type="button"
                  className="text-brand underline"
                  onClick={() => setCustomer(undefined)}
                >
                  Change
                </button>
              </span>
            ) : (
              <input
                className="min-h-10 rounded-md border border-border bg-surface px-2"
                placeholder="Type a customer’s name"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
              />
            )}
          </label>
          {!customer && (found.data?.data ?? []).length > 0 ? (
            <ul className="flex flex-col divide-y divide-border rounded-md border border-border">
              {(found.data?.data ?? []).slice(0, 6).map((c) => (
                <li key={c.id}>
                  <button
                    type="button"
                    className="w-full px-3 py-2 text-left hover:bg-slate-50 dark:hover:bg-slate-800"
                    onClick={() => setCustomer(c)}
                  >
                    {c.name ?? c.slug} <span className="text-text-muted">· {c.cell}</span>
                  </button>
                </li>
              ))}
            </ul>
          ) : null}
          <label className="flex flex-col gap-1">
            Where
            <select
              className="min-h-10 rounded-md border border-border bg-surface px-2"
              value={region}
              onChange={(e) => setRegion(e.target.value)}
            >
              {Object.entries(regions).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
          </label>
          <fieldset className="flex flex-col gap-1">
            <legend className="mb-1">Size</legend>
            <div className="grid gap-2 sm:grid-cols-3">
              {sizes.map((s) => (
                <label
                  key={s.key}
                  className={`flex cursor-pointer flex-col gap-0.5 rounded-lg border p-3 ${size === s.key ? 'border-brand ring-2 ring-brand' : 'border-border'}`}
                >
                  <span className="flex items-center gap-2 font-semibold">
                    <input
                      type="radio"
                      name="size"
                      value={s.key}
                      checked={size === s.key}
                      onChange={() => setSize(s.key)}
                    />
                    {s.name}
                  </span>
                  <span>{s.for}</span>
                  <span className="text-xs text-text-muted">{s.nodes}</span>
                  <span className="text-xs text-text-muted">Database: {s.database}</span>
                </label>
              ))}
            </div>
          </fieldset>
          <p className="text-text-muted">
            We build it, check it’s healthy and put it live; this page shows each step as it
            finishes. Nobody needs to run anything.
          </p>
          {customer ? (
            <label className="flex items-start gap-2">
              <input
                type="checkbox"
                className="mt-0.5 h-4 w-4"
                checked={moveIn}
                onChange={(e) => setMoveIn(e.target.checked)}
              />
              <span>
                Move {customer.name ?? customer.slug} in as soon as it’s ready.{' '}
                <span className="text-text-muted">
                  Changes pause while it moves. Untick to move it yourself later from their page.
                </span>
              </span>
            </label>
          ) : null}
          <FormMessage message={form.message} />
          <Button className="self-start" loading={form.busy} onClick={() => void build()}>
            Build the cell
          </Button>
        </div>
      )}
    </Card>
  );
}

/** How much room the open shared cells have (Sprint 47A-3): sign-ups go where there's most. */
function CapacityBar({ capacity, onBuild }: { capacity: Capacity; onBuild?: () => void }) {
  return (
    <section
      aria-label="Room for new customers"
      className={`flex flex-wrap items-center gap-3 rounded-lg p-3 text-sm ${capacity.warn ? 'bg-amber-50 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100' : 'bg-surface text-text'} border border-border`}
    >
      <span className="font-semibold">
        {capacity.warn
          ? capacity.open === 0
            ? 'No shared cell takes new sign-ups.'
            : 'Shared cells are nearly full.'
          : `Room for ${capacity.room.toLocaleString('en-ZA')} more customers.`}
      </span>
      <span className="text-text-muted">
        {capacity.open} open shared {capacity.open === 1 ? 'cell' : 'cells'} · each holds{' '}
        {capacity.capacity.toLocaleString('en-ZA')} · closes to sign-ups at 90% · new sign-ups go to
        the cell with most room
      </span>
      {capacity.warn && onBuild ? (
        <Button className="ml-auto" onClick={onBuild}>
          Build another shared cell
        </Button>
      ) : null}
    </section>
  );
}

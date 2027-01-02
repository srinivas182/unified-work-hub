import { useState } from 'react';
import { SummaryStrip } from '../../components/SummaryStrip';
import { Link, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Gauge, Pencil, Plus, QrCode, Route, TriangleAlert } from 'lucide-react';
import { Button } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { money, sendJson } from '../../lib/quotes';
import {
  dueWords,
  eventWords,
  kindWords,
  meter,
  statusWords,
  useAsset,
  type AssetStatus,
  type Plan,
} from '../../lib/assets';
import { FormMessage } from '../auth/AuthLayout';
import { AssetForm, DoneForm, LogForm, PlanForm, ReadingForm, TripForm } from './AssetDialogs';
import { LogbookDownload, PapersCard, TripsSection } from './VehicleSections';
import { assetIcon } from './assetIcons';
import { LoadError, Loading } from '../../components/PageState';

const tone = {
  overdue: 'border-red-200 bg-red-50',
  due: 'border-amber-300 bg-amber-50',
  ok: 'border-border bg-surface',
} as const;

/** One asset (Sprint 41A): its maintenance plans with where each stands, readings, faults and everything that happened. */
export function AssetPage() {
  const { id } = useParams();
  const q = useAsset(id);
  const me = useMe();
  const [open, setOpen] = useState<
    null | 'edit' | 'plan' | 'reading' | 'fault' | 'repair' | 'inspection' | 'trip'
  >(null);
  const [planFor, setPlanFor] = useState<Plan>();
  const [doneFor, setDoneFor] = useState<Plan>();
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  const a = q.data;
  if (!a)
    return q.error ? (
      <LoadError
        error={q.error}
        onRetry={() => q.refetch()}
        notFound="That asset isn’t there, or you can’t see it."
      />
    ) : (
      <Loading />
    );
  const Icon = assetIcon[a.kind];
  const isVehicle = a.kind === 'vehicle' && a.meter_unit === 'km';

  async function setStatus(status: AssetStatus) {
    const r = await submit.run(() => sendJson('PATCH', `assets/${a!.id}`, { status }));
    if (r) void queryClient.invalidateQueries({ queryKey: ['assets'] });
  }
  async function makeJob(p: Plan) {
    const r = await submit.run(() => sendJson('POST', `asset-plans/${p.id}/job`));
    if (r) void queryClient.invalidateQueries({ queryKey: ['assets'] });
  }

  return (
    <div className="flex flex-col gap-4">
      <Link
        to="/assets"
        className="flex items-center gap-1 text-sm text-text-muted hover:underline"
      >
        <ArrowLeft aria-hidden className="h-4 w-4" /> Equipment and vehicles
      </Link>
      <header className="flex flex-wrap items-start gap-3">
        <span className="grid h-12 w-12 place-items-center rounded-full bg-brand/10 text-brand">
          <Icon aria-hidden className="h-6 w-6" />
        </span>
        <div className="min-w-0 flex-1 sm:min-w-[22rem]">
          <h1 className="text-2xl font-semibold">{a.name}</h1>
          <p className="text-sm text-text-muted">
            {a.tag} · {kindWords[a.kind]}
            {a.make || a.model ? ` · ${[a.make, a.model].filter(Boolean).join(' ')}` : ''}
            {a.registration ? ` · ${a.registration}` : ''}
            {a.year ? ` · ${a.year}` : ''}
            {a.serial ? ` · serial ${a.serial}` : ''}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {a.can_manage ? (
            <select
              aria-label="Status"
              value={a.status}
              onChange={(e) => void setStatus(e.target.value as AssetStatus)}
              className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
            >
              {(Object.keys(statusWords) as AssetStatus[]).map((s) => (
                <option key={s} value={s}>
                  {statusWords[s]}
                </option>
              ))}
            </select>
          ) : (
            <span className="rounded-full bg-surface px-3 py-1 text-sm ring-1 ring-border">
              {statusWords[a.status]}
            </span>
          )}
          {isVehicle && a.can_report ? (
            <Button onClick={() => setOpen('trip')}>
              <Route aria-hidden className="h-4 w-4" /> Log a trip
            </Button>
          ) : null}
          {a.meter_unit && a.can_report ? (
            <Button variant="secondary" onClick={() => setOpen('reading')}>
              <Gauge aria-hidden className="h-4 w-4" /> Reading
            </Button>
          ) : null}
          {a.can_report ? (
            <Button variant="secondary" onClick={() => setOpen('fault')}>
              <TriangleAlert aria-hidden className="h-4 w-4" /> Report a fault
            </Button>
          ) : null}
          <a
            href={`/api/v1/assets/labels?${new URLSearchParams({ company_id: a.company_id, 'ids[]': a.id }).toString()}`}
            className="inline-flex min-h-11 items-center gap-2 rounded-md border border-border bg-surface px-4 text-sm font-semibold"
          >
            <QrCode aria-hidden className="h-4 w-4" /> Label
          </a>
          {a.can_manage ? (
            <Button variant="secondary" onClick={() => setOpen('edit')}>
              <Pencil aria-hidden className="h-4 w-4" /> Change
            </Button>
          ) : null}
        </div>
      </header>
      <SummaryStrip subject="asset" id={id} />
      <FormMessage message={submit.message} />

      <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <Fact
          label="Who has it"
          value={a.holder ?? 'Nobody in particular'}
          note={a.location ?? undefined}
        />
        <Fact
          label={
            a.meter_unit === 'km' ? 'Odometer' : a.meter_unit === 'hours' ? 'Hour meter' : 'Meter'
          }
          value={a.meter_reading !== null ? meter(a.meter_reading, a.meter_unit) : '—'}
          note={
            a.meter_read_at
              ? `Read ${new Date(a.meter_read_at).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })}`
              : undefined
          }
        />
        <Fact
          label="Bought"
          value={a.cost_minor !== null ? money(a.cost_minor) : '—'}
          note={
            a.bought_on
              ? `On ${new Date(a.bought_on).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short', year: 'numeric' })}`
              : undefined
          }
        />
        <Fact
          label="Warranty"
          value={
            a.warranty_until
              ? a.warranty_until < today
                ? 'Ended'
                : `Until ${new Date(a.warranty_until).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short', year: 'numeric' })}`
              : '—'
          }
        />
      </dl>

      {a.kind === 'vehicle' ? <PapersCard asset={a} onEdit={() => setOpen('edit')} /> : null}

      <section className="flex flex-col gap-2">
        <div className="flex items-center justify-between">
          <h2 className="text-lg font-semibold">Maintenance</h2>
          {a.can_maintain ? (
            <Button variant="secondary" className="min-h-9 px-3" onClick={() => setOpen('plan')}>
              <Plus aria-hidden className="h-4 w-4" /> Plan maintenance
            </Button>
          ) : null}
        </div>
        {a.plans.length === 0 ? (
          <p className="rounded-lg border border-dashed border-border p-5 text-sm text-text-muted">
            No plan yet.{' '}
            {a.can_maintain
              ? 'Add one (every 6 months, or every 15 000 km) and the job is made for you when it comes due.'
              : ''}
          </p>
        ) : (
          <div className="grid gap-3 md:grid-cols-2">
            {a.plans.map((p) => (
              <article
                key={p.id}
                className={`flex flex-col gap-2 rounded-lg border p-4 ${tone[p.state]}`}
              >
                <header className="flex items-start gap-2">
                  <div className="flex-1">
                    <h3 className="font-semibold">{p.name}</h3>
                    <p className="text-xs text-text-muted">
                      {p.every[0]?.toUpperCase() + p.every.slice(1)}
                    </p>
                  </div>
                  <span className="text-sm font-semibold">
                    {p.state === 'overdue'
                      ? 'Overdue'
                      : p.state === 'due'
                        ? 'Coming due'
                        : 'On track'}
                  </span>
                </header>
                <p className="text-sm">{dueWords(p, p.meter_unit)}</p>
                <p className="text-xs text-text-muted">
                  {p.last_done_on
                    ? `Last done ${new Date(p.last_done_on).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short', year: 'numeric' })}${p.last_done_meter !== null ? ` at ${meter(p.last_done_meter, p.meter_unit)}` : ''}`
                    : 'Not done yet'}
                  {p.owner ? ` · ${p.owner} looks after it` : ''}
                  {!p.make_job ? ' · jobs aren’t made by themselves' : ''}
                </p>
                <div className="flex flex-wrap gap-2">
                  {p.job_id ? (
                    <Link
                      to={`/jobs/${p.job_id}`}
                      className="inline-flex min-h-9 items-center rounded-md bg-brand px-3 text-sm font-semibold text-brand-contrast"
                    >
                      Open the job
                    </Link>
                  ) : a.can_maintain ? (
                    <Button
                      variant="secondary"
                      className="min-h-9 px-3"
                      onClick={() => void makeJob(p)}
                    >
                      Make the job now
                    </Button>
                  ) : null}
                  {a.can_maintain ? (
                    <>
                      <Button
                        variant="ghost"
                        className="min-h-9 px-3"
                        onClick={() => setDoneFor(p)}
                      >
                        Mark done
                      </Button>
                      <Button
                        variant="ghost"
                        className="min-h-9 px-3"
                        onClick={() => setPlanFor(p)}
                      >
                        Change
                      </Button>
                    </>
                  ) : null}
                </div>
              </article>
            ))}
          </div>
        )}
      </section>

      {isVehicle ? <TripsSection asset={a} onLog={() => setOpen('trip')} /> : null}
      {isVehicle && (a.can_manage || a.can_maintain || a.holder_id === me.data?.user.id) ? (
        <LogbookDownload asset={a} />
      ) : null}

      <section className="flex flex-col gap-2">
        <div className="flex flex-wrap items-center justify-between gap-y-1">
          <h2 className="text-lg font-semibold">What happened</h2>
          {a.can_maintain ? (
            <span className="flex gap-1">
              <Button variant="ghost" className="min-h-9 px-3" onClick={() => setOpen('repair')}>
                Record a repair
              </Button>
              <Button
                variant="ghost"
                className="min-h-9 px-3"
                onClick={() => setOpen('inspection')}
              >
                Record an inspection
              </Button>
            </span>
          ) : null}
        </div>
        {a.events.length === 0 ? (
          <p className="text-sm text-text-muted">Nothing yet.</p>
        ) : (
          <ol className="divide-y divide-border rounded-lg border border-border">
            {a.events.map((e) => (
              <li key={e.id} className="flex items-start gap-x-3 px-3 py-2 text-sm sm:items-center">
                <span className="w-16 shrink-0 pt-0.5 text-xs text-text-muted sm:w-24 sm:pt-0">
                  {new Date(e.on).toLocaleDateString('en-ZA', {
                    day: 'numeric',
                    month: 'short',
                    year: '2-digit',
                  })}
                </span>
                <span className="min-w-0 flex-1">
                  <span className="font-medium">{eventWords[e.kind] ?? e.kind}</span>
                  {e.note ? <span className="text-text-muted"> · {e.note}</span> : null}
                  {e.meter !== null && e.kind !== 'reading' ? (
                    <span className="text-text-muted"> · at {meter(e.meter, a.meter_unit)}</span>
                  ) : null}
                  {e.kind === 'reading' && e.meter !== null ? (
                    <span className="text-text-muted"> · {meter(e.meter, a.meter_unit)}</span>
                  ) : null}
                  {e.cost_minor ? (
                    <span className="text-text-muted"> · {money(e.cost_minor)}</span>
                  ) : null}
                  {e.job_id ? (
                    <>
                      {' · '}
                      <Link to={`/jobs/${e.job_id}`} className="text-brand hover:underline">
                        the job
                      </Link>
                    </>
                  ) : null}
                  <span className="block text-xs text-text-muted sm:hidden">{e.by}</span>
                </span>
                <span className="hidden text-xs text-text-muted sm:inline">{e.by}</span>
              </li>
            ))}
          </ol>
        )}
      </section>

      {open === 'edit' ? (
        <AssetForm
          companyId={a.company_id}
          asset={a}
          onClose={() => setOpen(null)}
          onSaved={() => setOpen(null)}
        />
      ) : null}
      {open === 'plan' ? <PlanForm asset={a} onClose={() => setOpen(null)} /> : null}
      {planFor ? <PlanForm asset={a} plan={planFor} onClose={() => setPlanFor(undefined)} /> : null}
      {doneFor ? <DoneForm asset={a} plan={doneFor} onClose={() => setDoneFor(undefined)} /> : null}
      {open === 'trip' ? <TripForm asset={a} onClose={() => setOpen(null)} /> : null}
      {open === 'reading' ? <ReadingForm asset={a} onClose={() => setOpen(null)} /> : null}
      {open === 'fault' || open === 'repair' || open === 'inspection' ? (
        <LogForm asset={a} kind={open} onClose={() => setOpen(null)} />
      ) : null}
    </div>
  );
}

function Fact({ label, value, note }: { label: string; value: string; note?: string }) {
  return (
    <div className="flex flex-col gap-1 rounded-lg border border-border bg-surface p-3 sm:p-4">
      <dt className="text-sm text-text-muted">{label}</dt>
      <dd className="text-lg font-semibold">{value}</dd>
      {note ? <dd className="text-xs text-text-muted">{note}</dd> : null}
    </div>
  );
}

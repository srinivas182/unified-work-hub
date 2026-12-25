import { useState } from 'react';
import { Link } from 'react-router';
import { BadgeCheck, CalendarClock, Download, FileWarning, Plus } from 'lucide-react';
import { Button } from '../../components/ui';
import { meter, taxYearOf, useTrips, type AssetShow } from '../../lib/assets';

/* A vehicle's papers and its trip logbook (Sprint 41B, ADR-0116). */

const paperTone = {
  overdue: 'border-red-200 bg-red-50',
  due: 'border-amber-300 bg-amber-50',
  ok: 'border-border bg-surface',
} as const;

const longDate = (d: string) =>
  new Date(d).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short', year: 'numeric' });

/** Licence disc, roadworthy and insurance at a glance; a missing one asks to be filled in. */
export function PapersCard({ asset, onEdit }: { asset: AssetShow; onEdit: () => void }) {
  const known = new Set(asset.papers.map((p) => p.key));
  const missing = (
    [
      ['disc_expires_on', 'Licence disc'],
      ['roadworthy_expires_on', 'Roadworthy'],
      ['insurance_expires_on', 'Insurance'],
    ] as const
  ).filter(([k]) => !known.has(k));
  return (
    <section className="flex flex-col gap-2" aria-labelledby="papers">
      <h2 id="papers" className="text-lg font-semibold">
        Papers
      </h2>
      <div className="grid gap-3 sm:grid-cols-3">
        {asset.papers.map((p) => (
          <article
            key={p.key}
            className={`flex flex-col gap-1 rounded-lg border p-3 ${paperTone[p.state]}`}
          >
            <p className="flex items-center gap-1.5 text-sm font-semibold">
              {p.state === 'ok' ? (
                <BadgeCheck aria-hidden className="h-4 w-4 text-emerald-700" />
              ) : p.state === 'due' ? (
                <CalendarClock aria-hidden className="h-4 w-4 text-amber-700" />
              ) : (
                <FileWarning aria-hidden className="h-4 w-4 text-red-700" />
              )}
              {p.label}
            </p>
            <p className="text-sm">
              {p.state === 'ok'
                ? `Until ${longDate(p.expires_on)}`
                : p.left_days < 0
                  ? `Ran out ${-p.left_days} ${p.left_days === -1 ? 'day' : 'days'} ago`
                  : p.left_days === 0
                    ? 'Runs out today'
                    : `Runs out in ${p.left_days} ${p.left_days === 1 ? 'day' : 'days'}`}
            </p>
            {p.state !== 'ok' ? (
              <p className="text-xs text-text-muted">
                A renewal job was made
                {p.key === 'insurance_expires_on' && asset.insurer ? ` (${asset.insurer})` : ''}.
              </p>
            ) : p.key === 'insurance_expires_on' && asset.insurer ? (
              <p className="text-xs text-text-muted">{asset.insurer}</p>
            ) : null}
          </article>
        ))}
        {missing.map(([k, label]) => (
          <article
            key={k}
            className="flex flex-col gap-1 rounded-lg border border-dashed border-border p-3 text-sm"
          >
            <p className="font-semibold">{label}</p>
            <p className="text-text-muted">No date yet.</p>
            {asset.can_manage ? (
              <button
                type="button"
                onClick={onEdit}
                className="self-start text-sm font-semibold text-brand hover:underline"
              >
                Add the date
              </button>
            ) : null}
          </article>
        ))}
      </div>
    </section>
  );
}

/** The last 30 days of trips, with work and private kilometres for the SARS logbook. */
export function TripsSection({ asset, onLog }: { asset: AssetShow; onLog: () => void }) {
  const [range] = useState(() => {
    const to = new Date();
    const from = new Date(to.getTime() - 30 * 86_400_000);
    return { from: from.toISOString().slice(0, 10), to: to.toISOString().slice(0, 10) };
  });
  const q = useTrips(asset.id, range.from, range.to);
  const total = (q.data?.business_km ?? 0) + (q.data?.private_km ?? 0);
  const workShare = total > 0 ? Math.round(((q.data?.business_km ?? 0) / total) * 100) : null;
  return (
    <section className="flex flex-col gap-2" aria-labelledby="trips">
      <div className="flex flex-wrap items-center gap-2">
        <h2 id="trips" className="flex-1 text-lg font-semibold">
          Trips <span className="text-sm font-normal text-text-muted">· last 30 days</span>
        </h2>
        {asset.can_report ? (
          <Button variant="secondary" className="min-h-9 px-3" onClick={onLog}>
            <Plus aria-hidden className="h-4 w-4" /> Log a trip
          </Button>
        ) : null}
      </div>
      {q.data && q.data.trips.length > 0 ? (
        <>
          <div className="flex flex-wrap gap-x-6 gap-y-1 text-sm">
            <span>
              <span className="font-semibold tabular-nums">{meter(q.data.business_km, 'km')}</span>{' '}
              <span className="text-text-muted">for work</span>
            </span>
            <span>
              <span className="font-semibold tabular-nums">{meter(q.data.private_km, 'km')}</span>{' '}
              <span className="text-text-muted">private</span>
            </span>
            {workShare !== null ? (
              <span className="text-text-muted">{workShare}% for work</span>
            ) : null}
          </div>
          <ol className="divide-y divide-border rounded-lg border border-border">
            {q.data.trips.map((t) => (
              <li key={t.id} className="flex items-start gap-3 px-3 py-2.5 text-sm">
                <span className="w-12 shrink-0 pt-0.5 text-xs text-text-muted sm:w-16">
                  {new Date(t.on).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })}
                </span>
                <span className="min-w-0 flex-1">
                  <span className="font-medium">
                    {t.from} → {t.to}
                  </span>
                  <span className="block text-xs text-text-muted">
                    {t.purpose === 'business' ? (t.reason ?? 'Work') : 'Private'} · {t.driver}
                    {t.job_id ? (
                      <>
                        {' · '}
                        <Link to={`/jobs/${t.job_id}`} className="text-brand hover:underline">
                          the job
                        </Link>
                      </>
                    ) : null}
                  </span>
                </span>
                <span className="flex shrink-0 flex-col items-end gap-1 sm:flex-row-reverse sm:items-center sm:gap-3">
                  <span className="font-semibold whitespace-nowrap tabular-nums sm:w-20 sm:text-right">
                    {meter(t.km, 'km')}
                  </span>
                  <span
                    className={`rounded-full px-2 py-0.5 text-xs font-semibold ${t.purpose === 'business' ? 'bg-brand/10 text-brand' : 'bg-surface text-text-muted ring-1 ring-border'}`}
                  >
                    {t.purpose === 'business' ? 'Work' : 'Private'}
                  </span>
                </span>
              </li>
            ))}
          </ol>
        </>
      ) : (
        <p className="rounded-lg border border-dashed border-border p-5 text-sm text-text-muted">
          {q.isLoading
            ? 'Loading…'
            : 'No trips yet. Log each trip with where, why and the odometer: the services by kilometre then make their own jobs, and the logbook is ready for SARS.'}
        </p>
      )}
    </section>
  );
}

/** The SARS logbook for a tax year, as a PDF to hand in or a spreadsheet for the accountant. */
export function LogbookDownload({ asset }: { asset: AssetShow }) {
  const [now] = useState(() => taxYearOf(new Date()));
  const [year, setYear] = useState(now);
  const base = `/api/v1/assets/${asset.id}/logbook?tax_year=${year}`;
  return (
    <section
      aria-labelledby="logbook"
      className="flex flex-wrap items-center gap-3 rounded-lg border border-border bg-surface p-4"
    >
      <div className="min-w-[14rem] flex-1">
        <h2 id="logbook" className="font-semibold">
          SARS logbook
        </h2>
        <p className="text-sm text-text-muted">
          Business trips with the date, kilometres, where and why. Kilometres not logged count as
          private.
        </p>
      </div>
      <label className="flex items-center gap-2 text-sm">
        <span className="text-text-muted">Tax year</span>
        <select
          value={year}
          onChange={(e) => setYear(Number(e.target.value))}
          className="min-h-10 rounded-md border border-border bg-surface px-2"
        >
          {[now, now - 1, now - 2].map((y) => (
            <option key={y} value={y}>
              {`${y - 1}/${String(y).slice(2)}`}
            </option>
          ))}
        </select>
      </label>
      <a
        href={`${base}&format=pdf`}
        className="inline-flex min-h-10 items-center gap-2 rounded-md bg-brand px-3 text-sm font-semibold text-brand-contrast"
      >
        <Download aria-hidden className="h-4 w-4" /> PDF
      </a>
      <a
        href={`${base}&format=csv`}
        className="inline-flex min-h-10 items-center gap-2 rounded-md border border-border px-3 text-sm font-semibold"
      >
        Spreadsheet
      </a>
    </section>
  );
}

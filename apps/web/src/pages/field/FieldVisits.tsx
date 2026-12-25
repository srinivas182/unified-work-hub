import { useState } from 'react';
import { MapPin, Plus } from 'lucide-react';
import { Button } from '../../components/ui';
import { useMe } from '../../lib/api';
import { companiesWhere } from '../../lib/permissions';
import { clock, hours, statusTone, statusWords, useJobVisits, type Visit } from '../../lib/field';
import { VisitDialog } from './VisitDialog';

/** The visits on a job (Sprint 42A): who goes when, and what happened. */
export function FieldVisits({ job }: { job: { id: string; company_id: string } }) {
  const q = useJobVisits(job.id);
  const me = useMe();
  const dispatches = companiesWhere(me.data, 'field.visit.dispatch').includes(job.company_id);
  const [open, setOpen] = useState<Visit | 'new' | null>(null);
  const visits = q.data ?? [];
  if (!dispatches && visits.length === 0) return null;
  return (
    <section
      aria-label="Visits"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="flex items-center gap-2">
        <MapPin aria-hidden className="h-5 w-5 text-brand" />
        <h2 className="flex-1 font-semibold">Visits</h2>
        {dispatches ? (
          <Button variant="secondary" onClick={() => setOpen('new')}>
            <Plus aria-hidden className="h-4 w-4" /> Book a visit
          </Button>
        ) : null}
      </div>
      {visits.length === 0 ? (
        <p className="text-sm text-text-muted">
          No visits yet. Book one and it shows on the technician’s phone.
        </p>
      ) : (
        <ul className="flex flex-col gap-2">
          {visits.map((v) => (
            <li key={v.id}>
              <button
                type="button"
                onClick={() => (dispatches ? setOpen(v) : undefined)}
                className={`flex w-full flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border p-3 text-left text-sm ${statusTone[v.status]}`}
              >
                <span className="font-semibold">
                  {v.starts_at
                    ? `${new Date(v.starts_at).toLocaleDateString('en-ZA', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'Africa/Johannesburg' })}, ${clock(v.starts_at)}`
                    : 'Not booked yet'}
                </span>
                <span className="text-text-muted">{hours(v.minutes)}</span>
                <span className="flex-1">{v.technician ?? 'Nobody yet'}</span>
                <span className="text-xs font-semibold">
                  {v.late ? 'Late' : statusWords[v.status]}
                </span>
                {v.address ? (
                  <span className="basis-full text-xs text-text-muted">{v.address}</span>
                ) : null}
                {v.outcome ? <span className="basis-full text-xs">{v.outcome}</span> : null}
              </button>
            </li>
          ))}
        </ul>
      )}
      {open ? (
        <VisitDialog
          companyId={job.company_id}
          jobId={job.id}
          visit={open === 'new' ? undefined : open}
          defaults={
            open === 'new'
              ? { address: visits.find((v) => v.address)?.address ?? undefined }
              : undefined
          }
          onClose={() => setOpen(null)}
        />
      ) : null}
    </section>
  );
}

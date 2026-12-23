import { useQueryClient } from '@tanstack/react-query';
import { Laptop, X } from 'lucide-react';
import { Link } from 'react-router';
import { kindLabel, useJobDevices } from '../../lib/clientIt';
import { sendJson } from '../../lib/quotes';
import { ContractLine } from './ContractLine';

/** On a ticket (Sprint 28C): the client's contract and hours, and which of their devices it's about, with each device's history. */
export function JobDevices({ job }: { job: { id: string } }) {
  const q = useJobDevices(job.id);
  const queryClient = useQueryClient();
  const d = q.data;
  if (!d || !d.has_client || (!d.contract && d.linked.length === 0 && d.others.length === 0))
    return null;
  async function link(deviceId: string, on: boolean) {
    const r = await sendJson<{ data: typeof d }>('POST', `jobs/${job.id}/devices`, {
      device_id: deviceId,
      on,
    });
    queryClient.setQueryData(['job-devices', job.id], r.data);
  }
  return (
    <section
      aria-label="Client IT"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      {d.contract ? (
        <ContractLine contract={d.contract} />
      ) : (
        <p className="text-sm text-text-muted">No support contract: bill this ticket’s time.</p>
      )}
      <div className="flex flex-wrap items-center gap-2">
        <Laptop aria-hidden className="h-4 w-4 text-brand" />
        <h2 className="flex-1 text-sm font-semibold">Devices</h2>
        {d.can_link && d.others.length ? (
          <select
            aria-label="Add a device to this ticket"
            value=""
            onChange={(e) => e.target.value && void link(e.target.value, true)}
            className="min-h-9 rounded-md border border-border bg-surface px-2 text-sm"
          >
            <option value="">Which device?</option>
            {d.others.map((o) => (
              <option key={o.id} value={o.id}>
                {o.name} ({kindLabel(o.kind)})
              </option>
            ))}
          </select>
        ) : null}
      </div>
      {d.linked.map((x) => (
        <div key={x.id} className="rounded-lg bg-background p-3 text-sm">
          <div className="flex items-start gap-2">
            <span className="min-w-0 flex-1">
              <span className="block font-semibold">{x.name}</span>
              <span className="block text-xs text-text-muted">
                {[kindLabel(x.kind), x.make_model, x.serial ? `S/N ${x.serial}` : null, x.site]
                  .filter(Boolean)
                  .join(' · ')}
              </span>
            </span>
            {d.can_link ? (
              <button
                type="button"
                aria-label={`Remove ${x.name} from this ticket`}
                onClick={() => void link(x.id, false)}
                className="text-text-muted"
              >
                <X aria-hidden className="h-4 w-4" />
              </button>
            ) : null}
          </div>
          {x.history?.length ? (
            <div className="mt-2">
              <p className="text-xs font-semibold text-text-muted">Earlier on this device</p>
              <ul className="mt-1 flex flex-col gap-0.5">
                {x.history.map((h) => (
                  <li key={h.id}>
                    <Link to={`/jobs/${h.id}`} className="text-xs text-brand">
                      {h.reference} {h.title}
                    </Link>
                  </li>
                ))}
              </ul>
            </div>
          ) : null}
        </div>
      ))}
    </section>
  );
}

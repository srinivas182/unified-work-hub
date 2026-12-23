import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { MessageCircle, Plus, Truck } from 'lucide-react';
import { Button, Field } from '../../components/ui';
import { todayIso, useJobStops } from '../../lib/delivery';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { StopCard } from './StopCard';

/** A load's collection and delivery, who drives it, and the proof once done (Sprint 28B). */
export function JobStops({ job }: { job: { id: string } }) {
  const q = useJobStops(job.id);
  const [adding, setAdding] = useState<'collect' | 'deliver' | null>(null);
  async function track(stopId: string) {
    // Open the tab now (browsers block windows opened after a wait), then point it at WhatsApp.
    const tab = window.open('about:blank', '_blank');
    const r = await sendJson<{ data: { whatsapp: string } }>('POST', `stops/${stopId}/tracking`);
    if (tab) {
      tab.opener = null;
      tab.location.href = r.data.whatsapp;
    } else window.location.assign(r.data.whatsapp);
  }
  const d = q.data;
  if (!d) return null;
  if (!d.can_dispatch && d.stops.length === 0) return null;
  const has = (k: 'collect' | 'deliver') => d.stops.some((s) => s.kind === k);
  return (
    <section
      aria-label="Stops"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="flex flex-wrap items-center gap-2">
        <Truck aria-hidden className="h-5 w-5 text-brand" />
        <h2 className="flex-1 font-semibold">Collection and delivery</h2>
        {d.can_dispatch && !adding ? (
          <>
            <Button
              variant={has('collect') ? 'ghost' : 'secondary'}
              onClick={() => setAdding('collect')}
            >
              <Plus aria-hidden className="h-4 w-4" /> Collection
            </Button>
            <Button
              variant={has('deliver') ? 'ghost' : 'secondary'}
              onClick={() => setAdding('deliver')}
            >
              <Plus aria-hidden className="h-4 w-4" /> Delivery
            </Button>
          </>
        ) : null}
      </div>
      {adding ? (
        <AddStop
          jobId={job.id}
          kind={adding}
          suggested={d.suggested[adding]}
          drivers={d.drivers}
          onDone={() => setAdding(null)}
        />
      ) : null}
      {d.stops.length ? (
        <ol className="flex flex-col divide-y divide-border">
          {d.stops.map((s) => (
            <li key={s.id} className="py-2">
              <StopCard stop={s} />
              <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-text-muted">
                {s.driver ? <span>Driver: {s.driver}</span> : null}
                {d.can_dispatch &&
                s.kind === 'deliver' &&
                s.contact_phone &&
                s.status !== 'done' ? (
                  <button
                    type="button"
                    onClick={() => void track(s.id)}
                    className="inline-flex items-center gap-1 font-semibold text-brand"
                  >
                    <MessageCircle aria-hidden className="h-3 w-3" /> Send tracking on WhatsApp
                  </button>
                ) : null}
              </div>
            </li>
          ))}
        </ol>
      ) : !adding ? (
        <p className="text-sm text-text-muted">
          Add where to collect and where to deliver; then give them to a driver on the dispatch
          board.
        </p>
      ) : null}
      {d.rules.code && d.stops.some((s) => s.kind === 'deliver' && s.code) ? (
        <p className="text-xs text-text-muted">
          The receiver gives the driver their 4-digit code (shown on each delivery) to prove they
          got it.
        </p>
      ) : null}
    </section>
  );
}

function AddStop({
  jobId,
  kind,
  suggested,
  drivers,
  onDone,
}: {
  jobId: string;
  kind: 'collect' | 'deliver';
  suggested: string | null;
  drivers: { id: string; name: string }[];
  onDone: () => void;
}) {
  const queryClient = useQueryClient();
  const { busy, fieldErrors, message, run } = useSubmit();
  const [f, setF] = useState({
    address: suggested ?? '',
    place: '',
    contact_name: '',
    contact_phone: '',
    from: '',
    to: '',
    run_date: todayIso(),
    driver_id: '',
  });
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) =>
    setF((x) => ({ ...x, [k]: e.target.value }));
  async function save() {
    const at = (t: string) => (t ? `${f.run_date} ${t}` : null);
    const ok = await run(() =>
      sendJson('POST', `jobs/${jobId}/stops`, {
        kind,
        address: f.address,
        place: f.place || null,
        contact_name: f.contact_name || null,
        contact_phone: f.contact_phone || null,
        window_from: at(f.from),
        window_to: at(f.to),
        run_date: f.run_date,
        driver_id: f.driver_id || null,
      }),
    );
    if (ok) {
      await queryClient.invalidateQueries({ queryKey: ['delivery'] });
      onDone();
    }
  }
  return (
    <form
      aria-label={kind === 'collect' ? 'Add the collection' : 'Add the delivery'}
      onSubmit={(e) => {
        e.preventDefault();
        void save();
      }}
      className="flex flex-col gap-3 rounded-lg bg-background p-3"
    >
      <div className="grid gap-3 sm:grid-cols-[2fr_1fr]">
        <Field
          label={kind === 'collect' ? 'Collect from' : 'Deliver to'}
          value={f.address}
          onChange={set('address')}
          error={fieldErrors.address}
          required
        />
        <Field label="Business or place (optional)" value={f.place} onChange={set('place')} />
      </div>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Contact person" value={f.contact_name} onChange={set('contact_name')} />
        <Field
          label="Their cell"
          value={f.contact_phone}
          onChange={set('contact_phone')}
          inputMode="tel"
          error={fieldErrors.contact_phone}
          hint={kind === 'deliver' ? 'They get the tracking link and their code.' : undefined}
        />
      </div>
      <div className="grid gap-3 sm:grid-cols-4">
        <Field label="Day" type="date" value={f.run_date} onChange={set('run_date')} />
        <Field label="From (optional)" type="time" value={f.from} onChange={set('from')} />
        <Field
          label="Until (optional)"
          type="time"
          value={f.to}
          onChange={set('to')}
          error={fieldErrors.window_to}
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Driver
          <select
            value={f.driver_id}
            onChange={set('driver_id')}
            className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
          >
            <option value="">Choose later</option>
            {drivers.map((d) => (
              <option key={d.id} value={d.id}>
                {d.name}
              </option>
            ))}
          </select>
        </label>
      </div>
      <FormMessage message={message} />
      <div className="flex gap-2">
        <Button type="submit" loading={busy}>
          Add the {kind === 'collect' ? 'collection' : 'delivery'}
        </Button>
        <Button type="button" variant="ghost" onClick={onDone}>
          Cancel
        </Button>
      </div>
    </form>
  );
}

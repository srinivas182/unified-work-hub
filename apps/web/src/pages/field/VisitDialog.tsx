import { useState, type FormEvent } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Button, Field } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { useAssignable } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { clock, dayOf, saIso, statusWords, useVisitCard, type Visit } from '../../lib/field';
import { ReportView } from './ReportView';
import { todayIso } from '../../lib/delivery';
import { FormMessage } from '../auth/AuthLayout';
import { Dialog } from '../../components/ui/Dialog';
import { confirmAction } from '../../lib/confirm';

/* Book or change a visit (Sprint 42A): who, when, how long, where, and who to ask for. */

const LENGTHS = [30, 60, 90, 120, 180, 240, 480];

export function VisitDialog({
  companyId,
  jobId,
  visit,
  defaults,
  suggestion,
  onClose,
}: {
  companyId: string;
  jobId?: string;
  visit?: Visit;
  defaults?: { date?: string; time?: string; technician_id?: string; address?: string };
  /** "Find a time" from the board: the earliest free gap, and who has it. */
  suggestion?: { technician_id: string; name: string; time: string } | null;
  onClose: () => void;
}) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const people = useAssignable(companyId);
  const [booked, setBooked] = useState(
    visit ? visit.starts_at !== null || defaults?.date !== undefined : true,
  );
  const started = visit !== undefined && visit.status !== 'planned';
  const finished = visit !== undefined && (visit.status === 'done' || visit.status === 'not_done');
  const card = useVisitCard(started ? visit?.id : undefined);
  const [pick, setPick] = useState({
    technician_id: visit?.technician_id ?? defaults?.technician_id ?? '',
    time: visit?.starts_at ? clock(visit.starts_at) : (defaults?.time ?? '09:00'),
  });

  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const text = (k: string) => {
      const v = String(f.get(k) ?? '').trim();
      return v === '' ? null : v;
    };
    const date = text('date');
    const time = text('time');
    const body = {
      technician_id: text('technician_id'),
      starts_at: booked && date && time ? saIso(date, time) : null,
      minutes: Number(f.get('minutes') ?? 60),
      address: text('address'),
      contact_name: text('contact_name'),
      contact_phone: text('contact_phone'),
      notes: text('notes'),
    };
    const r = await submit.run(() =>
      visit
        ? sendJson('PATCH', `visits/${visit.id}`, body)
        : sendJson('POST', `jobs/${jobId}/visits`, body),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['field'] });
      onClose();
    }
  }
  async function remove() {
    if (!visit) return;
    if (!(await confirmAction('Delete this visit? It comes off the board and the calendar.')))
      return;
    const r = await submit.run(() => sendJson('DELETE', `visits/${visit.id}`).then(() => true));
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['field'] });
      onClose();
    }
  }
  const e = submit.fieldErrors;
  return (
    <Dialog
      title={visit ? `Visit for ${visit.job?.reference ?? 'the job'}` : 'Book a visit'}
      subtitle={
        visit
          ? (visit.job?.title ?? undefined)
          : 'Leave the time empty to plan it on the board later.'
      }
      onClose={onClose}
      wide
    >
      {started ? (
        <p className="rounded-md bg-surface p-3 text-sm ring-1 ring-border">
          {statusWords[visit!.status]}
          {visit!.arrived_at ? `, arrived ${clock(visit!.arrived_at)}` : ''}
          {visit!.outcome ? `: ${visit!.outcome}` : ''}
        </p>
      ) : null}
      {card.data?.report ? <ReportView report={card.data.report} /> : null}
      {suggestion && !started ? (
        <div className="flex flex-wrap items-center gap-2 rounded-md bg-brand/5 p-3 text-sm ring-1 ring-brand/30">
          <span className="flex-1">
            <span className="font-semibold">{suggestion.name}</span> is free at {suggestion.time}.
          </span>
          <Button
            type="button"
            variant="secondary"
            className="min-h-9 px-3"
            onClick={() => {
              setBooked(true);
              setPick({ technician_id: suggestion.technician_id, time: suggestion.time });
            }}
          >
            Use this
          </Button>
        </div>
      ) : null}
      {finished ? (
        <div className="flex justify-end">
          <Button variant="secondary" onClick={onClose}>
            Close
          </Button>
        </div>
      ) : null}
      <form onSubmit={save} className={finished ? 'hidden' : 'grid gap-3 sm:grid-cols-2'}>
        <label className="flex flex-col gap-1.5 text-sm font-semibold sm:col-span-2">
          Who goes
          <select
            name="technician_id"
            value={pick.technician_id}
            onChange={(ev) => setPick((p) => ({ ...p, technician_id: ev.target.value }))}
            disabled={started}
            className="min-h-11 rounded-md border border-border bg-surface px-2 font-normal"
          >
            <option value="">Not decided yet</option>
            {(people.data ?? []).map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
        </label>
        <label className="flex items-center gap-2 text-sm sm:col-span-2">
          <input
            type="checkbox"
            checked={booked}
            onChange={(ev) => setBooked(ev.target.checked)}
            disabled={started}
          />
          Booked for a time
        </label>
        {booked ? (
          <>
            <Field
              label="Date"
              name="date"
              type="date"
              required
              disabled={started}
              defaultValue={
                visit?.starts_at ? dayOf(visit.starts_at) : (defaults?.date ?? todayIso())
              }
            />
            <Field
              label="Time"
              name="time"
              type="time"
              step={900}
              required
              disabled={started}
              value={pick.time}
              onChange={(ev) => setPick((p) => ({ ...p, time: ev.target.value }))}
              error={e.starts_at}
            />
          </>
        ) : null}
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          How long
          <select
            name="minutes"
            defaultValue={String(visit?.minutes ?? 60)}
            className="min-h-11 rounded-md border border-border bg-surface px-2 font-normal"
          >
            {LENGTHS.map((m) => (
              <option key={m} value={m}>
                {m < 60
                  ? `${m} minutes`
                  : m === 480
                    ? 'All day'
                    : `${m / 60} ${m === 60 ? 'hour' : 'hours'}`}
              </option>
            ))}
          </select>
        </label>
        <span className="hidden sm:block" />
        <div className="sm:col-span-2">
          <Field
            label="Address"
            name="address"
            defaultValue={visit?.address ?? defaults?.address ?? ''}
            placeholder="12 Main Rd, Midrand"
            hint="Put the suburb or town after a comma: route order keeps visits in the same area together."
            error={e.address}
          />
        </div>
        <Field
          label="Who to ask for"
          name="contact_name"
          defaultValue={visit?.contact_name ?? ''}
          placeholder="Lerato"
        />
        <Field
          label="Their number"
          name="contact_phone"
          inputMode="tel"
          defaultValue={visit?.contact_phone ?? ''}
          placeholder="082 555 0101"
          error={e.contact_phone}
        />
        <div className="sm:col-span-2">
          <Field
            label="Notes for the technician"
            name="notes"
            defaultValue={visit?.notes ?? ''}
            placeholder="Gate code 1234; park at the back"
          />
        </div>
        <div className="flex flex-wrap items-center gap-2 sm:col-span-2">
          <FormMessage message={submit.message} />
          {visit && visit.status === 'planned' ? (
            <Button type="button" variant="ghost" onClick={() => void remove()}>
              Remove visit
            </Button>
          ) : null}
          <span className="flex-1" />
          <Button type="button" variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submit.busy}>
            {visit ? 'Save' : 'Book'}
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

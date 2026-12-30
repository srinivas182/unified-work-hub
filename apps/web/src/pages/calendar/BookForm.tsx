import { useState, type FormEvent } from 'react';
import { Button, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { localInput } from '../../lib/calendar';
import { useSubmit } from '../../lib/forms';
import { useAssignable } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';

/** Book a meeting or site visit; on a job page, `jobId` links it to the job. */
export function BookForm({
  companyId,
  jobId,
  defaultKind = 'meeting',
  onBooked,
}: {
  companyId?: string | undefined;
  jobId?: string | undefined;
  defaultKind?: 'meeting' | 'site_visit';
  onBooked: () => void;
}) {
  const form = useSubmit();
  // Tomorrow at 09:00, worked out once when the form opens.
  const [start] = useState(() => {
    const d = new Date();
    d.setDate(d.getDate() + 1);
    d.setHours(9, 0, 0, 0);
    return d;
  });
  const [kind, setKind] = useState(defaultKind);
  const [attendees, setAttendees] = useState<string[]>([]);
  const people = useAssignable(companyId);

  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const startsAt = new Date(String(data.get('starts_at')));
    const minutes = Number(data.get('minutes') || 60);
    if (
      !form.check({
        title:
          !jobId &&
          !String(data.get('title') || '').trim() &&
          'Give it a title, for example “Site meeting with the client”.',
        starts_at: Number.isNaN(startsAt.getTime()) && 'Choose the day and time.',
      })
    )
      return;
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/calendar/events', {
          body: {
            kind,
            title: String(data.get('title') || '') || null,
            starts_at: startsAt.toISOString(),
            ends_at: new Date(startsAt.getTime() + minutes * 60_000).toISOString(),
            location: String(data.get('location') || '') || null,
            company_id: companyId ?? null,
            job_id: jobId ?? null,
            attendees,
          } as never,
        }),
      ),
    );
    if (ok) onBooked();
  }

  return (
    <form noValidate onSubmit={(e) => void submit(e)} className="flex flex-col gap-3">
      <div role="radiogroup" aria-label="What" className="flex gap-2">
        {(['site_visit', 'meeting'] as const).map((k) => (
          <label key={k} className="flex items-center gap-1 text-sm">
            <input type="radio" name="kind" checked={kind === k} onChange={() => setKind(k)} />
            {k === 'site_visit' ? 'Site visit' : 'Meeting'}
          </label>
        ))}
      </div>
      {jobId ? null : <Field label="Title" name="title" required error={form.fieldErrors.title} />}
      <Field
        label="When"
        name="starts_at"
        type="datetime-local"
        required
        defaultValue={localInput(start)}
        error={form.fieldErrors.starts_at}
      />
      <label className="flex flex-col gap-1 text-sm">
        How long
        <select
          name="minutes"
          defaultValue="60"
          className="min-h-11 rounded-md border border-border bg-surface px-2 text-sm"
        >
          <option value="30">30 minutes</option>
          <option value="60">1 hour</option>
          <option value="120">2 hours</option>
          <option value="240">Half a day</option>
          <option value="480">A full day</option>
        </select>
      </label>
      <Field
        label="Where"
        name="location"
        placeholder={kind === 'site_visit' ? 'Client address' : 'Office, Teams or Meet link'}
      />
      {people.data && people.data.length > 0 ? (
        <fieldset className="flex flex-col gap-1 text-sm">
          <legend className="font-semibold">Who’s going</legend>
          {people.data.map((p) => (
            <label key={p.id} className="flex items-center gap-2">
              <input
                type="checkbox"
                checked={attendees.includes(p.id)}
                onChange={(e) =>
                  setAttendees(
                    e.currentTarget.checked
                      ? [...attendees, p.id]
                      : attendees.filter((x) => x !== p.id),
                  )
                }
              />
              {p.name}
            </label>
          ))}
        </fieldset>
      ) : null}
      <FormMessage
        message={
          form.message ??
          Object.entries(form.fieldErrors).find(([k]) => k !== 'title' && k !== 'starts_at')?.[1]
        }
      />
      <Button type="submit" loading={form.busy}>
        Book
      </Button>
    </form>
  );
}

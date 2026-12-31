import { useState } from 'react';
import { Link } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../../components/ui';
import { kindLabel, time, type CalendarEntry } from '../../lib/calendar';
import { getJson } from '../../lib/jobs';
import { BookForm } from './BookForm';

/** Site visits and meetings on a job, and booking one. */
/** Sprint 57E: hidden on the job while empty (`tucked`); `start` opens it straight into its form. */
export function JobVisits({
  jobId,
  companyId,
  tucked = false,
  start = false,
}: {
  jobId: string;
  companyId: string;
  tucked?: boolean;
  start?: boolean;
}) {
  const queryClient = useQueryClient();
  const [booking, setBooking] = useState(start);
  // Fixed when the page opens: a month either side of today.
  const [{ from, to }] = useState(() => {
    const now = Date.now();
    return {
      from: new Date(now - 30 * 86400_000).toISOString(),
      to: new Date(now + 31 * 86400_000).toISOString(),
    };
  });
  const key = ['calendar', 'job', jobId];
  const visits = useQuery({
    queryKey: key,
    queryFn: async () =>
      (
        await getJson<{ events: CalendarEntry[] }>(
          `calendar/events?${new URLSearchParams({ from, to, job_id: jobId })}`,
        )
      ).events,
  });

  if (tucked && (visits.data?.length ?? 0) === 0 && !booking) return null;
  return (
    <Card title="Visits and meetings">
      <div className="flex flex-col gap-2 text-sm">
        {visits.data?.length === 0 ? <p className="text-text-muted">Nothing booked.</p> : null}
        <ul className="flex flex-col gap-1">
          {visits.data?.map((v) => (
            <li key={v.id}>
              <Link to={`/calendar?event=${v.id}`} className="underline">
                {kindLabel[v.kind]}:{' '}
                {new Date(v.starts_at).toLocaleDateString('en-ZA', {
                  weekday: 'short',
                  day: 'numeric',
                  month: 'short',
                })}{' '}
                {time(v.starts_at)}
              </Link>{' '}
              <span className="text-text-muted">
                {[v.organiser, ...v.attendees]
                  .map((p) => p.name)
                  .filter(Boolean)
                  .join(', ')}
              </span>
            </li>
          ))}
        </ul>
        {booking ? (
          <BookForm
            companyId={companyId}
            jobId={jobId}
            defaultKind="site_visit"
            onBooked={() => {
              setBooking(false);
              void queryClient.invalidateQueries({ queryKey: ['calendar'] });
              void queryClient.invalidateQueries({ queryKey: ['job', jobId] });
            }}
          />
        ) : (
          <Button variant="secondary" onClick={() => setBooking(true)}>
            Book a site visit or meeting
          </Button>
        )}
      </div>
    </Card>
  );
}

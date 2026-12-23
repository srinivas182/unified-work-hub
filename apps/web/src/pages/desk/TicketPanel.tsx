import { useState } from 'react';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Headset, Wrench } from 'lucide-react';
import { Button } from '../../components/ui';
import { channelWords, clockText, toneClass, useTicket, type TicketDetail } from '../../lib/desk';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { TicketThread } from './TicketThread';
import { TicketArticles } from './TicketArticles';

/** On a ticket's page (Sprint 25A): who asked and how, the reply and fix clocks, and making it a job. */
export function TicketPanel({ jobId }: { jobId: string }) {
  const ticket = useTicket(jobId);
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [title, setTitle] = useState('');
  const [making, setMaking] = useState(false);
  const t = ticket.data?.ticket;
  if (!t) return null;

  async function make() {
    const r = await act.run(() =>
      sendJson<{ data: TicketDetail }>('POST', `desk/tickets/${jobId}/job`, {
        title: title || null,
      }),
    );
    if (r) {
      queryClient.setQueryData(['desk-ticket', jobId], r.data);
      void queryClient.invalidateQueries({ queryKey: ['job', jobId] });
      setMaking(false);
    }
  }

  return (
    <section
      aria-label="Ticket"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="flex flex-wrap items-center gap-2">
        <Headset aria-hidden className="h-5 w-5 text-brand" />
        <h2 className="flex-1 font-semibold">Support ticket</h2>
        {t.clocks.map((c) => {
          const x = clockText(c);
          return (
            <span
              key={c.kind}
              className={`rounded-md border px-2 py-0.5 text-xs font-semibold ${toneClass[x.tone]}`}
            >
              {x.text}
            </span>
          );
        })}
      </div>
      <p className="text-sm">
        {channelWords[t.channel]}
        {t.requester.name ? ` from ${t.requester.name}` : ''}
        {t.requester.email ? (
          <>
            {' · '}
            <a href={`mailto:${t.requester.email}`} className="underline">
              {t.requester.email}
            </a>
          </>
        ) : null}
        {t.requester.phone ? (
          <>
            {' · '}
            <a href={`tel:${t.requester.phone.replace(/\s/g, '')}`} className="underline">
              {t.requester.phone}
            </a>
          </>
        ) : null}
      </p>
      {t.work_job ? (
        <p className="rounded-md bg-background px-3 py-2 text-sm">
          Became job{' '}
          <Link to={`/jobs/${t.work_job.id}`} className="font-semibold underline">
            {t.work_job.reference} {t.work_job.title}
          </Link>{' '}
          ({t.work_job.status_name}).{' '}
          {t.work_job.open ? 'The ticket is marked fixed when the job is done.' : ''}
        </p>
      ) : t.can_make_job ? (
        making ? (
          <div className="flex flex-wrap items-end gap-2">
            <label className="flex flex-1 flex-col gap-1 text-sm font-medium">
              Job title
              <input
                value={title}
                onChange={(e) => setTitle(e.target.value)}
                placeholder="e.g. On-site visit: replace the pickup roller"
                className="min-h-11 rounded-md border border-border bg-background px-3"
              />
            </label>
            <Button type="button" onClick={() => void make()} loading={act.busy}>
              Make the job
            </Button>
            <Button type="button" variant="ghost" onClick={() => setMaking(false)}>
              Cancel
            </Button>
          </div>
        ) : (
          <Button
            type="button"
            variant="secondary"
            onClick={() => setMaking(true)}
            className="self-start"
          >
            <Wrench aria-hidden className="h-4 w-4" /> Someone must go out: make it a job
          </Button>
        )
      ) : null}
      <FormMessage message={act.message} />
      <TicketArticles jobId={jobId} canReply={Boolean(t.replies_via)} />
      <TicketThread jobId={jobId} ticket={t} />
    </section>
  );
}

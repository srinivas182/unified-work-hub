import { useState } from 'react';
import { MessagePhotos } from '../../components/Photos';
import { useQueryClient } from '@tanstack/react-query';
import { Send } from 'lucide-react';
import { Button } from '../../components/ui';
import { ratingWords, type TicketDetail } from '../../lib/desk';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

/** The conversation with the client on a ticket, and answering them the way they wrote in (Sprint 25B). */
export function TicketThread({
  jobId,
  ticket,
}: {
  jobId: string;
  ticket: NonNullable<TicketDetail['ticket']>;
}) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [body, setBody] = useState('');
  async function send() {
    const r = await act.run(() =>
      sendJson<{ data: TicketDetail }>('POST', `desk/tickets/${jobId}/reply`, { body }),
    );
    if (r) {
      queryClient.setQueryData(['desk-ticket', jobId], r.data);
      void queryClient.invalidateQueries({ queryKey: ['job', jobId] });
      setBody('');
    }
  }
  const via =
    ticket.replies_via === 'whatsapp'
      ? 'WhatsApp'
      : ticket.replies_via === 'email'
        ? 'email'
        : null;
  return (
    <div className="flex flex-col gap-2 border-t border-border pt-3">
      <h3 className="text-sm font-semibold">With the client</h3>
      {ticket.rating ? (
        <p
          className={`self-start rounded-full px-3 py-1 text-sm font-semibold ${ratingWords[ticket.rating.value].tone}`}
        >
          {ratingWords[ticket.rating.value].face} They rated it{' '}
          {ratingWords[ticket.rating.value].label.toLowerCase()}
          {ticket.rating.comment ? `: “${ticket.rating.comment}”` : ''}
        </p>
      ) : null}
      <ol className="flex flex-col gap-2">
        {(ticket.messages ?? []).map((m, i) => (
          <li
            key={i}
            className={`max-w-[85%] rounded-lg px-3 py-2 text-sm ${m.from === 'staff' ? 'self-end bg-brand/10' : 'self-start bg-background'}`}
          >
            <p className="mb-0.5 text-xs text-text-muted">
              {m.author} ·{' '}
              {new Date(m.at).toLocaleString('en-ZA', {
                day: 'numeric',
                month: 'short',
                hour: '2-digit',
                minute: '2-digit',
              })}
              {m.from === 'staff' && m.via
                ? ` · sent by ${m.via === 'whatsapp' ? 'WhatsApp' : m.via}`
                : m.from === 'client' && (m.via === 'email' || m.via === 'whatsapp')
                  ? ` · by ${m.via === 'whatsapp' ? 'WhatsApp' : 'email'}`
                  : ''}
            </p>
            {m.body ? <p className="whitespace-pre-wrap">{m.body}</p> : null}
            <MessagePhotos photos={m.photos} />
          </li>
        ))}
        {(ticket.messages ?? []).length === 0 ? (
          <li className="text-sm text-text-muted">No messages with the client yet.</li>
        ) : null}
      </ol>
      {via ? (
        <div className="flex flex-col gap-2">
          <label className="flex flex-col gap-1 text-sm font-medium">
            Answer the client (by {via})
            <textarea
              value={body}
              onChange={(e) => setBody(e.target.value)}
              rows={3}
              maxLength={8000}
              className="rounded-md border border-border bg-background px-3 py-2"
            />
          </label>
          <Button
            type="button"
            onClick={() => void send()}
            loading={act.busy}
            disabled={!body.trim()}
            className="self-start"
          >
            <Send aria-hidden className="h-4 w-4" /> Send to the client
          </Button>
        </div>
      ) : (
        <p className="text-xs text-text-muted">
          We don’t have an email or WhatsApp for whoever asked. Add their email to answer them here.
        </p>
      )}
      <FormMessage message={act.message} />
    </div>
  );
}

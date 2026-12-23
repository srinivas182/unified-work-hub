import { useState } from 'react';
import { Send } from 'lucide-react';
import { Button } from '../../components/ui';
import type { OrderMessage } from '../../lib/purchasing';

/** Messages about an order between the company and the supplier, newest last, with a reply box. */
export function OrderThread({
  messages,
  canWrite,
  busy,
  onSend,
  error,
  ourSide,
  placeholder,
  title = 'Messages',
}: {
  messages: OrderMessage[];
  canWrite: boolean;
  busy: boolean;
  onSend: (body: string) => Promise<boolean>;
  error?: string | undefined;
  ourSide: 'staff' | 'supplier';
  placeholder: string;
  title?: string;
}) {
  const [body, setBody] = useState('');
  return (
    <section
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
      aria-label={title}
    >
      <h2 className="font-semibold">{title}</h2>
      {messages.length === 0 ? <p className="text-sm text-text-muted">No messages yet.</p> : null}
      <ol className="flex flex-col gap-2">
        {messages.map((m, i) => {
          const mine = m.from === ourSide;
          return (
            <li
              key={i}
              className={`max-w-[85%] rounded-lg px-3 py-2 text-sm ${mine ? 'self-end bg-brand/10' : 'self-start bg-background'}`}
            >
              <p className="text-xs text-text-muted">
                {m.author} ·{' '}
                {new Date(m.at).toLocaleString('en-ZA', {
                  day: 'numeric',
                  month: 'short',
                  hour: '2-digit',
                  minute: '2-digit',
                })}
              </p>
              <p className="whitespace-pre-wrap">{m.body}</p>
            </li>
          );
        })}
      </ol>
      {canWrite ? (
        <form
          className="flex flex-col gap-2"
          onSubmit={(e) => {
            e.preventDefault();
            if (!body.trim()) return;
            void onSend(body).then((ok) => ok && setBody(''));
          }}
        >
          <label className="sr-only" htmlFor="order-message">
            Message
          </label>
          <textarea
            id="order-message"
            value={body}
            onChange={(e) => setBody(e.target.value)}
            rows={2}
            maxLength={4000}
            placeholder={placeholder}
            className="rounded-md border border-border bg-background px-3 py-2"
          />
          {error ? (
            <p role="alert" className="text-sm text-danger">
              {error}
            </p>
          ) : null}
          <Button
            type="submit"
            variant="secondary"
            loading={busy}
            disabled={!body.trim()}
            className="self-start"
          >
            <Send aria-hidden className="h-4 w-4" /> Send
          </Button>
        </form>
      ) : null}
    </section>
  );
}

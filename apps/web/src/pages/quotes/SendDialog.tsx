import { useState } from 'react';
import { Link } from 'react-router';
import { Check, Copy, Link2, Mail, MessageCircle, X } from 'lucide-react';
import { Button } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { money, sendJson, type Quote } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { useKeepTyping } from '../../lib/useKeepTyping';

type Channel = 'email' | 'whatsapp' | 'link';

/**
 * Send a quote (Sprint 22B): by email with the PDF, by WhatsApp with Accept
 * and Call me buttons, or as a link to paste anywhere. The client's page lets
 * them accept or decline.
 */
export function SendDialog({
  quote,
  onClose,
  onSent,
  kind = 'quote',
}: {
  quote: Pick<Quote, 'id' | 'number' | 'bill_to' | 'totals'>;
  onClose: () => void;
  /** The quote (or invoice) as it now stands. */
  onSent: (doc: never) => void;
  kind?: 'quote' | 'invoice';
}) {
  const keep = useKeepTyping(onClose); // a stray tap outside doesn't lose typing
  const noun = kind === 'invoice' ? 'invoice' : 'quote';
  const [channel, setChannel] = useState<Channel>(
    quote.bill_to.email ? 'email' : quote.bill_to.phone ? 'whatsapp' : 'email',
  );
  const [to, setTo] = useState<Record<Channel, string>>({
    email: quote.bill_to.email ?? '',
    whatsapp: quote.bill_to.phone ?? '',
    link: '',
  });
  const [message, setMessage] = useState('');
  const [done, setDone] = useState<{ url: string; channel: Channel }>();
  const [copied, setCopied] = useState(false);
  const form = useSubmit();

  async function send() {
    const res = await form.run(() =>
      sendJson<{ data: { quote?: Quote; invoice?: unknown; url: string } }>(
        'POST',
        `billing/${noun}s/${quote.id}/send`,
        {
          channel,
          ...(channel === 'link' ? {} : { to: to[channel].trim() }),
          ...(message.trim() ? { message: message.trim() } : {}),
        },
      ),
    );
    if (res) {
      onSent((res.data.quote ?? res.data.invoice) as never);
      setDone({ url: res.data.url, channel });
    }
  }

  async function copy(url: string) {
    await navigator.clipboard?.writeText(url).catch(() => undefined);
    setCopied(true);
  }

  const choices: { key: Channel; label: string; icon: typeof Mail }[] = [
    { key: 'email', label: 'Email', icon: Mail },
    { key: 'whatsapp', label: 'WhatsApp', icon: MessageCircle },
    { key: 'link', label: 'Copy a link', icon: Link2 },
  ];

  return (
    <div
      className="fixed inset-0 z-40 flex items-center justify-center bg-black/30 p-4 print:hidden"
      onClick={keep.closeUnlessTyped}
    >
      <section
        role="dialog"
        {...keep.watch}
        aria-modal="true"
        aria-label={`Send ${noun} ${quote.number}`}
        className="flex w-full max-w-lg flex-col gap-4 rounded-lg bg-background p-5 shadow-xl"
        onClick={(e) => e.stopPropagation()}
      >
        <header className="flex items-start gap-2">
          <div className="flex-1">
            <h2 className="text-lg font-semibold">
              Send {noun} {quote.number}
            </h2>
            <p className="text-sm text-text-muted">
              {quote.bill_to.name ?? 'The client'} · {money(quote.totals.total_minor)}
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close"
            className="rounded p-1 hover:bg-surface"
          >
            <X aria-hidden className="h-5 w-5" />
          </button>
        </header>

        {done ? (
          <div className="flex flex-col gap-3 text-sm">
            <p
              role="status"
              className="flex items-center gap-2 rounded-md bg-emerald-50 p-3 text-emerald-800"
            >
              <Check aria-hidden className="h-4 w-4" />
              {done.channel === 'email'
                ? `Sent to ${to.email}, with the PDF attached.`
                : done.channel === 'whatsapp'
                  ? `Sent on WhatsApp to ${to.whatsapp}${kind === 'quote' ? ', with Accept and Call me buttons' : ', with the link to pay'}.`
                  : 'Here’s the client’s link. Paste it anywhere.'}
            </p>
            <div className="flex gap-2">
              <input
                readOnly
                value={done.url}
                aria-label="Client’s link"
                className="min-h-10 flex-1 rounded-md border border-border bg-surface px-2 text-xs"
              />
              <Button type="button" variant="secondary" onClick={() => void copy(done.url)}>
                <Copy aria-hidden className="h-4 w-4" /> {copied ? 'Copied' : 'Copy'}
              </Button>
            </div>
            <p className="text-text-muted">
              {kind === 'quote'
                ? 'You’ll hear when they open it, accept it or decline it.'
                : 'You’ll hear when they pay online.'}
            </p>
            <div>
              <Button type="button" onClick={onClose}>
                Done
              </Button>
            </div>
          </div>
        ) : (
          <>
            <div role="radiogroup" aria-label="How to send" className="grid grid-cols-3 gap-2">
              {choices.map((c) => (
                <button
                  key={c.key}
                  type="button"
                  role="radio"
                  aria-checked={channel === c.key}
                  onClick={() => setChannel(c.key)}
                  className={`flex min-h-16 flex-col items-center justify-center gap-1 rounded-lg border text-sm ${channel === c.key ? 'border-brand bg-brand/10 font-semibold text-brand' : 'border-border'}`}
                >
                  <c.icon aria-hidden className="h-5 w-5" /> {c.label}
                </button>
              ))}
            </div>
            {channel !== 'link' ? (
              <label className="flex flex-col gap-1 text-sm">
                <span>{channel === 'email' ? 'Their email' : 'Their cell number'}</span>
                <input
                  type={channel === 'email' ? 'email' : 'tel'}
                  value={to[channel]}
                  onChange={(e) => setTo((t) => ({ ...t, [channel]: e.target.value }))}
                  placeholder={channel === 'email' ? 'name@company.co.za' : '082 555 0142'}
                  className="min-h-10 rounded-md border border-border bg-surface px-2"
                />
                {form.fieldErrors.to ? (
                  <span className="text-xs text-danger">{form.fieldErrors.to}</span>
                ) : null}
              </label>
            ) : (
              <p className="text-sm text-text-muted">
                Make a personal link to paste into your own email or chat. It opens the quote, and
                they can accept it there.
              </p>
            )}
            {channel !== 'link' ? (
              <label className="flex flex-col gap-1 text-sm">
                <span>A short message (optional)</span>
                <textarea
                  value={message}
                  onChange={(e) => setMessage(e.target.value)}
                  rows={3}
                  placeholder={
                    kind === 'quote'
                      ? 'Thanks for your time on Monday. Here’s the quote we discussed.'
                      : 'Thank you for your business. Here’s the invoice for the work.'
                  }
                  className="rounded-md border border-border bg-surface p-2"
                />
              </label>
            ) : null}
            {channel === 'whatsapp' ? (
              <p className="text-xs text-text-muted">
                Goes from your WhatsApp number on the{' '}
                <Link to="/settings/integrations" className="underline">
                  Integrations
                </Link>{' '}
                page,{' '}
                {kind === 'quote'
                  ? 'with “Accept quote” and “Call me” buttons.'
                  : 'with the link to view and pay.'}
              </p>
            ) : null}
            <FormMessage message={form.message} />
            <div className="flex gap-2">
              <Button
                type="button"
                onClick={() => void send()}
                loading={form.busy}
                disabled={channel !== 'link' && to[channel].trim() === ''}
              >
                {channel === 'link' ? 'Make the link' : 'Send'}
              </Button>
              <Button type="button" variant="ghost" onClick={onClose}>
                Cancel
              </Button>
            </div>
          </>
        )}
      </section>
    </div>
  );
}

import { useState } from 'react';
import { Link } from 'react-router';
import { Bot, Loader2, Send, X } from 'lucide-react';
import { useSubmit } from '../lib/forms';
import { FormMessage } from '../pages/auth/AuthLayout';
import { hq } from './client';

interface Turn {
  role: 'person' | 'buddy';
  text: string;
  links?: { label: string; to: string }[];
}

/** The HQ assistant (Sprint 47B-2): ask about customers, cells and health; it looks things up and never changes anything. */
export function HqBuddy() {
  const [open, setOpen] = useState(false);
  const [turns, setTurns] = useState<Turn[]>([]);
  const [text, setText] = useState('');
  const form = useSubmit();

  async function send() {
    const said = text.trim();
    if (!said) return;
    setText('');
    const history = turns.map(({ role, text: t }) => ({ role, text: t }));
    setTurns((t) => [...t, { role: 'person', text: said }]);
    const r = await form.run(() =>
      hq<{ data: { reply: string; links: { label: string; to: string }[] } }>('POST', 'buddy', {
        text: said,
        history,
      }),
    );
    if (r) setTurns((t) => [...t, { role: 'buddy', text: r.data.reply, links: r.data.links }]);
  }

  return (
    <>
      <button
        type="button"
        aria-expanded={open}
        onClick={() => setOpen((v) => !v)}
        className="fixed right-6 bottom-6 z-40 flex h-12 items-center gap-2 rounded-full bg-brand px-5 font-semibold text-brand-contrast shadow-lg"
      >
        <Bot aria-hidden className="h-5 w-5" /> Ask HQ
      </button>
      {open ? (
        <aside
          aria-label="HQ assistant"
          className="fixed right-6 bottom-22 z-50 flex max-h-[70vh] w-96 flex-col gap-3 rounded-lg border border-border bg-surface p-4 text-sm shadow-xl"
        >
          <div className="flex items-center gap-2">
            <p className="flex-1 font-semibold">
              HQ assistant{' '}
              <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-700 uppercase">
                AI
              </span>
            </p>
            <button
              type="button"
              aria-label="Close"
              onClick={() => setOpen(false)}
              className="flex h-8 w-8 items-center justify-center rounded-md hover:bg-slate-100"
            >
              <X aria-hidden className="h-4 w-4" />
            </button>
          </div>
          <p className="text-xs text-text-muted">
            Looks things up for you. Changes are made on their pages.
          </p>
          <div
            role="log"
            aria-label="Conversation with the HQ assistant"
            className="flex min-h-24 flex-col gap-2 overflow-y-auto"
          >
            {turns.length === 0 ? (
              <p className="text-text-muted">
                Try: “Which shared cells are nearly full?” or “How is Mzansi Bank doing?”
              </p>
            ) : null}
            {turns.map((t, i) => (
              <div
                key={i}
                className={`flex flex-col gap-1 ${t.role === 'person' ? 'items-end' : 'items-start'}`}
              >
                <p
                  className={`max-w-[90%] rounded-2xl px-3 py-2 whitespace-pre-wrap ${t.role === 'person' ? 'bg-brand text-brand-contrast' : 'bg-slate-100'}`}
                >
                  {t.text}
                </p>
                {(t.links ?? []).map((l) => (
                  <Link
                    key={l.to}
                    to={l.to}
                    onClick={() => setOpen(false)}
                    className="text-xs font-semibold text-brand underline"
                  >
                    {l.label}
                  </Link>
                ))}
              </div>
            ))}
            {form.busy ? (
              <p className="flex items-center gap-1.5 text-text-muted">
                <Loader2 aria-hidden className="h-4 w-4 animate-spin" /> Looking…
              </p>
            ) : null}
          </div>
          <FormMessage message={form.message} />
          <form
            className="flex gap-2"
            onSubmit={(e) => {
              e.preventDefault();
              void send();
            }}
          >
            <input
              aria-label="Ask the HQ assistant"
              value={text}
              onChange={(e) => setText(e.target.value)}
              className="min-h-10 flex-1 rounded-md border border-border bg-surface px-3"
            />
            <button
              type="submit"
              aria-label="Send"
              disabled={!text.trim() || form.busy}
              className="flex h-10 w-10 items-center justify-center rounded-md bg-brand text-brand-contrast disabled:opacity-50"
            >
              <Send aria-hidden className="h-4 w-4" />
            </button>
          </form>
        </aside>
      ) : null}
    </>
  );
}

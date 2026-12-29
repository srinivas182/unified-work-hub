import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { CalendarDays, MessageCircle, Send, Sparkles, X } from 'lucide-react';
import { api, unwrap } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { waLink } from '../../lib/whatsapp';
import { FormMessage } from '../auth/AuthLayout';
import { useHumanCheck } from '../../lib/humanCheck';

type Suggest = 'build' | 'demo' | 'whatsapp';

interface Turn {
  role: 'visitor' | 'bot';
  text: string;
  covered?: boolean;
  suggest?: Suggest[];
}

interface Reply {
  answer: string | null;
  sources: string[];
  covered: boolean;
  suggest: Suggest[];
}

const firstQuestions = [
  'Is there a free trial?',
  'Does it work with WhatsApp?',
  'How much does it cost?',
  'Is my data kept in line with POPIA?',
];

const notCovered =
  'I don’t have an answer for that yet, and I won’t guess. A person can answer it on WhatsApp, or you can book a short demo.';

/**
 * The website bot (Sprint 30E, ADR-0081): answers only from our own answers
 * and prices, says when it doesn't know, and offers "build my hub", a demo or
 * a person on WhatsApp.
 */
export function WebsiteBot({ whatsapp }: { whatsapp?: { number: string; hours: string } | null }) {
  const [open, setOpen] = useState(false);
  const [turns, setTurns] = useState<Turn[]>([
    {
      role: 'bot',
      text: 'Hi! Ask me anything about Unified Work Hub. I only answer from our own pages, so if I don’t know, I’ll say so.',
    },
  ]);
  const [text, setText] = useState('');
  const [busy, setBusy] = useState(false);
  const [booking, setBooking] = useState(false);
  const end = useRef<HTMLDivElement>(null);

  useEffect(() => {
    end.current?.scrollIntoView?.({ block: 'end' });
  }, [turns, booking]);

  // "Book a demo" buttons on the website open the assistant straight at the booking form (Sprint 55A).
  useEffect(() => {
    const open = () => {
      setOpen(true);
      setBooking(true);
    };
    window.addEventListener('uwh:book-demo', open);
    return () => window.removeEventListener('uwh:book-demo', open);
  }, []);

  async function ask(question: string) {
    const q = question.trim();
    if (q.length < 2 || busy) return;
    const history = turns.slice(1).map(({ role, text }) => ({ role, text }));
    setTurns((t) => [...t, { role: 'visitor', text: q }]);
    setText('');
    setBusy(true);
    try {
      const r = unwrap(await api.POST('/website/ask', { body: { question: q, history } as never }))
        .data as unknown as Reply;
      setTurns((t) => [
        ...t,
        { role: 'bot', text: r.answer ?? notCovered, covered: r.covered, suggest: r.suggest },
      ]);
    } catch {
      setTurns((t) => [
        ...t,
        {
          role: 'bot',
          text: 'I can’t answer right now. Try again in a minute, or ask us on WhatsApp.',
          suggest: ['whatsapp'],
        },
      ]);
    } finally {
      setBusy(false);
    }
  }

  const lastQuestion = [...turns].reverse().find((t) => t.role === 'visitor')?.text;

  return (
    <>
      {open ? (
        <section
          role="dialog"
          aria-label="Ask about Unified Work Hub"
          className="fixed right-4 bottom-24 z-30 flex max-h-[min(36rem,calc(100vh-8rem))] w-[22rem] max-w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-2xl border border-border bg-surface shadow-2xl"
        >
          <header className="flex items-center gap-2 bg-brand px-4 py-3 text-brand-contrast">
            <Sparkles aria-hidden className="h-5 w-5" />
            <div className="min-w-0 flex-1">
              <p className="font-semibold">Questions?</p>
              <p className="text-xs opacity-90">
                Answers from our own pages{whatsapp ? ' · people on WhatsApp' : ''}
              </p>
            </div>
            <button
              type="button"
              aria-label="Close"
              onClick={() => setOpen(false)}
              className="grid h-9 w-9 place-items-center rounded-md hover:bg-white/15"
            >
              <X aria-hidden className="h-5 w-5" />
            </button>
          </header>
          <div
            className="flex flex-1 flex-col gap-2 overflow-y-auto p-3 text-sm"
            aria-live="polite"
          >
            {turns.map((t, i) => (
              <div key={i} className="flex flex-col gap-1.5">
                <p
                  className={`max-w-[85%] rounded-2xl px-3 py-2 whitespace-pre-wrap ${t.role === 'visitor' ? 'self-end bg-brand text-brand-contrast' : 'self-start bg-slate-100 dark:bg-slate-800'}`}
                >
                  {t.text}
                </p>
                {t.role === 'bot' && t.suggest && t.suggest.length > 0 ? (
                  <div className="flex flex-wrap gap-1.5">
                    {t.suggest.includes('build') ? (
                      <Link
                        to="/build"
                        className="rounded-full border border-brand px-3 py-1 text-xs font-semibold text-brand"
                      >
                        Build my hub, free
                      </Link>
                    ) : null}
                    {t.suggest.includes('demo') ? (
                      <button
                        type="button"
                        onClick={() => setBooking(true)}
                        className="rounded-full border border-brand px-3 py-1 text-xs font-semibold text-brand"
                      >
                        Book a demo
                      </button>
                    ) : null}
                    {t.suggest.includes('whatsapp') && whatsapp ? (
                      <a
                        href={waLink(
                          whatsapp.number,
                          lastQuestion
                            ? `Hi, I asked on your website: “${lastQuestion}”`
                            : 'Hi, I’d like to know more about Unified Work Hub.',
                        )}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="inline-flex items-center gap-1 rounded-full bg-[#25D366] px-3 py-1 text-xs font-semibold text-white"
                      >
                        <MessageCircle aria-hidden className="h-3.5 w-3.5" /> Ask a person
                      </a>
                    ) : null}
                  </div>
                ) : null}
              </div>
            ))}
            {turns.length === 1 ? (
              <div className="flex flex-wrap gap-1.5">
                {firstQuestions.map((q) => (
                  <button
                    key={q}
                    type="button"
                    onClick={() => void ask(q)}
                    className="rounded-full border border-border px-3 py-1 text-xs hover:border-brand"
                  >
                    {q}
                  </button>
                ))}
              </div>
            ) : null}
            {busy ? (
              <p className="self-start rounded-2xl bg-slate-100 px-3 py-2 text-text-muted dark:bg-slate-800">
                …
              </p>
            ) : null}
            {booking ? (
              <DemoForm
                onDone={(m) => setTurns((t) => [...t, { role: 'bot', text: m }])}
                onClose={() => setBooking(false)}
              />
            ) : null}
            <div ref={end} />
          </div>
          <form
            onSubmit={(e) => {
              e.preventDefault();
              void ask(text);
            }}
            className="flex items-center gap-2 border-t border-border p-2"
          >
            <input
              aria-label="Your question"
              value={text}
              onChange={(e) => setText(e.target.value)}
              maxLength={500}
              placeholder="Type a question"
              className="min-h-10 min-w-0 flex-1 rounded-md border border-border bg-surface px-3 text-sm"
            />
            <button
              type="submit"
              aria-label="Send"
              disabled={busy || text.trim().length < 2}
              className="grid h-10 w-10 place-items-center rounded-md bg-brand text-brand-contrast disabled:opacity-50"
            >
              <Send aria-hidden className="h-4 w-4" />
            </button>
          </form>
          <p className="flex items-center gap-4 border-t border-border px-3 py-2 text-xs text-text-muted">
            <button
              type="button"
              onClick={() => setBooking(true)}
              className="inline-flex items-center gap-1 whitespace-nowrap underline"
            >
              <CalendarDays aria-hidden className="h-3.5 w-3.5" /> Book a demo
            </button>
            {whatsapp ? (
              <a
                href={waLink(whatsapp.number, 'Hi, I’d like to know more about Unified Work Hub.')}
                target="_blank"
                rel="noopener noreferrer"
                className="inline-flex items-center gap-1 whitespace-nowrap underline"
              >
                <MessageCircle aria-hidden className="h-3.5 w-3.5" /> WhatsApp us
              </a>
            ) : null}
          </p>
        </section>
      ) : null}
      <button
        type="button"
        aria-label={open ? 'Close questions' : 'Questions? Ask us'}
        aria-expanded={open}
        onClick={() => setOpen((v) => !v)}
        className="fixed right-5 bottom-5 z-30 flex h-14 items-center gap-2 rounded-full bg-brand px-5 font-semibold text-brand-contrast shadow-lg"
      >
        {open ? (
          <X aria-hidden className="h-6 w-6" />
        ) : (
          <MessageCircle aria-hidden className="h-6 w-6" />
        )}
        <span className="hidden sm:inline">{open ? 'Close' : 'Questions?'}</span>
      </button>
    </>
  );
}

/** Book a demo: a working day, morning or afternoon, and how to reach you. No account. */
function DemoForm({ onDone, onClose }: { onDone: (message: string) => void; onClose: () => void }) {
  const form = useSubmit();
  const days = useQuery({
    queryKey: ['demo-days'],
    queryFn: () => getJson<{ data: { day: string; label: string }[] }>('website/demo-days'),
  });
  const [day, setDay] = useState('');
  const [part, setPart] = useState<'morning' | 'afternoon'>('morning');
  const check = useHumanCheck(form);
  const chosen = day || days.data?.data[0]?.day || '';

  async function send(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const contact = String(data.get('contact') ?? '').trim();
    const isEmail = contact.includes('@');
    const r = await form.run(async () =>
      unwrap(
        await api.POST('/website/demo-request', {
          body: {
            name: String(data.get('name') ?? '').trim(),
            email: isEmail ? contact : null,
            phone: isEmail ? null : contact.replace(/[\s-]/g, '').replace(/^0/, '+27'),
            company: String(data.get('company') ?? '').trim() || null,
            day: chosen,
            part,
            note: null,
            website: String(data.get('website') ?? ''),
            ...check.body,
          } as never,
        }),
      ),
    );
    if (r) {
      onDone((r as unknown as { message: string }).message);
      onClose();
    }
  }

  return (
    <form
      aria-label="Book a demo"
      onSubmit={(e) => void send(e)}
      className="flex flex-col gap-2 rounded-xl border border-border p-3"
    >
      <p className="font-semibold">Book a 20-minute demo</p>
      <div role="radiogroup" aria-label="Day" className="flex flex-wrap gap-1.5">
        {(days.data?.data ?? []).map((d) => (
          <button
            key={d.day}
            type="button"
            role="radio"
            aria-checked={chosen === d.day}
            onClick={() => setDay(d.day)}
            className={`rounded-md border px-2 py-1 text-xs ${chosen === d.day ? 'border-brand bg-brand text-brand-contrast' : 'border-border'}`}
          >
            {d.label}
          </button>
        ))}
      </div>
      <div role="radiogroup" aria-label="Time" className="flex gap-1.5">
        {(['morning', 'afternoon'] as const).map((p) => (
          <button
            key={p}
            type="button"
            role="radio"
            aria-checked={part === p}
            onClick={() => setPart(p)}
            className={`flex-1 rounded-md border px-2 py-1 text-xs ${part === p ? 'border-brand bg-brand text-brand-contrast' : 'border-border'}`}
          >
            {p === 'morning' ? 'Morning (9–12)' : 'Afternoon (13–16)'}
          </button>
        ))}
      </div>
      <input
        name="name"
        aria-label="Your name"
        required
        minLength={2}
        placeholder="Your name"
        className="min-h-10 rounded-md border border-border bg-surface px-2"
      />
      <input
        name="contact"
        aria-label="Email or cell number"
        required
        placeholder="Email or cell number"
        className="min-h-10 rounded-md border border-border bg-surface px-2"
      />
      <input
        name="company"
        aria-label="Business name (optional)"
        placeholder="Business name (optional)"
        className="min-h-10 rounded-md border border-border bg-surface px-2"
      />
      <input
        name="website"
        tabIndex={-1}
        autoComplete="off"
        aria-hidden
        className="hidden"
        defaultValue=""
      />
      <FormMessage
        message={
          form.message ?? form.fieldErrors.email ?? form.fieldErrors.phone ?? form.fieldErrors.name
        }
      />
      {check.widget}
      <div className="flex gap-2">
        <button
          type="submit"
          disabled={form.busy || !chosen || check.waiting}
          className="min-h-10 flex-1 rounded-md bg-brand px-3 text-sm font-semibold text-brand-contrast disabled:opacity-50"
        >
          Book it
        </button>
        <button
          type="button"
          onClick={onClose}
          className="min-h-10 rounded-md border border-border px-3 text-sm"
        >
          Not now
        </button>
      </div>
      <p className="text-xs text-text-muted">
        We use these details only to arrange the demo, and delete them 90 days after.
      </p>
    </form>
  );
}

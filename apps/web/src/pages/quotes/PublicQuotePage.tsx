import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Download, XCircle } from 'lucide-react';
import { Button } from '../../components/ui';
import { apiOrigin } from '../../lib/api';
import { getJson } from '../../lib/jobs';
import { formatQuantity, money, sendJson, totalsFor, type PublicQuote } from '../../lib/quotes';

/**
 * The client's quote page (Sprint 22B): made for a phone. They see the quote
 * as it was written, tick any optional extras (the total follows), and accept
 * with their typed name, or decline with a reason.
 */
export function PublicQuotePage() {
  const { token = '' } = useParams();
  const queryClient = useQueryClient();
  const quote = useQuery({
    queryKey: ['public-quote', token],
    queryFn: async () => (await getJson<{ data: PublicQuote }>(`quote-links/${token}`)).data,
    retry: false,
    staleTime: Infinity,
  });

  if (quote.isLoading)
    return (
      <Shell>
        <p className="text-sm text-slate-500">Opening the quote…</p>
      </Shell>
    );
  if (!quote.data) {
    return (
      <Shell>
        <div className="rounded-lg bg-white p-6 text-center shadow-sm">
          <h1 className="text-lg font-semibold">This link doesn’t work</h1>
          <p className="mt-1 text-sm text-slate-600">
            Check the message you received, or ask whoever sent the quote for a new link.
          </p>
        </div>
      </Shell>
    );
  }
  return (
    <Shell>
      <Quote
        token={token}
        q={quote.data}
        onAnswered={(q) => queryClient.setQueryData(['public-quote', token], q)}
      />
    </Shell>
  );
}

function Shell({ children }: { children: React.ReactNode }) {
  return (
    <main className="min-h-dvh bg-slate-100 px-3 py-6 text-slate-900 sm:py-10">
      {<div className="mx-auto flex max-w-3xl flex-col gap-4">{children}</div>}
    </main>
  );
}

function Quote({
  token,
  q,
  onAnswered,
}: {
  token: string;
  q: PublicQuote;
  onAnswered: (q: PublicQuote) => void;
}) {
  const open = q.status === 'sent' && !q.expired;
  const [chosen, setChosen] = useState<string[]>(() =>
    q.lines.filter((l) => l.optional && l.selected).map((l) => l.id),
  );
  const lines = useMemo(
    () =>
      q.lines.map((l) => ({
        ...l,
        key: l.id,
        selected: l.optional ? chosen.includes(l.id) : true,
      })),
    [q.lines, chosen],
  );
  const totals = open
    ? totalsFor(lines, q.vat_registered, q.prices_include_vat, q.vat_rate_bp)
    : q.totals;
  const c = q.company;

  return (
    <>
      {q.status === 'accepted' && q.answered ? (
        <p
          role="status"
          className="flex items-center gap-2 rounded-lg bg-emerald-50 p-4 text-emerald-800"
        >
          <CheckCircle2 aria-hidden className="h-5 w-5" /> Accepted by {q.answered.by}. Thank you,{' '}
          {c.name} will be in touch.
        </p>
      ) : null}
      {q.status === 'declined' ? (
        <p
          role="status"
          className="flex items-center gap-2 rounded-lg bg-rose-50 p-4 text-rose-800"
        >
          <XCircle aria-hidden className="h-5 w-5" /> You declined this quote. Thank you for letting{' '}
          {c.name} know.
        </p>
      ) : null}
      {q.expired ? (
        <p role="status" className="rounded-lg bg-amber-50 p-4 text-amber-900">
          This quote expired on {q.valid_until ? longDate(q.valid_until) : 'its last day'}. Ask{' '}
          {c.name} for a new one.
        </p>
      ) : null}

      <article
        aria-label={`Quote ${q.number}`}
        className="rounded-lg bg-white p-5 shadow-sm sm:p-8"
      >
        <header
          className="flex flex-wrap items-start justify-between gap-4 border-b-4 pb-4"
          style={{ borderColor: c.color }}
        >
          <div className="flex gap-3">
            {c.logo_url ? (
              <img src={c.logo_url} alt="" className="h-12 w-12 rounded object-contain" />
            ) : (
              <span
                aria-hidden
                className="flex h-12 w-12 items-center justify-center rounded text-xl font-bold text-white"
                style={{ background: c.color }}
              >
                {c.name.slice(0, 1)}
              </span>
            )}
            <div className="text-sm leading-5">
              <p className="text-base font-bold">{c.name}</p>
              {c.address ? <p className="whitespace-pre-line text-slate-600">{c.address}</p> : null}
              {c.vat_number ? <p className="text-slate-600">VAT no. {c.vat_number}</p> : null}
              {[c.email, c.phone].some(Boolean) ? (
                <p className="text-slate-600">{[c.email, c.phone].filter(Boolean).join(' · ')}</p>
              ) : null}
            </div>
          </div>
          <div className="text-right text-sm">
            <p className="text-2xl font-bold" style={{ color: c.color }}>
              QUOTE
            </p>
            <p className="font-mono text-slate-600">{q.number}</p>
            <p className="text-slate-600">{longDate(q.issued_on)}</p>
            {q.valid_until ? (
              <p className="text-slate-600">Valid until {longDate(q.valid_until)}</p>
            ) : null}
          </div>
        </header>

        <section className="grid gap-4 py-4 text-sm sm:grid-cols-2">
          <div>
            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">For</p>
            <p className="font-semibold">{q.bill_to.name}</p>
            {q.bill_to.address ? (
              <p className="whitespace-pre-line text-slate-600">{q.bill_to.address}</p>
            ) : null}
          </div>
          {q.title ? (
            <div>
              <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">About</p>
              <p className="font-semibold">{q.title}</p>
            </div>
          ) : null}
        </section>

        <ul className="divide-y divide-slate-100 border-y border-slate-200 text-sm">
          {lines.map((l) =>
            l.kind === 'heading' ? (
              <li key={l.id} className="pt-4 pb-1 font-bold uppercase tracking-wide">
                {l.description}
              </li>
            ) : (
              <li
                key={l.id}
                className={`flex items-start gap-3 py-3 ${l.optional && !l.selected ? 'text-slate-500' : ''}`}
              >
                {l.optional ? (
                  <input
                    type="checkbox"
                    aria-label={`Add ${l.description}`}
                    checked={l.selected}
                    disabled={!open}
                    onChange={(e) =>
                      setChosen((ids) =>
                        e.target.checked ? [...ids, l.id] : ids.filter((x) => x !== l.id),
                      )
                    }
                    className="mt-1 h-5 w-5"
                  />
                ) : null}
                <span className="flex-1">
                  <span className="block whitespace-pre-line">{l.description}</span>
                  <span className="text-xs text-slate-500">
                    {formatQuantity(l.quantity_milli)}
                    {l.unit
                      ? ` ${l.unit}${l.quantity_milli !== 1000 && !l.unit.endsWith('s') ? 's' : ''}`
                      : ''}{' '}
                    × {money(l.unit_price_minor)}
                    {l.discount_bp ? ` · ${l.discount_bp / 100}% off` : ''}
                    {q.vat_registered && l.vat_code !== 'standard'
                      ? ` · ${l.vat_code === 'zero' ? 'zero-rated' : 'VAT exempt'}`
                      : ''}
                  </span>
                  {l.optional ? (
                    <span className="mt-0.5 block text-xs font-semibold text-sky-700">
                      {l.selected ? 'Optional extra: added' : 'Optional extra: tick to add'}
                    </span>
                  ) : null}
                </span>
                <span className="font-medium tabular-nums">
                  {money(q.prices_include_vat || !q.vat_registered ? l.total_minor : l.net_minor)}
                </span>
              </li>
            ),
          )}
        </ul>

        <section className="mt-4 flex flex-col items-end gap-1 text-sm">
          <Row
            label={q.vat_registered ? 'Total before VAT' : 'Subtotal'}
            value={totals.subtotal_minor}
          />
          {q.vat_registered ? (
            <Row label={`VAT ${q.vat_rate_bp / 100}%`} value={totals.vat_minor} />
          ) : null}
          <div
            className="mt-1 flex w-64 justify-between border-t-2 pt-2 text-lg font-bold"
            style={{ borderColor: c.color }}
          >
            <span>Total</span>
            <span className="tabular-nums">{money(totals.total_minor)}</span>
          </div>
        </section>

        {q.notes || q.terms ? (
          <section className="mt-6 grid gap-4 text-sm sm:grid-cols-2">
            {q.notes ? (
              <div>
                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                  Notes
                </p>
                <p className="whitespace-pre-line">{q.notes}</p>
              </div>
            ) : null}
            {q.terms ? (
              <div>
                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                  Terms
                </p>
                <p className="whitespace-pre-line">{q.terms}</p>
              </div>
            ) : null}
          </section>
        ) : null}
        <a
          href={`${apiOrigin}/api/v1/quote-links/${token}/pdf`}
          className="mt-6 inline-flex items-center gap-1 text-sm text-slate-600 underline"
        >
          <Download aria-hidden className="h-4 w-4" /> Download the PDF
        </a>
      </article>

      {open ? (
        <Answer
          token={token}
          q={q}
          chosen={chosen}
          color={c.color}
          total={totals.total_minor}
          onAnswered={onAnswered}
        />
      ) : null}
      <Questions token={token} q={q} onChange={onAnswered} />
    </>
  );
}

/** "Questions about this quote?": the client asks, the company answers by email (Sprint 23C). */
function Questions({
  token,
  q,
  onChange,
}: {
  token: string;
  q: PublicQuote;
  onChange: (q: PublicQuote) => void;
}) {
  const [name, setName] = useState(q.bill_to.name ?? '');
  const [body, setBody] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  async function ask(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true);
    setError(undefined);
    try {
      const res = await sendJson<{ data: PublicQuote }>('POST', `quote-links/${token}/questions`, {
        name,
        body,
      });
      onChange(res.data);
      setBody('');
    } catch (err) {
      setError((err as { detail?: string }).detail ?? 'That didn’t send. Try again.');
    } finally {
      setBusy(false);
    }
  }
  const messages = q.messages ?? [];
  return (
    <section aria-label="Questions" className="rounded-xl bg-white p-4 shadow-sm sm:p-6">
      <h2 className="font-semibold">Questions about this quote?</h2>
      {messages.length ? (
        <ol className="mt-3 flex flex-col gap-2">
          {messages.map((m, i) => (
            <li
              key={i}
              className={`max-w-[85%] rounded-lg px-3 py-2 text-sm ${m.from === 'client' ? 'self-end bg-slate-100' : 'self-start bg-emerald-50'}`}
            >
              <p className="text-xs text-slate-500">{m.author}</p>
              <p className="whitespace-pre-wrap">{m.body}</p>
            </li>
          ))}
        </ol>
      ) : (
        <p className="mt-1 text-sm text-slate-600">
          Ask here and {q.company.name} answers by email.
        </p>
      )}
      <form onSubmit={(e) => void ask(e)} className="mt-3 flex flex-col gap-2">
        <label className="flex flex-col gap-1 text-sm font-medium">
          Your name
          <input
            value={name}
            onChange={(e) => setName(e.target.value)}
            required
            maxLength={120}
            className="min-h-11 rounded-md border border-slate-300 px-3 font-normal"
          />
        </label>
        <label className="flex flex-col gap-1 text-sm font-medium">
          Your question
          <textarea
            value={body}
            onChange={(e) => setBody(e.target.value)}
            required
            rows={2}
            maxLength={4000}
            className="rounded-md border border-slate-300 px-3 py-2 font-normal"
          />
        </label>
        {error ? (
          <p role="alert" className="text-sm text-red-700">
            {error}
          </p>
        ) : null}
        <button
          type="submit"
          disabled={busy || !body.trim()}
          className="inline-flex min-h-11 items-center justify-center self-start rounded-md bg-slate-900 px-4 text-sm font-semibold text-white disabled:opacity-50"
        >
          {busy ? 'Sending…' : 'Ask'}
        </button>
      </form>
    </section>
  );
}

function Row({ label, value }: { label: string; value: number }) {
  return (
    <div className="flex w-64 justify-between">
      <span>{label}</span>
      <span className="tabular-nums">{money(value)}</span>
    </div>
  );
}

function Answer({
  token,
  q,
  chosen,
  color,
  total,
  onAnswered,
}: {
  token: string;
  q: PublicQuote;
  chosen: string[];
  color: string;
  total: number;
  onAnswered: (q: PublicQuote) => void;
}) {
  const [declining, setDeclining] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const canvas = useRef<HTMLCanvasElement>(null);
  const drawn = useRef(false);

  useEffect(() => {
    const el = canvas.current;
    const ctx = el?.getContext?.('2d');
    if (!el || !ctx) return;
    ctx.lineWidth = 2;
    ctx.lineCap = 'round';
    let down = false;
    const pos = (e: PointerEvent) => {
      const r = el.getBoundingClientRect();
      return [
        ((e.clientX - r.left) * el.width) / r.width,
        ((e.clientY - r.top) * el.height) / r.height,
      ] as const;
    };
    const start = (e: PointerEvent) => {
      down = true;
      const [x, y] = pos(e);
      ctx.beginPath();
      ctx.moveTo(x, y);
    };
    const move = (e: PointerEvent) => {
      if (!down) return;
      const [x, y] = pos(e);
      ctx.lineTo(x, y);
      ctx.stroke();
      drawn.current = true;
    };
    const end = () => {
      down = false;
    };
    el.addEventListener('pointerdown', start);
    el.addEventListener('pointermove', move);
    window.addEventListener('pointerup', end);
    return () => {
      el.removeEventListener('pointerdown', start);
      el.removeEventListener('pointermove', move);
      window.removeEventListener('pointerup', end);
    };
  }, [declining]);

  async function run(path: string, body: unknown) {
    setBusy(true);
    setError(undefined);
    try {
      const res = await sendJson<{ data: PublicQuote }>(
        'POST',
        `quote-links/${token}/${path}`,
        body,
      );
      onAnswered(res.data);
    } catch (e) {
      const p = e as { errors?: Record<string, string[]>; detail?: string };
      setError(
        Object.values(p.errors ?? {})[0]?.[0] ??
          p.detail ??
          'That didn’t go through. Please try again.',
      );
    } finally {
      setBusy(false);
    }
  }

  function accept(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const d = new FormData(e.currentTarget);
    const drawing = drawn.current && canvas.current ? canvas.current.toDataURL('image/png') : null;
    void run('accept', {
      name: String(d.get('name') ?? '').trim(),
      agree: d.get('agree') === 'on',
      chosen,
      ...(drawing ? { drawing } : {}),
    });
  }

  if (declining) {
    return (
      <form
        onSubmit={(e) => {
          e.preventDefault();
          const reason = String(new FormData(e.currentTarget).get('reason') ?? '').trim();
          void run('decline', reason ? { reason } : {});
        }}
        className="flex flex-col gap-3 rounded-lg bg-white p-5 shadow-sm"
      >
        <h2 className="text-lg font-semibold">Decline this quote</h2>
        <label className="flex flex-col gap-1 text-sm">
          <span>Would you tell them why? (optional)</span>
          <textarea
            name="reason"
            rows={3}
            maxLength={500}
            className="rounded-md border border-slate-300 p-2"
            placeholder="For example: the price, the timing, or we went with someone else"
          />
        </label>
        {error ? <p className="text-sm text-rose-700">{error}</p> : null}
        <div className="flex gap-2">
          <Button type="submit" variant="secondary" loading={busy}>
            Decline the quote
          </Button>
          <Button type="button" variant="ghost" onClick={() => setDeclining(false)}>
            Back
          </Button>
        </div>
      </form>
    );
  }

  return (
    <form
      onSubmit={accept}
      aria-label="Accept the quote"
      className="flex flex-col gap-3 rounded-lg bg-white p-5 shadow-sm"
    >
      <h2 className="text-lg font-semibold">Accept the quote for {money(total)}</h2>
      <label className="flex flex-col gap-1 text-sm">
        <span>Your full name</span>
        <input
          name="name"
          required
          minLength={2}
          defaultValue={q.bill_to.name ?? ''}
          autoComplete="name"
          className="min-h-11 rounded-md border border-slate-300 px-3"
        />
      </label>
      <div className="flex flex-col gap-1 text-sm">
        <span>Draw your signature (optional)</span>
        <canvas
          ref={canvas}
          width={500}
          height={110}
          aria-label="Signature drawing area"
          className="w-full touch-none rounded-md border border-slate-300 bg-white"
        />
      </div>
      <label className="flex items-start gap-2 text-sm">
        <input type="checkbox" name="agree" required className="mt-1 h-5 w-5" />
        <span>{q.notice}</span>
      </label>
      {error ? <p className="text-sm text-rose-700">{error}</p> : null}
      <div className="flex flex-wrap gap-2">
        <button
          type="submit"
          disabled={busy}
          className="min-h-12 flex-1 rounded-md px-5 font-semibold text-white disabled:opacity-60"
          style={{ background: color }}
        >
          {busy ? 'Accepting…' : 'Accept'}
        </button>
        <Button type="button" variant="ghost" onClick={() => setDeclining(true)}>
          Decline
        </Button>
      </div>
    </form>
  );
}

function longDate(iso: string): string {
  return new Date(`${iso}T12:00:00`).toLocaleDateString('en-ZA', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  });
}

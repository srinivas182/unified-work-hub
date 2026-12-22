import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  ArrowDown,
  ArrowLeft,
  ArrowUp,
  BookmarkPlus,
  Check,
  Copy,
  Lock,
  Send,
  ShieldCheck,
  Heading,
  Plus,
  Printer,
  Sparkles,
  Trash2,
  TriangleAlert,
  X,
} from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { toMinor } from '../../lib/approvals';
import { getJson } from '../../lib/jobs';
import { SendDialog } from './SendDialog';
import {
  blankLine,
  eventWords,
  formatQuantity,
  money,
  newKey,
  parseQuantity,
  searchItems,
  sendJson,
  statusLabel,
  statusTone,
  toSave,
  totalsFor,
  useQuote,
  vatLabels,
  workOut,
  type BillTo,
  type CompanyBilling,
  type Quote,
  type QuoteLine,
  type SavedItem,
  type VatCode,
} from '../../lib/quotes';

type Header = Pick<
  Quote,
  | 'client_id'
  | 'client_name'
  | 'bill_to'
  | 'title'
  | 'issued_on'
  | 'valid_until'
  | 'prices_include_vat'
  | 'notes'
  | 'terms'
>;
type SaveState = 'saved' | 'saving' | 'waiting' | 'failed' | 'conflict';

/**
 * The quote editor (Sprint 22A, ADR-0046): the quote is the page you type on,
 * laid out as the client will see it. Totals and VAT move as you type; the
 * draft saves itself, and the server's sums are the ones kept.
 */
export function QuoteEditor() {
  const { quoteId } = useParams();
  const quote = useQuote(quoteId);
  if (quote.isLoading) return <p className="text-sm text-text-muted">Opening the quote…</p>;
  if (!quote.data) {
    return (
      <EmptyState
        title="That quote isn’t here"
        message="It may have been removed, or it belongs to a company you can’t see."
        action={
          <Link to="/quotes" className="text-brand underline">
            Back to quotes
          </Link>
        }
      />
    );
  }
  return <Editor key={quote.data.id} initial={quote.data} />;
}

function Editor({ initial }: { initial: Quote }) {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [company, setCompany] = useState<CompanyBilling>(initial.company);
  const [header, setHeader] = useState<Header>({
    client_id: initial.client_id,
    client_name: initial.client_name,
    bill_to: initial.bill_to,
    title: initial.title,
    issued_on: initial.issued_on,
    valid_until: initial.valid_until,
    prices_include_vat: initial.prices_include_vat,
    notes: initial.notes,
    terms: initial.terms,
  });
  const [lines, setLines] = useState<QuoteLine[]>(() =>
    initial.lines.length > 0 ? initial.lines.map((l) => ({ ...l, key: newKey() })) : [blankLine()],
  );
  const [state, setState] = useState<SaveState>('saved');
  const [changed, setChanged] = useState(0);
  const version = useRef(initial.lock_version);
  const saving = useRef(false);
  const again = useRef(false);
  const latest = useRef({ header, lines });
  latest.current = { header, lines };
  const [meta, setMeta] = useState<Quote>(initial);
  const [sending, setSending] = useState(false);
  const [busy, setBusy] = useState(false);
  const [actionError, setActionError] = useState<string>();
  const editable = initial.can_manage && meta.status === 'draft';
  const registered = company.vat_registered === true;
  const totals = useMemo(
    () => totalsFor(lines, registered, header.prices_include_vat, company.vat_rate_bp),
    [lines, registered, header.prices_include_vat, company.vat_rate_bp],
  );
  const needsApproval =
    meta.status === 'draft' &&
    company.quote_approval_from_minor !== null &&
    totals.total_minor >= company.quote_approval_from_minor;
  const label = statusLabel(meta.status, meta.expired, meta.viewed_at !== null);

  function touch() {
    setChanged((n) => n + 1);
    setState('waiting');
  }
  function patchHeader(p: Partial<Header>) {
    setHeader((h) => ({ ...h, ...p }));
    touch();
  }
  function patchBillTo(p: Partial<BillTo>) {
    setHeader((h) => ({ ...h, bill_to: { ...h.bill_to, ...p } }));
    touch();
  }
  function patchLine(key: string, p: Partial<QuoteLine>) {
    setLines((ls) => ls.map((l) => (l.key === key ? { ...l, ...p } : l)));
    touch();
  }
  function setAll(next: QuoteLine[]) {
    setLines(next);
    touch();
  }

  async function save() {
    if (saving.current) {
      again.current = true;
      return;
    }
    saving.current = true;
    setState('saving');
    try {
      const { header: h, lines: ls } = latest.current;
      const res = await sendJson<{ data: Quote }>(
        'PUT',
        `billing/quotes/${initial.id}`,
        toSave(h, ls, version.current),
      );
      version.current = res.data.lock_version;
      setMeta(res.data);
      queryClient.setQueryData(['quote', initial.id], res.data);
      void queryClient.invalidateQueries({ queryKey: ['quotes'] });
      setState(again.current ? 'waiting' : 'saved');
    } catch (e) {
      setState((e as { status?: number }).status === 409 ? 'conflict' : 'failed');
      again.current = false;
    } finally {
      saving.current = false;
      if (again.current) {
        again.current = false;
        void save();
      }
    }
  }

  // Saves a moment after typing stops.
  useEffect(() => {
    if (changed === 0 || !editable) return;
    const t = window.setTimeout(() => void save(), 800);
    return () => window.clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [changed]);

  // Don't lose typing on the way out.
  useEffect(() => {
    const warn = (e: BeforeUnloadEvent) => {
      if (state !== 'saved') e.preventDefault();
    };
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [state]);

  async function submitForApproval() {
    setBusy(true);
    setActionError(undefined);
    try {
      if (state !== 'saved') await save();
      const res = await sendJson<{ data: Quote }>('POST', `billing/quotes/${initial.id}/submit`);
      version.current = res.data.lock_version;
      setMeta(res.data);
      void queryClient.invalidateQueries({ queryKey: ['quotes'] });
    } catch (e) {
      setActionError((e as { detail?: string }).detail ?? 'That didn’t work. Try again.');
    } finally {
      setBusy(false);
    }
  }

  async function duplicate() {
    const copy = await sendJson<{ data: Quote }>('POST', `billing/quotes/${initial.id}/duplicate`);
    navigate(`/quotes/${copy.data.id}`);
  }
  async function remove() {
    if (!window.confirm(`Remove quote ${initial.number}? This can’t be undone.`)) return;
    await sendJson('DELETE', `billing/quotes/${initial.id}`);
    await queryClient.invalidateQueries({ queryKey: ['quotes'] });
    navigate('/quotes');
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-2 print:hidden">
        <Link
          to="/quotes"
          className="inline-flex items-center gap-1 text-sm text-text-muted hover:text-brand"
        >
          <ArrowLeft aria-hidden className="h-4 w-4" /> Quotes
        </Link>
        <span
          className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${statusTone[label] ?? ''}`}
        >
          {label}
        </span>
        <span className="flex-1" />
        {editable ? <SaveBadge state={state} onRetry={() => void save()} /> : null}
        {initial.can_manage && meta.status === 'draft' ? (
          needsApproval ? (
            <Button type="button" onClick={() => void submitForApproval()} loading={busy}>
              <ShieldCheck aria-hidden className="h-4 w-4" /> Send for approval
            </Button>
          ) : (
            <Button
              type="button"
              onClick={() => {
                if (state !== 'saved') void save();
                setSending(true);
              }}
            >
              <Send aria-hidden className="h-4 w-4" /> Send
            </Button>
          )
        ) : null}
        {initial.can_manage &&
        (meta.status === 'approved' || meta.status === 'sent') &&
        !meta.expired ? (
          <Button type="button" onClick={() => setSending(true)}>
            <Send aria-hidden className="h-4 w-4" />{' '}
            {meta.status === 'sent' ? 'Send again' : 'Send'}
          </Button>
        ) : null}
        <Button type="button" variant="secondary" onClick={() => window.print()}>
          <Printer aria-hidden className="h-4 w-4" /> Print or save as PDF
        </Button>
        {initial.can_manage ? (
          <Button type="button" variant="secondary" onClick={() => void duplicate()}>
            <Copy aria-hidden className="h-4 w-4" /> Duplicate
          </Button>
        ) : null}
        {editable ? (
          <Button
            type="button"
            variant="secondary"
            onClick={() => void remove()}
            aria-label="Remove quote"
          >
            <Trash2 aria-hidden className="h-4 w-4 text-danger" />
          </Button>
        ) : null}
      </div>

      {actionError ? (
        <p role="alert" className="rounded-md bg-rose-50 p-3 text-sm text-danger print:hidden">
          {actionError}
        </p>
      ) : null}

      {meta.status !== 'draft' ? <StatusBanner quote={meta} /> : null}

      {sending ? (
        <SendDialog
          quote={{ ...meta, bill_to: header.bill_to }}
          onClose={() => setSending(false)}
          onSent={(q) => {
            version.current = q.lock_version;
            setMeta(q);
            void queryClient.invalidateQueries({ queryKey: ['quotes'] });
          }}
        />
      ) : null}

      {state === 'conflict' ? (
        <p
          role="alert"
          className="flex flex-wrap items-center gap-2 rounded-md bg-amber-50 p-3 text-sm text-warning print:hidden"
        >
          <TriangleAlert aria-hidden className="h-4 w-4" /> Someone else changed this quote while
          you were working, so your last change wasn’t saved.
          <button
            type="button"
            className="font-semibold underline"
            onClick={() => window.location.reload()}
          >
            Reload to see their changes
          </button>
        </p>
      ) : null}

      {company.vat_registered === null && company.can_change ? (
        <VatQuestion company={company} onAnswered={setCompany} />
      ) : null}

      {editable ? (
        <LineWriterBox
          companyId={initial.company_id}
          onAdd={(added) =>
            setAll([
              ...lines.filter((l) => l.description.trim() !== '' || l.kind === 'heading'),
              ...added,
            ])
          }
        />
      ) : null}

      <article
        data-print-page
        aria-label={`Quote ${initial.number}`}
        className="mx-auto w-full max-w-[860px] rounded-lg bg-white p-6 text-slate-900 shadow-md ring-1 ring-border sm:p-10 print:max-w-none print:p-0 print:shadow-none print:ring-0"
      >
        <header
          className="flex flex-wrap items-start justify-between gap-6 border-b-4 pb-6"
          style={{ borderColor: company.color }}
        >
          <div className="flex min-w-0 gap-3">
            {company.logo_url ? (
              <img src={company.logo_url} alt="" className="h-14 w-14 rounded object-contain" />
            ) : (
              <span
                aria-hidden
                className="flex h-14 w-14 items-center justify-center rounded text-2xl font-bold text-white"
                style={{ background: company.color }}
              >
                {company.company_name.slice(0, 1)}
              </span>
            )}
            <div className="min-w-0 text-sm leading-5">
              <p className="text-lg font-bold">{company.legal_name ?? company.company_name}</p>
              {company.address ? (
                <p className="whitespace-pre-line text-slate-600">{company.address}</p>
              ) : null}
              {company.vat_registered && company.vat_number ? (
                <p className="text-slate-600">VAT no. {company.vat_number}</p>
              ) : null}
              {company.registration_number ? (
                <p className="text-slate-600">Reg. no. {company.registration_number}</p>
              ) : null}
              {[company.email, company.phone].filter(Boolean).length > 0 ? (
                <p className="text-slate-600">
                  {[company.email, company.phone].filter(Boolean).join(' · ')}
                </p>
              ) : null}
              {!company.address && company.can_change ? (
                <Link
                  to={`/settings/billing?company=${initial.company_id}`}
                  className="text-brand underline print:hidden"
                >
                  Add your address and details
                </Link>
              ) : null}
            </div>
          </div>
          <div className="text-right text-sm">
            <p className="text-3xl font-bold tracking-wide" style={{ color: company.color }}>
              QUOTE
            </p>
            <p className="font-mono text-slate-600">{initial.number}</p>
            <label className="mt-2 flex items-center justify-end gap-2">
              <span className="whitespace-nowrap text-slate-500">Date</span>
              <span className="hidden print:inline">{longDate(header.issued_on)}</span>
              <input
                type="date"
                value={header.issued_on}
                disabled={!editable}
                onChange={(e) => patchHeader({ issued_on: e.target.value })}
                className={paperInput + ' w-36 text-right print:hidden'}
              />
            </label>
            <label className="flex items-center justify-end gap-2">
              <span className="whitespace-nowrap text-slate-500">Valid until</span>
              <span className="hidden print:inline">{longDate(header.valid_until)}</span>
              <input
                type="date"
                value={header.valid_until ?? ''}
                disabled={!editable}
                onChange={(e) => patchHeader({ valid_until: e.target.value || null })}
                className={paperInput + ' w-36 text-right print:hidden'}
              />
            </label>
          </div>
        </header>

        <section className="grid gap-6 py-6 sm:grid-cols-2">
          <div className="flex flex-col gap-1 text-sm">
            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">
              Quote for
            </p>
            {editable ? (
              <ClientPicker
                companyId={initial.company_id}
                value={
                  header.client_id ? { id: header.client_id, name: header.client_name ?? '' } : null
                }
                onPick={async (c) => {
                  if (!c) {
                    patchHeader({ client_id: null, client_name: null });
                    return;
                  }
                  const remembered = await getJson<{ data: Partial<BillTo> }>(
                    `billing/clients/${c.id}/bill-to?company_id=${initial.company_id}`,
                  ).catch(() => ({ data: {} as Partial<BillTo> }));
                  patchHeader({
                    client_id: c.id,
                    client_name: c.name,
                    bill_to: {
                      name: c.name,
                      email: null,
                      phone: null,
                      address: null,
                      vat_number: null,
                      ...remembered.data,
                    },
                  });
                }}
              />
            ) : null}
            <PaperField
              label="Name"
              value={header.bill_to.name}
              disabled={!editable}
              bold
              onChange={(v) => patchBillTo({ name: v })}
            />
            <PaperField
              label="Address"
              value={header.bill_to.address}
              disabled={!editable}
              multiline
              onChange={(v) => patchBillTo({ address: v })}
            />
            <PaperField
              label="Email"
              value={header.bill_to.email}
              disabled={!editable}
              onChange={(v) => patchBillTo({ email: v })}
            />
            {registered ? (
              <PaperField
                label="Their VAT number"
                value={header.bill_to.vat_number}
                disabled={!editable}
                onChange={(v) => patchBillTo({ vat_number: v })}
              />
            ) : null}
          </div>
          <div className="flex flex-col gap-1 text-sm">
            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">For</p>
            <input
              aria-label="What the quote is for"
              value={header.title ?? ''}
              disabled={!editable}
              onChange={(e) => patchHeader({ title: e.target.value || null })}
              placeholder="What is this quote for?"
              className={paperInput + ' text-lg font-semibold'}
            />
            {registered ? (
              <label className="mt-2 inline-flex items-center gap-2 print:hidden">
                <input
                  type="checkbox"
                  role="switch"
                  checked={header.prices_include_vat}
                  disabled={!editable}
                  onChange={(e) => patchHeader({ prices_include_vat: e.target.checked })}
                  className="h-4 w-4 accent-[var(--brand)]"
                />
                <span>Prices I type include VAT</span>
              </label>
            ) : null}
          </div>
        </section>

        <LinesTable
          companyId={initial.company_id}
          lines={lines}
          editable={editable}
          registered={registered}
          inclusive={header.prices_include_vat}
          rateBp={company.vat_rate_bp}
          onPatch={patchLine}
          onSet={setAll}
        />

        <section className="mt-6 flex flex-col items-end gap-1 text-sm">
          <TotalRow
            label={registered ? 'Total before VAT' : 'Subtotal'}
            value={totals.subtotal_minor}
          />
          {registered
            ? totals.by_code
                .filter((r) => r.vat_code !== 'standard')
                .map((r) => (
                  <TotalRow
                    key={r.vat_code}
                    label={`${r.vat_code === 'zero' ? 'Zero-rated' : 'Exempt'} items`}
                    value={r.net_minor}
                    muted
                  />
                ))
            : null}
          {registered ? (
            <TotalRow label={`VAT ${company.vat_rate_bp / 100}%`} value={totals.vat_minor} />
          ) : null}
          <div
            className="mt-1 flex w-72 items-center justify-between border-t-2 pt-2 text-lg font-bold"
            style={{ borderColor: company.color }}
          >
            <span>Total</span>
            <span className="tabular-nums">{money(totals.total_minor)}</span>
          </div>
          {registered && header.prices_include_vat ? (
            <p className="text-xs text-slate-500">Prices include VAT.</p>
          ) : null}
          {!registered ? <p className="text-xs text-slate-500">No VAT charged.</p> : null}
        </section>

        <section className="mt-8 grid gap-6 text-sm sm:grid-cols-2">
          <PaperField
            label="Notes for the client"
            value={header.notes}
            disabled={!editable}
            multiline
            onChange={(v) => patchHeader({ notes: v })}
          />
          <PaperField
            label="Terms"
            value={header.terms}
            disabled={!editable}
            multiline
            onChange={(v) => patchHeader({ terms: v })}
          />
        </section>
      </article>

      {meta.events.length > 0 ? (
        <section
          aria-label="What happened"
          className="mx-auto w-full max-w-[860px] rounded-lg border border-border bg-surface p-4 text-sm print:hidden"
        >
          <h2 className="mb-2 font-semibold">What happened</h2>
          <ol className="flex flex-col gap-1.5">
            {meta.events.map((e, i) => (
              <li key={i} className="flex gap-3">
                <span className="w-32 shrink-0 text-text-muted">{whenWords(e.at)}</span>
                <span>{eventWords(e)}</span>
              </li>
            ))}
          </ol>
        </section>
      ) : null}
    </div>
  );
}

const paperInput =
  'min-h-9 w-full rounded border border-transparent bg-transparent px-1 hover:border-slate-200 focus:border-[var(--brand)] focus:outline-none disabled:hover:border-transparent print:border-none print:placeholder:text-transparent';

/** 23 Dec 2026, for the printed page. */
function longDate(iso: string | null): string {
  if (!iso) return '';
  return new Date(`${iso}T12:00:00`).toLocaleDateString('en-ZA', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  });
}

function whenWords(iso: string): string {
  return new Date(iso).toLocaleString('en-ZA', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  });
}

/** Why the quote can't be changed now, and what happens next. */
function StatusBanner({ quote }: { quote: Quote }) {
  const text = (() => {
    if (quote.expired)
      return 'This quote has expired without an answer. Duplicate it to send a new one.';
    switch (quote.status) {
      case 'awaiting_approval':
        return 'Waiting for approval. You’ll hear as soon as it’s approved or sent back.';
      case 'approved':
        return 'Approved and ready to send.';
      case 'sent':
        return quote.viewed_at
          ? `Sent, and the client opened it on ${whenWords(quote.viewed_at)}. To change it, duplicate it and send the new one.`
          : 'Sent. You’ll hear when the client opens it. To change it, duplicate it and send the new one.';
      case 'accepted':
        return `Accepted by ${quote.answered_by ?? 'the client'}${quote.answered_via === 'whatsapp' ? ' on WhatsApp' : ' online'}${quote.answered_at ? ` on ${whenWords(quote.answered_at)}` : ''}.`;
      case 'declined':
        return `Declined${quote.decline_reason ? `: “${quote.decline_reason}”` : '.'}`;
      default:
        return '';
    }
  })();
  const tone =
    quote.status === 'accepted'
      ? 'bg-emerald-50 text-emerald-800'
      : quote.status === 'declined'
        ? 'bg-rose-50 text-rose-800'
        : 'bg-slate-50 text-slate-700';
  return (
    <p
      className={`mx-auto flex w-full max-w-[860px] items-center gap-2 rounded-md p-3 text-sm print:hidden ${tone}`}
    >
      <Lock aria-hidden className="h-4 w-4 shrink-0" /> {text}
    </p>
  );
}

function SaveBadge({ state, onRetry }: { state: SaveState; onRetry: () => void }) {
  if (state === 'failed') {
    return (
      <span role="status" className="flex items-center gap-1 text-sm text-danger">
        Not saved.{' '}
        <button type="button" onClick={onRetry} className="font-semibold underline">
          Try again
        </button>
      </span>
    );
  }
  const text = { saved: 'Saved', saving: 'Saving…', waiting: 'Saving…', conflict: 'Not saved' }[
    state
  ];
  return (
    <span role="status" className="flex items-center gap-1 text-sm text-text-muted">
      {state === 'saved' ? <Check aria-hidden className="h-4 w-4 text-success" /> : null}
      {text}
    </span>
  );
}

function TotalRow({ label, value, muted }: { label: string; value: number; muted?: boolean }) {
  return (
    <div className={`flex w-72 items-center justify-between ${muted ? 'text-slate-500' : ''}`}>
      <span>{label}</span>
      <span className="tabular-nums">{money(value)}</span>
    </div>
  );
}

function PaperField({
  label,
  value,
  onChange,
  disabled,
  multiline,
  bold,
}: {
  label: string;
  value: string | null;
  onChange: (v: string | null) => void;
  disabled: boolean;
  multiline?: boolean;
  bold?: boolean;
}) {
  const cls = `${paperInput} ${bold ? 'font-semibold' : ''}`;
  if (disabled && !value) return null;
  return (
    <label className="flex flex-col">
      <span className="sr-only">{label}</span>
      {multiline ? (
        <>
          <span className="text-xs font-semibold uppercase tracking-wide text-slate-500 empty:hidden">
            {label.startsWith('Notes') || label === 'Terms' ? label : ''}
          </span>
          <textarea
            value={value ?? ''}
            disabled={disabled}
            rows={label === 'Address' ? 2 : 3}
            placeholder={label}
            onChange={(e) => onChange(e.target.value || null)}
            className={`${cls} resize-y py-1 print:resize-none`}
          />
        </>
      ) : (
        <input
          value={value ?? ''}
          disabled={disabled}
          placeholder={label}
          onChange={(e) => onChange(e.target.value || null)}
          className={cls}
        />
      )}
    </label>
  );
}

/** "Is this company registered for VAT?" once, on the first quote, for people who may answer. */
function VatQuestion({
  company,
  onAnswered,
}: {
  company: CompanyBilling;
  onAnswered: (c: CompanyBilling) => void;
}) {
  const [asking, setAsking] = useState(false);
  const [number, setNumber] = useState('');
  const [error, setError] = useState<string>();
  async function answer(registered: boolean) {
    setError(undefined);
    try {
      const res = await sendJson<{ data: CompanyBilling }>('PUT', 'billing/settings', {
        company_id: company.company_id,
        vat_registered: registered,
        ...(registered ? { vat_number: number.trim() } : {}),
      });
      onAnswered(res.data);
    } catch (e) {
      const p = e as { errors?: Record<string, string[]>; detail?: string };
      setError(p.errors?.vat_number?.[0] ?? p.detail ?? 'That didn’t save. Try again.');
    }
  }
  return (
    <section className="flex flex-wrap items-center gap-3 rounded-lg border border-brand/30 bg-brand/5 p-3 text-sm print:hidden">
      <span className="font-semibold">Is {company.company_name} registered for VAT?</span>
      {asking ? (
        <>
          <label className="flex items-center gap-2">
            <span>VAT number</span>
            <input
              value={number}
              onChange={(e) => setNumber(e.target.value)}
              inputMode="numeric"
              placeholder="4xxxxxxxxx"
              className="min-h-9 w-36 rounded-md border border-border px-2"
            />
          </label>
          <Button type="button" onClick={() => void answer(true)}>
            Save and add VAT
          </Button>
        </>
      ) : (
        <>
          <Button type="button" onClick={() => setAsking(true)}>
            Yes
          </Button>
          <Button type="button" variant="secondary" onClick={() => void answer(false)}>
            No, no VAT
          </Button>
        </>
      )}
      {error ? <span className="w-full text-danger">{error}</span> : null}
    </section>
  );
}

interface Suggested {
  description: string;
  quantity_milli: number;
  unit: string | null;
  unit_price_minor: number;
  vat_code: VatCode;
  item_id: string | null;
  needs_price: boolean;
}

/** "Write the lines for me": describe the work; the AI suggests priced lines; you tick the ones to add. */
function LineWriterBox({
  companyId,
  onAdd,
}: {
  companyId: string;
  onAdd: (lines: QuoteLine[]) => void;
}) {
  const [open, setOpen] = useState(false);
  const [text, setText] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const [result, setResult] = useState<{ lines: Suggested[]; from_ai: boolean }>();
  const [picked, setPicked] = useState<boolean[]>([]);

  async function suggest() {
    setBusy(true);
    setError(undefined);
    try {
      const res = await sendJson<{ data: { lines: Suggested[]; from_ai: boolean } }>(
        'POST',
        'billing/quotes/write-lines',
        {
          company_id: companyId,
          text,
        },
      );
      setResult(res.data);
      setPicked(res.data.lines.map(() => true));
    } catch (e) {
      setError((e as { detail?: string }).detail ?? 'That didn’t work. Try again.');
    } finally {
      setBusy(false);
    }
  }
  function add() {
    if (!result) return;
    onAdd(
      result.lines
        .filter((_, i) => picked[i])
        .map((l) => ({ ...l, key: newKey(), kind: 'item' as const, discount_bp: 0 })),
    );
    setResult(undefined);
    setText('');
    setOpen(false);
  }

  if (!open) {
    return (
      <button
        type="button"
        onClick={() => setOpen(true)}
        className="mx-auto inline-flex min-h-10 items-center gap-2 rounded-full border border-brand/40 bg-brand/5 px-4 text-sm font-semibold text-brand hover:bg-brand/10 print:hidden"
      >
        <Sparkles aria-hidden className="h-4 w-4" /> Write the lines for me
      </button>
    );
  }
  return (
    <section
      aria-label="Write the lines for me"
      className="mx-auto flex w-full max-w-[860px] flex-col gap-3 rounded-lg border border-brand/30 bg-surface p-4 shadow-sm print:hidden"
    >
      <div className="flex items-center gap-2">
        <Sparkles aria-hidden className="h-4 w-4 text-brand" />
        <h2 className="flex-1 font-semibold">Write the lines for me</h2>
        <button
          type="button"
          onClick={() => setOpen(false)}
          aria-label="Close"
          className="rounded p-1 hover:bg-background"
        >
          <X aria-hidden className="h-4 w-4" />
        </button>
      </div>
      <label className="flex flex-col gap-1 text-sm">
        <span className="text-text-muted">
          Describe the work. Prices come from your saved items, or from amounts you write here.
        </span>
        <textarea
          value={text}
          onChange={(e) => setText(e.target.value)}
          rows={3}
          placeholder="Install 24 access points at Soweto Primary, 3 days of cabling, and a site survey"
          className="rounded-md border border-border bg-background p-2"
        />
      </label>
      <div>
        <Button
          type="button"
          onClick={() => void suggest()}
          loading={busy}
          disabled={text.trim().length < 3}
        >
          Suggest lines
        </Button>
      </div>
      {error ? <p className="text-sm text-danger">{error}</p> : null}
      {result ? (
        <div className="flex flex-col gap-2">
          <p className="text-xs text-text-muted">
            {result.from_ai
              ? 'Suggested by AI. Tick the lines to add, then check them on the quote.'
              : 'Tick the lines to add, then check them on the quote.'}
          </p>
          <ul className="divide-y divide-border rounded-md border border-border">
            {result.lines.map((l, i) => (
              <li key={i} className="flex items-center gap-3 px-3 py-2 text-sm">
                <input
                  type="checkbox"
                  aria-label={`Add “${l.description}”`}
                  checked={picked[i] ?? false}
                  onChange={(e) =>
                    setPicked((p) => p.map((v, j) => (j === i ? e.target.checked : v)))
                  }
                  className="h-4 w-4"
                />
                <span className="flex-1">
                  {formatQuantity(l.quantity_milli)} × {l.description}
                  {l.item_id ? (
                    <span className="ml-2 rounded bg-emerald-50 px-1.5 text-xs text-emerald-700">
                      saved item
                    </span>
                  ) : null}
                </span>
                {l.needs_price ? (
                  <span className="rounded bg-amber-50 px-1.5 text-xs font-semibold text-warning">
                    Needs a price
                  </span>
                ) : (
                  <span className="tabular-nums">{money(l.unit_price_minor)}</span>
                )}
              </li>
            ))}
          </ul>
          <div>
            <Button type="button" onClick={add} disabled={!picked.some(Boolean)}>
              <Plus aria-hidden className="h-4 w-4" /> Add {picked.filter(Boolean).length} lines
            </Button>
          </div>
        </div>
      ) : null}
    </section>
  );
}

function LinesTable({
  companyId,
  lines,
  editable,
  registered,
  inclusive,
  rateBp,
  onPatch,
  onSet,
}: {
  companyId: string;
  lines: QuoteLine[];
  editable: boolean;
  registered: boolean;
  inclusive: boolean;
  rateBp: number;
  onPatch: (key: string, p: Partial<QuoteLine>) => void;
  onSet: (next: QuoteLine[]) => void;
}) {
  function move(i: number, by: number) {
    const j = i + by;
    if (j < 0 || j >= lines.length) return;
    const next = [...lines];
    [next[i], next[j]] = [next[j]!, next[i]!];
    onSet(next);
  }
  const showDiscount = editable || lines.some((l) => l.discount_bp > 0);

  return (
    <div className="flex flex-col gap-2">
      <table className="w-full table-fixed border-collapse text-sm">
        <thead>
          <tr className="border-b border-slate-300 text-left text-xs uppercase tracking-wide text-slate-500">
            <th className="py-2 font-semibold">Description</th>
            <th className="w-20 py-2 text-right font-semibold">Qty</th>
            <th className="w-28 py-2 text-right font-semibold">Price</th>
            {showDiscount ? <th className="w-16 py-2 text-right font-semibold">Disc.</th> : null}
            {registered ? <th className="w-20 py-2 text-right font-semibold">VAT</th> : null}
            <th className="w-28 py-2 text-right font-semibold">Amount</th>
            {editable ? (
              <th className="w-20 print:hidden">
                <span className="sr-only">Arrange</span>
              </th>
            ) : null}
          </tr>
        </thead>
        <tbody>
          {lines.map((l, i) => {
            const w = workOut(l, registered, inclusive, rateBp);
            const actions = editable ? (
              <td className="py-1 text-right align-top print:hidden">
                <span className="inline-flex opacity-0 transition-opacity group-hover:opacity-100 group-focus-within:opacity-100">
                  <IconButton label="Move up" onClick={() => move(i, -1)} disabled={i === 0}>
                    <ArrowUp className="h-3.5 w-3.5" />
                  </IconButton>
                  <IconButton
                    label="Move down"
                    onClick={() => move(i, 1)}
                    disabled={i === lines.length - 1}
                  >
                    <ArrowDown className="h-3.5 w-3.5" />
                  </IconButton>
                  <IconButton
                    label="Remove line"
                    onClick={() => onSet(lines.filter((x) => x.key !== l.key))}
                  >
                    <Trash2 className="h-3.5 w-3.5" />
                  </IconButton>
                </span>
              </td>
            ) : null;
            if (l.kind === 'heading') {
              return (
                <tr key={l.key} className="group border-b border-slate-100">
                  <td
                    colSpan={2 + 1 + (showDiscount ? 1 : 0) + (registered ? 1 : 0) + 1}
                    className="pt-4 pb-1"
                  >
                    <input
                      aria-label="Heading"
                      value={l.description}
                      disabled={!editable}
                      placeholder="Heading, for example Equipment"
                      onChange={(e) => onPatch(l.key, { description: e.target.value })}
                      className={paperInput + ' font-bold uppercase tracking-wide'}
                    />
                  </td>
                  {actions}
                </tr>
              );
            }
            return (
              <tr
                key={l.key}
                className={`group border-b border-slate-100 align-top ${l.optional && !l.selected ? 'text-slate-400' : ''}`}
              >
                <td className="py-1 pr-2">
                  <DescriptionCell
                    companyId={companyId}
                    line={l}
                    editable={editable}
                    onPatch={(p) => onPatch(l.key, p)}
                  />
                  {l.optional ? (
                    <span className="ml-1 inline-flex items-center gap-1 rounded bg-sky-50 px-1.5 text-xs font-semibold text-sky-700">
                      Optional{l.selected ? ', chosen' : ': the client can add it'}
                    </span>
                  ) : null}
                  {editable ? (
                    <label className="ml-2 inline-flex items-center gap-1 text-xs text-text-muted print:hidden">
                      <input
                        type="checkbox"
                        checked={l.optional === true}
                        onChange={(e) =>
                          onPatch(l.key, { optional: e.target.checked, selected: false })
                        }
                        className="h-3 w-3"
                      />
                      Optional
                    </label>
                  ) : null}
                </td>
                <td className="py-1">
                  <NumberCell
                    label="Quantity"
                    value={formatQuantity(l.quantity_milli)}
                    disabled={!editable}
                    onCommit={(t) => {
                      const q = parseQuantity(t);
                      if (q !== null) onPatch(l.key, { quantity_milli: q });
                    }}
                  />
                </td>
                <td className="py-1">
                  <NumberCell
                    label="Price"
                    value={(l.unit_price_minor / 100).toFixed(2)}
                    disabled={!editable}
                    warn={l.needs_price === true && l.unit_price_minor === 0}
                    onCommit={(t) => {
                      const m = toMinor(t);
                      if (m !== null) onPatch(l.key, { unit_price_minor: m, needs_price: false });
                    }}
                  />
                </td>
                {showDiscount ? (
                  <td className="py-1">
                    <NumberCell
                      label="Discount percent"
                      value={l.discount_bp ? String(l.discount_bp / 100) : ''}
                      disabled={!editable}
                      placeholder="–"
                      onCommit={(t) => {
                        const n = Number(t.replace(/,/g, '.').replace(/%/g, '') || '0');
                        if (Number.isFinite(n) && n >= 0 && n <= 100)
                          onPatch(l.key, { discount_bp: Math.round(n * 100) });
                      }}
                    />
                  </td>
                ) : null}
                {registered ? (
                  <td className="py-1 text-right">
                    <select
                      aria-label="VAT"
                      value={l.vat_code === 'none' ? 'standard' : l.vat_code}
                      disabled={!editable}
                      onChange={(e) => onPatch(l.key, { vat_code: e.target.value as VatCode })}
                      className={paperInput + ' appearance-none text-right'}
                    >
                      {(['standard', 'zero', 'exempt'] as const).map((c) => (
                        <option key={c} value={c}>
                          {vatLabels[c]}
                        </option>
                      ))}
                    </select>
                  </td>
                ) : null}
                <td className="py-2 text-right font-medium tabular-nums">
                  {money(inclusive || !registered ? w.total_minor : w.net_minor)}
                </td>
                {actions}
              </tr>
            );
          })}
        </tbody>
      </table>
      {editable ? (
        <div className="flex gap-2 print:hidden">
          <button
            type="button"
            onClick={() => onSet([...lines, blankLine()])}
            className="inline-flex min-h-9 items-center gap-1 rounded-md px-2 text-sm font-semibold text-brand hover:bg-brand/5"
          >
            <Plus aria-hidden className="h-4 w-4" /> Add a line
          </button>
          <button
            type="button"
            onClick={() => onSet([...lines, { ...blankLine(), kind: 'heading' }])}
            className="inline-flex min-h-9 items-center gap-1 rounded-md px-2 text-sm text-text-muted hover:bg-background"
          >
            <Heading aria-hidden className="h-4 w-4" /> Add a heading
          </button>
        </div>
      ) : null}
    </div>
  );
}

function IconButton({
  label,
  onClick,
  disabled,
  children,
}: {
  label: string;
  onClick: () => void;
  disabled?: boolean;
  children: ReactNode;
}) {
  return (
    <button
      type="button"
      aria-label={label}
      title={label}
      onClick={onClick}
      disabled={disabled}
      className="rounded p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 disabled:opacity-30"
    >
      {children}
    </button>
  );
}

/** A number you type freely; it's read when you leave the box or press Enter. */
function NumberCell({
  label,
  value,
  onCommit,
  disabled,
  warn,
  placeholder,
}: {
  label: string;
  value: string;
  onCommit: (typed: string) => void;
  disabled: boolean;
  warn?: boolean;
  placeholder?: string;
}) {
  const [typed, setTyped] = useState<string>();
  return (
    <input
      aria-label={label}
      inputMode="decimal"
      value={typed ?? value}
      placeholder={placeholder}
      disabled={disabled}
      onChange={(e) => {
        setTyped(e.target.value);
        onCommit(e.target.value);
      }}
      onBlur={() => setTyped(undefined)}
      onKeyDown={(e) => {
        if (e.key === 'Enter') e.currentTarget.blur();
      }}
      className={`${paperInput} text-right tabular-nums ${warn ? 'border-amber-400 bg-amber-50' : ''}`}
    />
  );
}

/** Description with saved items offered as you type, and "save as an item". */
function DescriptionCell({
  companyId,
  line,
  editable,
  onPatch,
}: {
  companyId: string;
  line: QuoteLine;
  editable: boolean;
  onPatch: (p: Partial<QuoteLine>) => void;
}) {
  const [options, setOptions] = useState<SavedItem[]>([]);
  const [open, setOpen] = useState(false);
  const [saved, setSaved] = useState(false);
  const timer = useRef<number>(undefined);

  function lookUp(q: string) {
    window.clearTimeout(timer.current);
    if (q.trim().length < 2) {
      setOptions([]);
      return;
    }
    timer.current = window.setTimeout(() => {
      void searchItems(companyId, q)
        .then((found) => {
          setOptions(found.slice(0, 6));
          setOpen(found.length > 0);
        })
        .catch(() => setOptions([]));
    }, 200);
  }
  async function saveAsItem() {
    const res = await sendJson<{ data: SavedItem }>('POST', 'billing/items', {
      company_id: companyId,
      name: line.description.trim(),
      unit: line.unit,
      unit_price_minor: line.unit_price_minor,
      vat_code: line.vat_code === 'none' ? 'standard' : line.vat_code,
    }).catch(() => undefined);
    if (res) {
      onPatch({ item_id: res.data.id });
      setSaved(true);
    }
  }

  return (
    <div className="relative">
      <textarea
        aria-label="Description"
        value={line.description}
        disabled={!editable}
        rows={1}
        placeholder="What you’re supplying"
        onChange={(e) => {
          onPatch({ description: e.target.value, item_id: null });
          lookUp(e.target.value);
        }}
        onBlur={() => window.setTimeout(() => setOpen(false), 150)}
        className={`${paperInput} field-sizing-content resize-none py-1.5`}
      />
      {open && options.length > 0 ? (
        <ul
          role="listbox"
          aria-label="Saved items"
          className="absolute top-full left-0 z-20 mt-1 w-full overflow-hidden rounded-md border border-border bg-white shadow-lg"
        >
          {options.map((o) => (
            <li key={o.id}>
              <button
                type="button"
                role="option"
                aria-selected={false}
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => {
                  onPatch({
                    description: o.name,
                    item_id: o.id,
                    unit: o.unit,
                    unit_price_minor: o.unit_price_minor,
                    vat_code: o.vat_code,
                    needs_price: false,
                  });
                  setOpen(false);
                }}
                className="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-brand/5"
              >
                <span>{o.name}</span>
                <span className="text-slate-500 tabular-nums">
                  {money(o.unit_price_minor)}
                  {o.unit ? ` / ${o.unit}` : ''}
                </span>
              </button>
            </li>
          ))}
        </ul>
      ) : null}
      {editable &&
      !line.item_id &&
      line.description.trim().length >= 2 &&
      line.unit_price_minor > 0 &&
      !saved ? (
        <button
          type="button"
          onClick={() => void saveAsItem()}
          className="mt-0.5 inline-flex items-center gap-1 text-xs text-text-muted hover:text-brand print:hidden"
        >
          <BookmarkPlus aria-hidden className="h-3 w-3" /> Save as an item
        </button>
      ) : null}
    </div>
  );
}

function ClientPicker({
  companyId,
  value,
  onPick,
}: {
  companyId: string;
  value: { id: string; name: string } | null;
  onPick: (c: { id: string; name: string } | null) => void | Promise<void>;
}) {
  const [q, setQ] = useState('');
  const [found, setFound] = useState<{ id: string; name: string }[]>([]);
  if (value) {
    return (
      <p className="flex items-center gap-2 print:hidden">
        <Link to={`/clients/${value.id}`} className="text-brand underline">
          {value.name}
        </Link>
        <button
          type="button"
          onClick={() => void onPick(null)}
          className="text-xs text-text-muted underline"
        >
          change
        </button>
      </p>
    );
  }
  return (
    <div className="relative print:hidden">
      <input
        aria-label="Find a client"
        value={q}
        placeholder="Find a client…"
        onChange={async (e) => {
          setQ(e.target.value);
          if (e.target.value.trim().length < 2) {
            setFound([]);
            return;
          }
          const res = await getJson<{ data: { id: string; name: string }[] }>(
            `clients?company_id=${companyId}&q=${encodeURIComponent(e.target.value.trim())}`,
          ).catch(() => ({ data: [] }));
          setFound(res.data.slice(0, 6));
        }}
        className="min-h-9 w-full rounded-md border border-dashed border-slate-300 px-2"
      />
      {found.length > 0 ? (
        <ul className="absolute top-full left-0 z-20 mt-1 w-full overflow-hidden rounded-md border border-border bg-white shadow-lg">
          {found.map((c) => (
            <li key={c.id}>
              <button
                type="button"
                onClick={() => {
                  setFound([]);
                  setQ('');
                  void onPick(c);
                }}
                className="w-full px-3 py-2 text-left text-sm hover:bg-brand/5"
              >
                {c.name}
              </button>
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}

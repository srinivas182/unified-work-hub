import { useEffect, useMemo, useRef, useState } from 'react';
import { SummaryStrip } from '../../components/SummaryStrip';
import { Link, useNavigate, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  ArrowLeft,
  Copy,
  Lock,
  Receipt,
  Send,
  ShieldCheck,
  Printer,
  Trash2,
  TriangleAlert,
} from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { getJson } from '../../lib/jobs';
import { SendDialog } from './SendDialog';
import { OrderThread } from '../purchases/OrderThread';
import {
  ClientPicker,
  LineWriterBox,
  LinesTable,
  PaperField,
  SaveBadge,
  TotalRow,
  VatQuestion,
  type SaveState,
} from './paper';
import { longDate, paperInput, whenWords } from './paperUtils';
import {
  blankLine,
  eventWords,
  money,
  newKey,
  sendJson,
  statusLabel,
  statusTone,
  toSave,
  totalsFor,
  useQuote,
  type BillTo,
  type CompanyBilling,
  type Quote,
  type QuoteLine,
} from '../../lib/quotes';
import { confirmAction } from '../../lib/confirm';
import { LoadError } from '../../components/PageState';
import { isMissing } from '../../lib/queryClient';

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

/**
 * The quote editor (Sprint 22A, ADR-0046): the quote is the page you type on,
 * laid out as the client will see it. Totals and VAT move as you type; the
 * draft saves itself, and the server's sums are the ones kept.
 */
export function QuoteEditor() {
  const { quoteId } = useParams();
  const quote = useQuote(quoteId);
  if (quote.isLoading) return <p className="text-sm text-text-muted">Opening the quote…</p>;
  if (!quote.data && quote.error && !isMissing(quote.error))
    return <LoadError error={quote.error} onRetry={() => quote.refetch()} />;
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

  async function makeInvoice() {
    setBusy(true);
    setActionError(undefined);
    try {
      const res = await sendJson<{ data: { id: string } }>(
        'POST',
        `billing/quotes/${initial.id}/invoice`,
      );
      void queryClient.invalidateQueries({ queryKey: ['invoices'] });
      navigate(`/invoices/${res.data.id}`);
    } catch (e) {
      setActionError((e as { detail?: string }).detail ?? 'That didn’t work. Try again.');
      setBusy(false);
    }
  }

  async function duplicate() {
    const copy = await sendJson<{ data: Quote }>('POST', `billing/quotes/${initial.id}/duplicate`);
    navigate(`/quotes/${copy.data.id}`);
  }
  async function remove() {
    if (!(await confirmAction(`Remove quote ${initial.number}? This can’t be undone.`))) return;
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
        {meta.status === 'accepted' && meta.invoice_id ? (
          <Link
            to={`/invoices/${meta.invoice_id}`}
            className="inline-flex min-h-10 items-center gap-1 rounded-md border border-border bg-surface px-3 text-sm font-semibold hover:border-brand"
          >
            <Receipt aria-hidden className="h-4 w-4" /> Open the invoice
          </Link>
        ) : null}
        {initial.can_manage && meta.status === 'accepted' && !meta.invoice_id ? (
          <Button type="button" onClick={() => void makeInvoice()} loading={busy}>
            <Receipt aria-hidden className="h-4 w-4" /> Make the invoice
          </Button>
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
          onSent={(q: Quote) => {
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

      <div className="mx-auto w-full max-w-[860px] print:hidden">
        <SummaryStrip subject="quote" id={initial.id} />
      </div>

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
              <span className={editable ? 'hidden print:inline' : ''}>
                {longDate(header.issued_on)}
              </span>
              <input
                type="date"
                value={header.issued_on}
                disabled={!editable}
                onChange={(e) => patchHeader({ issued_on: e.target.value })}
                className={paperInput + ` w-36 text-right print:hidden ${editable ? '' : 'hidden'}`}
              />
            </label>
            <label className="flex items-center justify-end gap-2">
              <span className="whitespace-nowrap text-slate-500">Valid until</span>
              <span className={editable ? 'hidden print:inline' : ''}>
                {longDate(header.valid_until)}
              </span>
              <input
                type="date"
                value={header.valid_until ?? ''}
                disabled={!editable}
                onChange={(e) => patchHeader({ valid_until: e.target.value || null })}
                className={paperInput + ` w-36 text-right print:hidden ${editable ? '' : 'hidden'}`}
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

      {(meta.messages?.length ?? 0) > 0 || meta.status === 'sent' ? (
        <div className="mx-auto w-full max-w-[860px] print:hidden">
          <QuoteQuestions quote={meta} onChange={setMeta} />
        </div>
      ) : null}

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

/** The client's questions on the quote, answered here and sent to them by email (Sprint 23C). */
function QuoteQuestions({ quote, onChange }: { quote: Quote; onChange: (q: Quote) => void }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  return (
    <OrderThread
      title="Questions from the client"
      messages={(quote.messages ?? []).map((m) => ({
        ...m,
        from: m.from === 'client' ? 'supplier' : 'staff',
      }))}
      canWrite={quote.can_manage && Boolean(quote.bill_to.email)}
      busy={busy}
      ourSide="staff"
      error={error}
      placeholder="Answer the client. They get it by email with a link to the quote."
      onSend={async (body) => {
        setBusy(true);
        setError(undefined);
        try {
          const res = await sendJson<{ data: Quote }>('POST', `billing/quotes/${quote.id}/answer`, {
            body,
          });
          onChange(res.data);
          return true;
        } catch (e) {
          setError((e as { detail?: string }).detail ?? 'That didn’t send.');
          return false;
        } finally {
          setBusy(false);
        }
      }}
    />
  );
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

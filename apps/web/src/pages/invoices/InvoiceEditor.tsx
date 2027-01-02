import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { SummaryStrip } from '../../components/SummaryStrip';
import { Link, useNavigate, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  ArrowLeft,
  FileMinus2,
  Lock,
  Printer,
  Send,
  Stamp,
  Trash2,
  TriangleAlert,
  Repeat as RepeatIcon,
} from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import {
  documentTitle,
  invoiceLabel,
  invoiceTone,
  useInvoice,
  type Invoice,
} from '../../lib/invoices';
import {
  blankLine,
  money,
  newKey,
  sendJson,
  totalsFor,
  type BillTo,
  type QuoteLine,
} from '../../lib/quotes';
import { getJson } from '../../lib/jobs';
import {
  ClientPicker,
  LineWriterBox,
  LinesTable,
  PaperField,
  SaveBadge,
  TotalRow,
  type SaveState,
} from '../quotes/paper';
import { longDate, paperInput } from '../quotes/paperUtils';
import { SendDialog } from '../quotes/SendDialog';
import { EInvoicePanel } from './EInvoicePanel';
import { PaymentPanel } from './PaymentPanel';
import { RepeatDialog } from './RepeatDialog';
import { confirmAction } from '../../lib/confirm';

type Header = Pick<
  Invoice,
  | 'client_id'
  | 'client_name'
  | 'bill_to'
  | 'title'
  | 'issued_on'
  | 'due_on'
  | 'prices_include_vat'
  | 'notes'
  | 'terms'
  | 'credit_reason'
>;

/**
 * An invoice or credit note (Sprint 22C, ADR-0048): written on the same
 * paper as a quote. Drafts save themselves; "Issue" gives the number and
 * locks it; mistakes are fixed with a credit note.
 */
export function InvoiceEditor() {
  const { invoiceId } = useParams();
  const invoice = useInvoice(invoiceId);
  if (invoice.isLoading) return <p className="text-sm text-text-muted">Opening the invoice…</p>;
  if (!invoice.data) {
    return (
      <EmptyState
        title="That invoice isn’t here"
        message="It may have been removed, or it belongs to a company you can’t see."
        action={
          <Link to="/invoices" className="text-brand underline">
            Back to invoices
          </Link>
        }
      />
    );
  }
  return <Editor key={`${invoice.data.id}-${invoice.data.status}`} initial={invoice.data} />;
}

function Editor({ initial }: { initial: Invoice }) {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [doc, setDoc] = useState<Invoice>(initial);
  const [header, setHeader] = useState<Header>({
    client_id: initial.client_id,
    client_name: initial.client_name,
    bill_to: initial.bill_to,
    title: initial.title,
    issued_on: initial.issued_on,
    due_on: initial.due_on,
    prices_include_vat: initial.prices_include_vat,
    notes: initial.notes,
    terms: initial.terms,
    credit_reason: initial.credit_reason,
  });
  // "Less deposit paid" lines (ADR-0171) are worked out by the server and shown read-only below the lines.
  const [lines, setLines] = useState<QuoteLine[]>(() => {
    const own = initial.lines.filter((l) => !l.deposit_invoice_id);
    return own.length > 0 ? own.map((l) => ({ ...l, key: newKey() })) : [blankLine()];
  });
  const [repeating, setRepeating] = useState(false);
  const [state, setState] = useState<SaveState>('saved');
  const [changed, setChanged] = useState(0);
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string>();
  const [confirming, setConfirming] = useState(false);
  const [sending, setSending] = useState(false);
  const version = useRef(initial.lock_version);
  const saving = useRef(false);
  const again = useRef(false);
  const latest = useRef({ header, lines });
  useLayoutEffect(() => {
    latest.current = { header, lines };
  });
  const credit = doc.kind === 'credit_note';
  const editable = doc.can_manage && doc.status === 'draft';
  const registered = doc.company.vat_registered === true;
  const deposits = doc.lines.filter((l) => l.deposit_invoice_id);
  const totals = useMemo(() => {
    const own = totalsFor(lines, registered, header.prices_include_vat, doc.company.vat_rate_bp);
    const less = doc.lines.filter((l) => l.deposit_invoice_id);
    return {
      ...own,
      subtotal_minor: own.subtotal_minor + less.reduce((a, l) => a + l.net_minor, 0),
      vat_minor: own.vat_minor + less.reduce((a, l) => a + l.vat_minor, 0),
      total_minor: own.total_minor + less.reduce((a, l) => a + l.total_minor, 0),
    };
  }, [lines, registered, header.prices_include_vat, doc.company.vat_rate_bp, doc.lines]);
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  const label = invoiceLabel({
    kind: doc.kind,
    status: doc.status,
    overdue:
      !credit &&
      doc.status === 'issued' &&
      doc.balance_minor > 0 &&
      doc.due_on !== null &&
      doc.due_on < today,
    total_minor: doc.totals.total_minor,
    credited_minor: doc.credited_minor,
    paid_minor: doc.paid_minor,
  });
  const nameWord = credit ? 'credit note' : 'invoice';
  const needsAddress =
    !credit && registered && totals.total_minor > 500000 && !header.bill_to.address?.trim();

  function touch() {
    setChanged((n) => n + 1);
    setState('waiting');
  }
  const patchHeader = (p: Partial<Header>) => {
    setHeader((h) => ({ ...h, ...p }));
    touch();
  };
  const patchBillTo = (p: Partial<BillTo>) => {
    setHeader((h) => ({ ...h, bill_to: { ...h.bill_to, ...p } }));
    touch();
  };

  async function save(): Promise<boolean> {
    if (saving.current) {
      again.current = true;
      return false;
    }
    saving.current = true;
    setState('saving');
    try {
      const { header: h, lines: ls } = latest.current;
      const res = await sendJson<{ data: Invoice }>('PUT', `billing/invoices/${doc.id}`, {
        lock_version: version.current,
        client_id: h.client_id,
        bill_to: h.bill_to,
        title: h.title,
        issued_on: h.issued_on,
        due_on: credit ? null : h.due_on,
        prices_include_vat: h.prices_include_vat,
        notes: h.notes,
        terms: h.terms,
        ...(credit ? { credit_reason: h.credit_reason } : {}),
        lines: ls
          .filter(
            (l) => l.kind === 'heading' || l.description.trim() !== '' || l.unit_price_minor > 0,
          )
          .map((l) => ({
            kind: l.kind,
            description: l.description,
            item_id: l.item_id,
            quantity_milli: l.quantity_milli,
            unit: l.unit,
            unit_price_minor: l.unit_price_minor,
            discount_bp: l.discount_bp,
            vat_code: l.vat_code === 'none' ? 'standard' : l.vat_code,
          })),
      });
      version.current = res.data.lock_version;
      setDoc(res.data);
      queryClient.setQueryData(['invoice', doc.id], res.data);
      void queryClient.invalidateQueries({ queryKey: ['invoices'] });
      setState(again.current ? 'waiting' : 'saved');
      return true;
    } catch (e) {
      setState((e as { status?: number }).status === 409 ? 'conflict' : 'failed');
      again.current = false;
      return false;
    } finally {
      saving.current = false;
      if (again.current) {
        again.current = false;
        void save();
      }
    }
  }

  useEffect(() => {
    if (changed === 0 || !editable) return;
    const t = window.setTimeout(() => void save(), 800);
    return () => window.clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [changed]);

  async function act(run: () => Promise<void>) {
    setBusy(true);
    setProblem(undefined);
    try {
      await run();
    } catch (e) {
      setProblem((e as { detail?: string }).detail ?? 'That didn’t work. Try again.');
    } finally {
      setBusy(false);
    }
  }

  const issue = () =>
    act(async () => {
      if (state !== 'saved') await save();
      const res = await sendJson<{ data: Invoice }>('POST', `billing/invoices/${doc.id}/issue`);
      queryClient.setQueryData(['invoice', doc.id], res.data);
      void queryClient.invalidateQueries({ queryKey: ['invoices'] });
      setConfirming(false);
    });
  const makeCredit = () =>
    act(async () => {
      const res = await sendJson<{ data: Invoice }>('POST', `billing/invoices/${doc.id}/credit`);
      void queryClient.invalidateQueries({ queryKey: ['invoices'] });
      navigate(`/invoices/${res.data.id}`);
    });
  const remove = () =>
    act(async () => {
      if (!(await confirmAction(`Remove this draft ${nameWord}?`))) return;
      await sendJson('DELETE', `billing/invoices/${doc.id}`);
      await queryClient.invalidateQueries({ queryKey: ['invoices'] });
      navigate('/invoices');
    });

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-2 print:hidden">
        <Link
          to="/invoices"
          className="inline-flex items-center gap-1 text-sm text-text-muted hover:text-brand"
        >
          <ArrowLeft aria-hidden className="h-4 w-4" /> Invoices
        </Link>
        <span
          className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${invoiceTone[label] ?? ''}`}
        >
          {label}
        </span>
        <span className="flex-1" />
        {editable ? <SaveBadge state={state} onRetry={() => void save()} /> : null}
        {editable ? (
          <Button type="button" onClick={() => setConfirming(true)}>
            <Stamp aria-hidden className="h-4 w-4" /> Issue {nameWord}
          </Button>
        ) : null}
        {doc.can_manage && !credit && doc.status === 'issued' && doc.balance_minor > 0 ? (
          <Button type="button" onClick={() => setSending(true)}>
            <Send aria-hidden className="h-4 w-4" /> Send
          </Button>
        ) : null}
        {doc.can_manage && !credit && doc.status === 'issued' && doc.balance_minor > 0 ? (
          <Button
            type="button"
            variant="secondary"
            onClick={() => void makeCredit()}
            loading={busy}
          >
            <FileMinus2 aria-hidden className="h-4 w-4" /> Credit note
          </Button>
        ) : null}
        {doc.can_manage && !credit && !doc.is_deposit && !doc.repeat && !doc.recurring_id ? (
          <Button type="button" variant="secondary" onClick={() => setRepeating(true)}>
            <RepeatIcon aria-hidden className="h-4 w-4" /> Repeat
          </Button>
        ) : null}
        {doc.repeat ? (
          <Link
            to="/invoices?view=repeat"
            className="inline-flex min-h-10 items-center gap-1 rounded-md border border-border bg-surface px-3 text-sm hover:border-brand"
          >
            <RepeatIcon aria-hidden className="h-4 w-4" />
            {doc.recurring_id ? 'Made by a repeat' : 'Repeats'}
            {doc.repeat.next_on
              ? ` · next ${longDate(doc.repeat.next_on)}`
              : doc.repeat.status === 'paused'
                ? ' · paused'
                : ''}
          </Link>
        ) : null}
        <Button type="button" variant="secondary" onClick={() => window.print()}>
          <Printer aria-hidden className="h-4 w-4" /> Print or save as PDF
        </Button>
        {editable ? (
          <Button
            type="button"
            variant="secondary"
            onClick={() => void remove()}
            aria-label={`Remove ${nameWord}`}
          >
            <Trash2 aria-hidden className="h-4 w-4 text-danger" />
          </Button>
        ) : null}
      </div>

      {problem ? (
        <p
          role="alert"
          className="mx-auto w-full max-w-[860px] rounded-md bg-rose-50 p-3 text-sm text-danger print:hidden"
        >
          {problem}
        </p>
      ) : null}
      {state === 'conflict' ? (
        <p
          role="alert"
          className="mx-auto flex w-full max-w-[860px] items-center gap-2 rounded-md bg-amber-50 p-3 text-sm text-warning print:hidden"
        >
          <TriangleAlert aria-hidden className="h-4 w-4" /> Someone else changed this while you were
          working.
          <button
            type="button"
            className="font-semibold underline"
            onClick={() => window.location.reload()}
          >
            Reload
          </button>
        </p>
      ) : null}

      {confirming ? (
        <section
          role="dialog"
          aria-label={`Issue this ${nameWord}`}
          className="mx-auto flex w-full max-w-[860px] flex-col gap-2 rounded-lg border border-brand/40 bg-brand/5 p-4 text-sm print:hidden"
        >
          <p className="font-semibold">
            Issue this {nameWord} for {money(totals.total_minor)}?
          </p>
          <p>
            It gets the next number (
            {credit ? doc.company.credit_prefix : doc.company.invoice_prefix}…) and can’t be changed
            afterwards.
            {credit ? '' : ' If something’s wrong later, you fix it with a credit note.'}
          </p>
          {needsAddress ? (
            <p className="text-warning">
              A tax invoice over R5 000 needs the client’s address. Add it under “Bill to” first.
            </p>
          ) : null}
          <div className="flex gap-2">
            <Button
              type="button"
              onClick={() => void issue()}
              loading={busy}
              disabled={needsAddress}
            >
              Issue it
            </Button>
            <Button type="button" variant="ghost" onClick={() => setConfirming(false)}>
              Not yet
            </Button>
          </div>
        </section>
      ) : null}

      {doc.status === 'issued' ? (
        <p className="mx-auto flex w-full max-w-[860px] flex-wrap items-center gap-2 rounded-md bg-slate-50 p-3 text-sm text-slate-700 print:hidden">
          <Lock aria-hidden className="h-4 w-4" />
          {credit ? (
            <>
              Issued credit note
              {doc.credited_invoice ? (
                <>
                  {' '}
                  for invoice{' '}
                  <Link
                    to={`/invoices/${doc.credited_invoice.id}`}
                    className="text-brand underline"
                  >
                    {doc.credited_invoice.number}
                  </Link>
                </>
              ) : null}
              .
            </>
          ) : (
            <>
              Issued{doc.due_on ? `, due ${longDate(doc.due_on)}` : ''}.
              {doc.credited_minor > 0
                ? ` Credited ${money(doc.credited_minor)}; ${money(doc.balance_minor)} left.`
                : ''}
              {doc.credit_notes.map((c) => (
                <Link key={c.id} to={`/invoices/${c.id}`} className="text-brand underline">
                  {c.number ?? 'Draft credit note'}
                </Link>
              ))}
            </>
          )}
        </p>
      ) : null}

      {sending && doc.number ? (
        <SendDialog
          kind="invoice"
          quote={{
            id: doc.id,
            number: doc.number,
            bill_to: header.bill_to,
            totals: { ...doc.totals, total_minor: doc.balance_minor },
          }}
          onClose={() => setSending(false)}
          onSent={(i: Invoice) => {
            setDoc(i);
            queryClient.setQueryData(['invoice', doc.id], i);
          }}
        />
      ) : null}

      {repeating ? (
        <RepeatDialog
          invoiceId={doc.id}
          totalMinor={totals.total_minor}
          clientEmail={doc.bill_to.email ?? null}
          onClose={() => setRepeating(false)}
          onDone={(r) => {
            setRepeating(false);
            setDoc({
              ...doc,
              repeat: { id: r.id, frequency: r.frequency, status: r.status, next_on: r.next_on },
            });
          }}
        />
      ) : null}

      <div className="mx-auto w-full max-w-[860px] print:hidden">
        <SummaryStrip subject="invoice" id={initial.id} />
      </div>

      {!credit && doc.status === 'issued' ? (
        <PaymentPanel
          invoice={doc}
          onChange={(i) => {
            setDoc(i);
            queryClient.setQueryData(['invoice', doc.id], i);
            void queryClient.invalidateQueries({ queryKey: ['invoices'] });
          }}
        />
      ) : null}

      <EInvoicePanel
        invoiceId={doc.id}
        number={doc.number}
        version={`${doc.status}:${JSON.stringify(doc.bill_to)}`}
      />

      {editable && !credit ? (
        <LineWriterBox
          companyId={doc.company_id}
          onAdd={(added) => {
            setLines((ls) => [
              ...ls.filter((l) => l.description.trim() !== '' || l.kind === 'heading'),
              ...added,
            ]);
            touch();
          }}
        />
      ) : null}

      <article
        data-print-page
        aria-label={`${credit ? 'Credit note' : 'Invoice'} ${doc.number ?? 'draft'}`}
        className="mx-auto w-full max-w-[860px] rounded-lg bg-white p-6 text-slate-900 shadow-md ring-1 ring-border sm:p-10 print:max-w-none print:p-0 print:shadow-none print:ring-0"
      >
        <header
          className="flex flex-wrap items-start justify-between gap-6 border-b-4 pb-6"
          style={{ borderColor: doc.company.color }}
        >
          <div className="min-w-0 text-sm leading-5">
            <p className="text-lg font-bold">
              {doc.company.legal_name ?? doc.company.company_name}
            </p>
            {doc.company.address ? (
              <p className="whitespace-pre-line text-slate-600">{doc.company.address}</p>
            ) : null}
            {registered && doc.company.vat_number ? (
              <p className="text-slate-600">VAT no. {doc.company.vat_number}</p>
            ) : null}
            {doc.company.registration_number ? (
              <p className="text-slate-600">Reg. no. {doc.company.registration_number}</p>
            ) : null}
          </div>
          <div className="text-right text-sm">
            <p className="text-3xl font-bold tracking-wide" style={{ color: doc.company.color }}>
              {documentTitle(doc.kind, registered)}
            </p>
            <p className="font-mono text-slate-600">{doc.number ?? 'Number given when issued'}</p>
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
            {!credit ? (
              <label className="flex items-center justify-end gap-2">
                <span className="whitespace-nowrap text-slate-500">Due</span>
                <span className={editable ? 'hidden print:inline' : ''}>
                  {longDate(header.due_on)}
                </span>
                <input
                  type="date"
                  value={header.due_on ?? ''}
                  disabled={!editable}
                  onChange={(e) => patchHeader({ due_on: e.target.value || null })}
                  className={
                    paperInput + ` w-36 text-right print:hidden ${editable ? '' : 'hidden'}`
                  }
                />
              </label>
            ) : doc.credited_invoice ? (
              <p className="text-slate-500">For invoice {doc.credited_invoice.number}</p>
            ) : null}
            {doc.quote_number && !credit ? (
              <p className="text-slate-500">From quote {doc.quote_number}</p>
            ) : null}
          </div>
        </header>

        <section className="grid gap-6 py-6 sm:grid-cols-2">
          <div className="flex flex-col gap-1 text-sm">
            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">
              {credit ? 'Credit to' : 'Bill to'}
            </p>
            {editable && !credit ? (
              <ClientPicker
                companyId={doc.company_id}
                value={
                  header.client_id ? { id: header.client_id, name: header.client_name ?? '' } : null
                }
                onPick={async (c) => {
                  if (!c) {
                    patchHeader({ client_id: null, client_name: null });
                    return;
                  }
                  const remembered = await getJson<{ data: Partial<BillTo> }>(
                    `billing/clients/${c.id}/bill-to?company_id=${doc.company_id}`,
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
            {needsAddress && editable ? (
              <p className="text-xs text-warning print:hidden">
                A tax invoice over R5 000 needs the client’s address.
              </p>
            ) : null}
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
            {!credit ? (
              <PaperField
                label="Their order number or reference"
                value={header.bill_to.reference ?? null}
                disabled={!editable}
                onChange={(v) => patchBillTo({ reference: v })}
              />
            ) : null}
          </div>
          <div className="flex flex-col gap-1 text-sm">
            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">
              {credit ? 'Reason for the credit' : 'For'}
            </p>
            {credit ? (
              <input
                aria-label="Reason for the credit"
                value={header.credit_reason ?? ''}
                disabled={!editable}
                placeholder="For example: two access points returned"
                onChange={(e) => patchHeader({ credit_reason: e.target.value || null })}
                className={paperInput + ' font-semibold'}
              />
            ) : (
              <input
                aria-label="What the invoice is for"
                value={header.title ?? ''}
                disabled={!editable}
                placeholder="What is this invoice for?"
                onChange={(e) => patchHeader({ title: e.target.value || null })}
                className={paperInput + ' text-lg font-semibold'}
              />
            )}
            {credit && editable ? (
              <p className="text-xs text-text-muted print:hidden">
                Lower the quantities or prices to what you’re crediting, and remove lines you
                aren’t.
              </p>
            ) : null}
          </div>
        </section>

        <LinesTable
          companyId={doc.company_id}
          lines={lines}
          editable={editable}
          registered={registered}
          inclusive={header.prices_include_vat}
          rateBp={doc.company.vat_rate_bp}
          allowOptional={false}
          onPatch={(key, p) => {
            setLines((ls) => ls.map((l) => (l.key === key ? { ...l, ...p } : l)));
            touch();
          }}
          onSet={(next) => {
            setLines(next);
            touch();
          }}
        />

        {deposits.length > 0 ? (
          <ul
            aria-label="Deposits taken off"
            className="mt-2 flex flex-col gap-1 border-t border-slate-200 pt-2 text-sm"
          >
            {deposits.map((l) => (
              <li key={l.id} className="flex items-center justify-between gap-3">
                <Link to={`/invoices/${l.deposit_invoice_id}`} className="underline">
                  {l.description}
                </Link>
                <span className="tabular-nums">{money(l.total_minor)}</span>
              </li>
            ))}
          </ul>
        ) : null}

        <section className="mt-6 flex flex-col items-end gap-1 text-sm">
          <TotalRow
            label={registered ? 'Total before VAT' : 'Subtotal'}
            value={totals.subtotal_minor}
          />
          {registered ? (
            <TotalRow label={`VAT ${doc.company.vat_rate_bp / 100}%`} value={totals.vat_minor} />
          ) : null}
          <div
            className="mt-1 flex w-72 items-center justify-between border-t-2 pt-2 text-lg font-bold"
            style={{ borderColor: doc.company.color }}
          >
            <span>{credit ? 'Credit' : 'Total'}</span>
            <span className="tabular-nums">{money(totals.total_minor)}</span>
          </div>
          {!registered ? <p className="text-xs text-slate-500">No VAT charged.</p> : null}
        </section>

        <section className="mt-8 grid gap-6 text-sm sm:grid-cols-2">
          {!credit && doc.company.bank_details ? (
            <div>
              <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                How to pay
              </p>
              <p className="whitespace-pre-line">{doc.company.bank_details}</p>
              <p>Reference: {doc.number ?? 'the invoice number'}</p>
            </div>
          ) : (
            <PaperField
              label="Notes for the client"
              value={header.notes}
              disabled={!editable}
              multiline
              onChange={(v) => patchHeader({ notes: v })}
            />
          )}
          {!credit ? (
            <PaperField
              label="Terms"
              value={header.terms}
              disabled={!editable}
              multiline
              onChange={(v) => patchHeader({ terms: v })}
            />
          ) : null}
        </section>
      </article>
    </div>
  );
}

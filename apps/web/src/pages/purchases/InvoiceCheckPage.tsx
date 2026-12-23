import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  AlertTriangle,
  ArrowLeft,
  Ban,
  CheckCircle2,
  ExternalLink,
  ShieldAlert,
  Sparkles,
  XCircle,
} from 'lucide-react';
import { Button } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { money, sendJson } from '../../lib/quotes';
import {
  checkNames,
  invoiceStatusWords,
  type InvoiceCheck,
  parseRand,
  randInput,
  routedWords,
  useSupplierInvoice,
  type SupplierInvoice,
} from '../../lib/purchasing';
import { FormMessage } from '../auth/AuthLayout';
import { Chip } from './parts';
import { OrderThread } from './OrderThread';

const input = 'min-h-11 w-full rounded-md border border-border bg-background px-3 font-normal';

/** Checking a supplier invoice the AI read (Sprint 23C): the invoice beside what was read, then confirm or reject. */
export function InvoiceCheckPage() {
  const { invoiceId } = useParams();
  const invoice = useSupplierInvoice(invoiceId);
  const i = invoice.data;
  if (invoice.isLoading) return <p className="text-sm text-text-muted">Loading…</p>;
  if (!i) return <p className="text-sm text-text-muted">This invoice isn’t available.</p>;
  return <Checker key={`${i.id}-${i.lock_version}-${i.status}`} invoice={i} />;
}

function Checker({ invoice: i }: { invoice: SupplierInvoice }) {
  const queryClient = useQueryClient();
  const save = useSubmit();
  const act = useSubmit();
  const [draft, setDraft] = useState({
    company_id: i.company_id ?? '',
    order_id: i.order?.id ?? '',
    supplier_name: i.supplier_name ?? '',
    supplier_vat_number: i.supplier_vat_number ?? '',
    invoice_number: i.invoice_number ?? '',
    invoice_date: i.invoice_date ?? '',
    due_date: i.due_date ?? '',
    subtotal: randInput(i.subtotal_minor),
    vat: randInput(i.vat_minor),
    total: randInput(i.total_minor),
  });
  const [rejecting, setRejecting] = useState(false);
  const [reasons, setReasons] = useState<Record<string, string>>({});
  const [reason, setReason] = useState('');
  const put = (d: SupplierInvoice) => {
    queryClient.setQueryData(['purchasing', 'supplier-invoice', d.id], d);
    void queryClient.invalidateQueries({ queryKey: ['purchasing', 'supplier-invoices'] });
  };
  const ai = (k: string) => i.read_by_ai.includes(k);
  const sub = parseRand(draft.subtotal) ?? 0;
  const vat = parseRand(draft.vat) ?? 0;
  const total = parseRand(draft.total) ?? 0;
  const adds = sub + vat === total;

  function body() {
    return {
      lock_version: i.lock_version,
      company_id: draft.company_id || null,
      order_id: draft.order_id || null,
      supplier_name: draft.supplier_name || null,
      supplier_vat_number: draft.supplier_vat_number || null,
      invoice_number: draft.invoice_number || null,
      invoice_date: draft.invoice_date || null,
      due_date: draft.due_date || null,
      subtotal_minor: sub,
      vat_minor: vat,
      total_minor: total,
    };
  }

  async function confirm() {
    const saved = await save.run(() =>
      sendJson<{ data: SupplierInvoice }>('PATCH', `purchasing/supplier-invoices/${i.id}`, body()),
    );
    if (!saved) return;
    const done = await act.run(() =>
      sendJson<{ data: SupplierInvoice }>('POST', `purchasing/supplier-invoices/${i.id}/confirm`, {
        reasons,
      }),
    );
    put(done?.data ?? saved.data);
  }

  async function reject() {
    const done = await act.run(() =>
      sendJson<{ data: SupplierInvoice }>('POST', `purchasing/supplier-invoices/${i.id}/reject`, {
        reason,
      }),
    );
    if (done) put(done.data);
  }

  const field = (k: keyof typeof draft, label: string, type = 'text', aiKey?: string) => (
    <label className="flex flex-col gap-1 text-sm font-medium">
      <span className="flex items-center gap-1">
        {label}
        {aiKey && ai(aiKey) && i.can_edit ? (
          <span
            title="Read by the AI: check it"
            className="inline-flex items-center gap-0.5 rounded bg-violet-100 px-1 text-[10px] font-semibold text-violet-800"
          >
            <Sparkles aria-hidden className="h-3 w-3" /> AI
          </span>
        ) : null}
      </span>
      <input
        type={type}
        value={draft[k]}
        disabled={!i.can_edit}
        inputMode={['subtotal', 'vat', 'total'].includes(k) ? 'decimal' : undefined}
        onChange={(e) => setDraft((d) => ({ ...d, [k]: e.target.value }))}
        className={input}
      />
    </label>
  );

  return (
    <div className="flex flex-col gap-4">
      <Link
        to="/purchases?tab=invoices"
        className="inline-flex items-center gap-1 text-sm text-text-muted"
      >
        <ArrowLeft aria-hidden className="h-4 w-4" /> Supplier invoices
      </Link>
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p className="font-mono text-sm text-text-muted">{i.reference}</p>
          <h1 className="text-2xl font-bold">
            {i.supplier_name ?? 'Supplier invoice'}
            {i.invoice_number ? ` · ${i.invoice_number}` : ''}
          </h1>
          <p className="text-sm text-text-muted">
            {i.source === 'email'
              ? `Emailed by ${i.from.name ?? i.from.email}`
              : i.source === 'portal'
                ? 'Sent in the supplier portal'
                : 'Added by hand'}{' '}
            ·{' '}
            {new Date(i.received_at).toLocaleString('en-ZA', {
              day: 'numeric',
              month: 'short',
              hour: '2-digit',
              minute: '2-digit',
            })}
          </p>
        </div>
        <Chip
          status={
            {
              to_check: 'awaiting_approval',
              reading: 'draft',
              confirmed: 'approved',
              rejected: 'declined',
            }[i.status]
          }
          label={invoiceStatusWords[i.status]}
        />
      </header>
      {i.payment_hold ? (
        <p
          role="alert"
          className="flex items-center gap-2 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm font-medium text-red-900"
        >
          <ShieldAlert aria-hidden className="h-4 w-4" /> Don’t pay yet: this supplier’s bank
          details changed and haven’t been checked by phone.
        </p>
      ) : null}
      {i.status === 'reading' ? (
        <p role="status" className="rounded-md bg-violet-50 px-3 py-2 text-sm text-violet-900">
          The AI is reading the invoice…
        </p>
      ) : null}
      {!i.looks_like_invoice ? (
        <p role="alert" className="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
          This doesn’t look like an invoice. Check the file before confirming.
        </p>
      ) : null}
      {i.status === 'rejected' ? (
        <p className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-900">
          Rejected: {i.rejected_reason}. The supplier was told by email.
        </p>
      ) : null}
      {i.status === 'confirmed' ? (
        <p className="rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-900">
          Confirmed. Its VAT is in the VAT summary for {i.company}.
        </p>
      ) : null}

      <div className="grid gap-4 lg:grid-cols-2">
        <section
          className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-3 shadow-sm"
          aria-label="The invoice"
        >
          {i.file.shows_inline ? (
            <img
              src={i.file.url}
              alt={`Invoice ${i.invoice_number ?? ''}`}
              className="max-h-[720px] w-full rounded-md object-contain"
            />
          ) : (
            <div className="flex flex-1 flex-col items-center justify-center gap-2 rounded-md bg-background p-10 text-center text-sm text-text-muted">
              <p>{i.file.name}</p>
            </div>
          )}
          <a
            href={i.file.url}
            target="_blank"
            rel="noreferrer"
            className="inline-flex items-center gap-1 self-start text-sm font-medium underline"
          >
            <ExternalLink aria-hidden className="h-4 w-4" /> Open the invoice
          </a>
        </section>

        <section
          className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
          aria-label="What it says"
        >
          <label className="flex flex-col gap-1 text-sm font-medium">
            Company
            <select
              value={draft.company_id}
              disabled={!i.can_edit}
              onChange={(e) =>
                setDraft((d) => ({ ...d, company_id: e.target.value, order_id: '' }))
              }
              className={input}
            >
              <option value="">Which company is it for?</option>
              {i.companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
              {i.company_id && !i.companies.some((c) => c.id === i.company_id) ? (
                <option value={i.company_id}>{i.company}</option>
              ) : null}
            </select>
            {i.company_id && i.routed_by ? (
              <span className="text-xs font-normal text-text-muted">
                Routed {routedWords[i.routed_by] ?? ''}.
              </span>
            ) : null}
          </label>
          <div className="grid gap-3 sm:grid-cols-2">
            {field('supplier_name', 'Supplier', 'text', 'supplier_name')}
            {field('supplier_vat_number', 'Supplier’s VAT number', 'text', 'supplier_vat_number')}
            {field('invoice_number', 'Their invoice number', 'text', 'invoice_number')}
            <label className="flex flex-col gap-1 text-sm font-medium">
              Our order
              <select
                value={draft.order_id}
                disabled={!i.can_edit}
                onChange={(e) => setDraft((d) => ({ ...d, order_id: e.target.value }))}
                className={input}
              >
                <option value="">
                  {i.order_number_seen ? `No match for “${i.order_number_seen}”` : 'No order'}
                </option>
                {[
                  ...(i.order ? [i.order] : []),
                  ...i.order_choices.filter((o) => o.id !== i.order?.id),
                ].map((o) => (
                  <option key={o.id} value={o.id}>
                    {o.number} · {money(o.total_minor)}
                  </option>
                ))}
              </select>
            </label>
            {field('invoice_date', 'Invoice date', 'date', 'invoice_date')}
            {field('due_date', 'Due', 'date', 'due_date')}
          </div>
          <div className="grid gap-3 sm:grid-cols-3">
            {field('subtotal', 'Before VAT (R)', 'text', 'subtotal_minor')}
            {field('vat', 'VAT (R)', 'text', 'vat_minor')}
            {field('total', 'Total (R)', 'text', 'total_minor')}
          </div>
          {i.can_edit && (i.checks ?? []).length ? (
            <ChecksPanel
              checks={i.checks ?? []}
              reasons={reasons}
              onReason={(k, v) => setReasons((r) => ({ ...r, [k]: v }))}
            />
          ) : null}
          {(i.overrides ?? []).length ? (
            <ul className="rounded-md bg-background p-3 text-sm" aria-label="Warnings passed">
              {i.overrides!.map((o) => (
                <li key={o.check}>
                  <span className="font-medium">{checkNames[o.check] ?? o.check}:</span> {o.reason}{' '}
                  <span className="text-text-muted">({o.by})</span>
                </li>
              ))}
            </ul>
          ) : null}
          {!adds && i.can_edit ? (
            <p role="alert" className="text-sm text-amber-800">
              Before VAT plus VAT is {money(sub + vat)}, not {money(total)}.
            </p>
          ) : null}
          {i.order && i.can_edit && total !== i.order.total_minor ? (
            <p className="text-sm text-amber-800">
              The order {i.order.number} was for {money(i.order.total_minor)};{' '}
              {money(i.order.received_minor)} has arrived.
            </p>
          ) : null}
          <FormMessage
            message={
              save.message ??
              act.message ??
              Object.values({ ...save.fieldErrors, ...act.fieldErrors })[0]
            }
          />
          {i.can_edit ? (
            rejecting ? (
              <div className="flex flex-col gap-2">
                <label className="flex flex-col gap-1 text-sm font-medium">
                  Why can’t you accept it? (the supplier sees this)
                  <input
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                    maxLength={500}
                    placeholder="e.g. Our VAT number is missing"
                    className={input}
                  />
                </label>
                <div className="flex gap-2">
                  <Button
                    type="button"
                    variant="danger"
                    onClick={() => void reject()}
                    disabled={!reason.trim()}
                    loading={act.busy}
                  >
                    Reject and tell the supplier
                  </Button>
                  <Button type="button" variant="ghost" onClick={() => setRejecting(false)}>
                    Back
                  </Button>
                </div>
              </div>
            ) : (
              <div className="flex flex-wrap gap-2">
                <Button
                  type="button"
                  onClick={() => void confirm()}
                  loading={save.busy || act.busy}
                  disabled={
                    !draft.company_id ||
                    !adds ||
                    i.status === 'reading' ||
                    (i.checks ?? []).some(
                      (c) =>
                        c.level === 'block' || (c.level === 'warn' && !reasons[c.check]?.trim()),
                    )
                  }
                >
                  <CheckCircle2 aria-hidden className="h-4 w-4" /> It’s right: confirm
                </Button>
                <Button type="button" variant="ghost" onClick={() => setRejecting(true)}>
                  <XCircle aria-hidden className="h-4 w-4" /> Reject
                </Button>
              </div>
            )
          ) : null}
        </section>
      </div>

      <OrderThread
        messages={i.messages}
        canWrite={i.can_write}
        busy={act.busy}
        ourSide="staff"
        placeholder={`Ask ${i.supplier_name ?? 'the supplier'} about this invoice. They reply by email and it lands here.`}
        error={act.message}
        onSend={async (text) => {
          const done = await act.run(() =>
            sendJson<{ data: SupplierInvoice }>(
              'POST',
              `purchasing/supplier-invoices/${i.id}/messages`,
              { body: text },
            ),
          );
          if (done) put(done.data);
          return Boolean(done);
        }}
      />
    </div>
  );
}

/** What the checks found: duplicates block; each warning needs a reason before confirming (Sprint 23D). */
function ChecksPanel({
  checks,
  reasons,
  onReason,
}: {
  checks: InvoiceCheck[];
  reasons: Record<string, string>;
  onReason: (check: string, reason: string) => void;
}) {
  return (
    <section
      aria-label="Checks"
      className="flex flex-col gap-2 rounded-lg border border-border p-3"
    >
      <h3 className="text-sm font-semibold">Checks</h3>
      {checks.map((c) => (
        <div key={c.check} className="flex flex-col gap-1 text-sm">
          <p
            className={`flex items-start gap-2 ${c.level === 'block' ? 'text-red-800' : c.level === 'warn' ? 'text-amber-900' : 'text-emerald-800'}`}
          >
            {c.level === 'block' ? (
              <Ban aria-hidden className="mt-0.5 h-4 w-4 shrink-0" />
            ) : c.level === 'warn' ? (
              <AlertTriangle aria-hidden className="mt-0.5 h-4 w-4 shrink-0" />
            ) : (
              <CheckCircle2 aria-hidden className="mt-0.5 h-4 w-4 shrink-0" />
            )}
            <span>
              <span className="font-semibold">{checkNames[c.check] ?? c.check}.</span> {c.words}{' '}
              {c.other ? (
                <Link className="underline" to={`/purchases/invoices/${c.other.id}`}>
                  Open {c.other.reference}
                </Link>
              ) : null}
            </span>
          </p>
          {c.level === 'warn' ? (
            <input
              value={reasons[c.check] ?? ''}
              onChange={(e) => onReason(c.check, e.target.value)}
              maxLength={300}
              aria-label={`Why it’s fine: ${checkNames[c.check] ?? c.check}`}
              placeholder="Why it’s fine (kept with the invoice)"
              className="ml-6 min-h-10 rounded-md border border-border bg-background px-3"
            />
          ) : null}
        </div>
      ))}
    </section>
  );
}

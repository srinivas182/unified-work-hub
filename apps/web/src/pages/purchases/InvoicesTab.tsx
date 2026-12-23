import { useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Check, Copy, FileText, Inbox, Upload } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { money, sendForm } from '../../lib/quotes';
import {
  invoiceStatusWords,
  useSupplierInvoices,
  type InvoiceAddress,
  type SupplierInvoice,
} from '../../lib/purchasing';
import { FormMessage } from '../auth/AuthLayout';
import { Chip } from './parts';

const statusTone: Record<string, string> = {
  to_check: 'awaiting_approval',
  reading: 'draft',
  confirmed: 'approved',
  rejected: 'declined',
};

/** The addresses suppliers send invoices to, each with a copy button. */
export function InvoiceAddresses({ addresses }: { addresses: InvoiceAddress[] }) {
  const [copied, setCopied] = useState<string | null>(null);
  if (addresses.length === 0) return null;
  return (
    <section className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm">
      <h2 className="flex items-center gap-2 font-semibold">
        <Inbox aria-hidden className="h-5 w-5 text-brand" /> Where suppliers send invoices
      </h2>
      <p className="text-sm text-text-muted">
        Give suppliers one of these addresses, or forward invoices to it. The AI reads each invoice
        and finds the right company; you check it.
      </p>
      <ul className="flex flex-col gap-1">
        {addresses.map((a) => (
          <li key={a.address} className="flex flex-wrap items-center gap-2 text-sm">
            <span className="w-56 text-text-muted">{a.company}</span>
            <code className="rounded bg-background px-2 py-1 text-xs">{a.address}</code>
            <button
              type="button"
              aria-label={`Copy ${a.company} address`}
              onClick={() =>
                void navigator.clipboard
                  ?.writeText(a.address)
                  .then(() => setCopied(a.address))
                  .catch(() => undefined)
              }
              className="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs hover:bg-background"
            >
              {copied === a.address ? (
                <Check aria-hidden className="h-3.5 w-3.5 text-emerald-700" />
              ) : (
                <Copy aria-hidden className="h-3.5 w-3.5" />
              )}
              {copied === a.address ? 'Copied' : 'Copy'}
            </button>
          </li>
        ))}
      </ul>
    </section>
  );
}

/** Supplier invoices: to check first, with where each came from and the company it was routed to (Sprint 23C). */
export function InvoicesTab({ companyId }: { companyId: string | undefined }) {
  const invoices = useSupplierInvoices();
  const upload = useSubmit();
  const input = useRef<HTMLInputElement>(null);
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const rows = invoices.data?.invoices ?? [];

  async function add(file: File) {
    if (!companyId) return;
    const body = new FormData();
    body.append('company_id', companyId);
    body.append('file', file);
    const done = await upload.run(() =>
      sendForm<{ data: SupplierInvoice }>('purchasing/supplier-invoices', body),
    );
    if (done) {
      void queryClient.invalidateQueries({ queryKey: ['purchasing', 'supplier-invoices'] });
      navigate(`/purchases/invoices/${done.data.id}`);
    }
  }

  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center gap-2">
        <Button
          type="button"
          variant="secondary"
          onClick={() => input.current?.click()}
          loading={upload.busy}
        >
          <Upload aria-hidden className="h-4 w-4" /> Add an invoice
        </Button>
        <input
          ref={input}
          type="file"
          hidden
          accept="application/pdf,image/*"
          data-testid="invoice-input"
          onChange={(e) => {
            const f = e.target.files?.[0];
            e.target.value = '';
            if (f) void add(f);
          }}
        />
        <FormMessage message={upload.message ?? Object.values(upload.fieldErrors)[0]} />
      </div>
      {invoices.isLoading ? (
        <p className="text-sm text-text-muted">Loading invoices…</p>
      ) : rows.length === 0 ? (
        <EmptyState
          title="No supplier invoices yet"
          message="Invoices sent to your invoice addresses, or through the supplier portal, land here to check."
          icon={FileText}
        />
      ) : (
        <ul className="divide-y divide-border overflow-hidden rounded-lg border border-border bg-surface shadow-sm">
          {rows.map((r) => (
            <li key={r.id}>
              <Link
                to={`/purchases/invoices/${r.id}`}
                className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 hover:bg-background"
              >
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-semibold">
                    {r.supplier_name ?? 'Reading…'}
                    {r.invoice_number ? (
                      <span className="font-normal text-text-muted"> · {r.invoice_number}</span>
                    ) : null}
                  </span>
                  <span className="block truncate text-sm text-text-muted">
                    {r.company ?? 'Which company?'} ·{' '}
                    {r.source === 'email'
                      ? 'by email'
                      : r.source === 'portal'
                        ? 'from the portal'
                        : 'added by hand'}
                    {r.has_order ? ' · has an order' : ''}
                  </span>
                </span>
                {r.needs_company && r.status === 'to_check' ? (
                  <Chip status="awaiting_approval" label="Pick the company" />
                ) : null}
                <Chip
                  status={statusTone[r.status] ?? 'draft'}
                  label={invoiceStatusWords[r.status]}
                />
                <span className="w-28 text-right font-semibold tabular-nums">
                  {r.total_minor ? money(r.total_minor) : ''}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
      <InvoiceAddresses addresses={invoices.data?.addresses ?? []} />
    </div>
  );
}

import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { Download, Plus, Receipt, Search } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { apiOrigin, useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import {
  invoiceLabel,
  invoiceTone,
  lastTwoMonths,
  useInvoices,
  useVatSummary,
  type Invoice,
} from '../../lib/invoices';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { money, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { longDate } from '../quotes/paperUtils';
import { EInvoicingView } from './EInvoicingView';
import { RepeatsView } from './RepeatsView';
import { WhoOwesUs } from './WhoOwesUs';

/** Invoices and credit notes, and the VAT summary for any period (Sprint 22C). */
export function InvoicesPage() {
  const me = useMe();
  const companies = memberCompanies(me.data).filter((c) =>
    companiesWhere(me.data, 'billing.quote.view').includes(c.id),
  );
  const [companyId, setCompanyId] = useState<string>();
  const company = companyId ?? companies[0]?.id;
  const [params, setParams] = useSearchParams();
  const v0 = params.get('view');
  const view =
    v0 === 'vat'
      ? 'vat'
      : v0 === 'owed'
        ? 'owed'
        : v0 === 'e'
          ? 'e'
          : v0 === 'repeat'
            ? 'repeat'
            : 'list';

  if (me.data && companies.length === 0) {
    return (
      <EmptyState
        title="No invoices for you yet"
        message="Ask an admin to give you access to quotes and invoices."
        icon={Receipt}
      />
    );
  }
  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Receipt aria-hidden className="h-6 w-6 text-brand" /> Invoices
          </h1>
          <p className="text-sm text-text-muted">
            Numbers are given when you issue an invoice, so there are never gaps.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {companies.length > 1 ? (
            <select
              aria-label="Company"
              value={company}
              onChange={(e) => setCompanyId(e.target.value)}
              className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
            >
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
          ) : null}
          <div
            role="tablist"
            aria-label="Show"
            className="flex rounded-lg border border-border bg-surface p-0.5"
          >
            {(['list', 'repeat', 'owed', 'vat', 'e'] as const).map((v) => (
              <button
                key={v}
                type="button"
                role="tab"
                aria-selected={view === v}
                onClick={() => setParams(v === 'list' ? {} : { view: v })}
                className={`min-h-9 rounded-md px-3 text-sm ${view === v ? 'bg-brand text-white' : 'text-text-muted'}`}
              >
                {v === 'list'
                  ? 'Invoices'
                  : v === 'repeat'
                    ? 'Repeating'
                    : v === 'owed'
                      ? 'Who owes us'
                      : v === 'vat'
                        ? 'VAT summary'
                        : 'E-invoicing'}
              </button>
            ))}
          </div>
        </div>
      </header>
      {company ? <ModuleKpis module="invoices" companyId={company} /> : null}
      {company ? (
        view === 'e' ? (
          <EInvoicingView companyId={company} />
        ) : view === 'repeat' ? (
          <RepeatsView companyId={company} />
        ) : view === 'vat' ? (
          <VatView companyId={company} />
        ) : view === 'owed' ? (
          <WhoOwesUs companyId={company} />
        ) : (
          <ListView companyId={company} />
        )
      ) : null}
    </div>
  );
}

function ListView({ companyId }: { companyId: string }) {
  const [q, setQ] = useState('');
  const invoices = useInvoices(companyId, q);
  const navigate = useNavigate();
  const start = useSubmit();
  const rows = invoices.data?.invoices ?? [];

  async function newInvoice() {
    const made = await start.run(() =>
      sendJson<{ data: Invoice }>('POST', 'billing/invoices', { company_id: companyId }),
    );
    if (made) navigate(`/invoices/${made.data.id}`);
  }

  return (
    <>
      <div className="flex flex-wrap items-center gap-2">
        <label className="relative max-w-sm flex-1">
          <span className="sr-only">Search invoices</span>
          <Search
            aria-hidden
            className="pointer-events-none absolute top-2.5 left-2.5 h-4 w-4 text-text-muted"
          />
          <input
            type="search"
            value={q}
            onChange={(e) => setQ(e.target.value)}
            placeholder="Number, client or title"
            className="min-h-10 w-full rounded-md border border-border bg-surface pr-2 pl-8 text-sm"
          />
        </label>
        {invoices.data?.can_manage ? (
          <Button type="button" onClick={() => void newInvoice()} loading={start.busy}>
            <Plus aria-hidden className="h-4 w-4" /> New invoice
          </Button>
        ) : null}
      </div>
      <FormMessage message={start.message} />
      {invoices.isLoading ? (
        <p className="text-sm text-text-muted">Loading invoices…</p>
      ) : rows.length === 0 ? (
        <EmptyState
          title={q ? 'No invoices match' : 'No invoices yet'}
          message={
            q
              ? 'Try a client’s name or an invoice number.'
              : 'Turn an accepted quote into an invoice, or start one here.'
          }
          icon={Receipt}
        />
      ) : (
        <ul className="divide-y divide-border overflow-hidden rounded-lg border border-border bg-surface shadow-sm">
          {rows.map((r) => {
            const label = invoiceLabel(r);
            return (
              <li key={r.id}>
                <Link
                  to={`/invoices/${r.id}`}
                  className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 hover:bg-background"
                >
                  <span className="w-28 font-mono text-sm text-text-muted">
                    {r.number ?? 'Draft'}
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className="block truncate font-semibold">
                      {r.bill_to_name ?? 'No client yet'}
                    </span>
                    <span className="block truncate text-sm text-text-muted">
                      {r.is_deposit ? 'Deposit · ' : r.recurring_id ? 'Repeat · ' : ''}
                      {r.title ?? (r.kind === 'credit_note' ? 'Credit note' : 'Untitled')}
                      {r.status === 'issued' && r.kind === 'invoice' && r.due_on
                        ? ` · due ${longDate(r.due_on)}`
                        : ''}
                    </span>
                  </span>
                  <span
                    className={`rounded-full px-2 py-0.5 text-xs font-semibold ${invoiceTone[label] ?? ''}`}
                  >
                    {label}
                  </span>
                  <span className="w-32 text-right font-semibold tabular-nums">
                    {r.kind === 'credit_note' ? '-' : ''}
                    {money(r.total_minor)}
                  </span>
                </Link>
              </li>
            );
          })}
        </ul>
      )}
    </>
  );
}

const codeNames: Record<string, string> = {
  standard: 'Standard rated (15%)',
  zero: 'Zero rated (0%)',
  exempt: 'Exempt',
  none: 'No VAT (not registered)',
};

function VatView({ companyId }: { companyId: string }) {
  const [period, setPeriod] = useState(lastTwoMonths);
  const vat = useVatSummary(companyId, period.from, period.to);
  const isDate = (d: string) => /^\d{4}-\d{2}-\d{2}$/.test(d);
  const csv =
    isDate(period.from) && isDate(period.to)
      ? `${apiOrigin}/api/v1/billing/vat-summary?${new URLSearchParams({ company_id: companyId, from: period.from, to: period.to, format: 'csv' }).toString()}`
      : undefined;

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-end gap-3 text-sm">
        <label className="flex flex-col gap-1">
          <span>From</span>
          <input
            type="date"
            value={period.from}
            onChange={(e) => setPeriod((p) => ({ ...p, from: e.target.value }))}
            className="min-h-10 rounded-md border border-border bg-surface px-2"
          />
        </label>
        <label className="flex flex-col gap-1">
          <span>To</span>
          <input
            type="date"
            value={period.to}
            onChange={(e) => setPeriod((p) => ({ ...p, to: e.target.value }))}
            className="min-h-10 rounded-md border border-border bg-surface px-2"
          />
        </label>
        <Button type="button" variant="secondary" onClick={() => setPeriod(lastTwoMonths())}>
          Last two months
        </Button>
        <a
          href={csv}
          className="inline-flex min-h-10 items-center gap-1 rounded-md border border-border bg-surface px-3 hover:border-brand"
        >
          <Download aria-hidden className="h-4 w-4" /> Download CSV
        </a>
      </div>
      {vat.data ? (
        <>
          <section className="grid gap-3 sm:grid-cols-3">
            <Tile label="Output VAT (on your sales)" value={vat.data.totals.vat_minor} />
            <Tile
              label="Input VAT (on supplier invoices)"
              value={vat.data.input?.totals.vat_minor ?? 0}
            />
            <Tile
              label={(vat.data.vat_to_pay_minor ?? 0) < 0 ? 'SARS owes you' : 'VAT to pay SARS'}
              value={Math.abs(vat.data.vat_to_pay_minor ?? vat.data.totals.vat_minor)}
              strong
            />
          </section>
          <p className="text-sm text-text-muted">
            Sales {money(vat.data.totals.net_minor)} before VAT · purchases{' '}
            {money(vat.data.input?.totals.net_minor ?? 0)} before VAT. Check with your accountant
            before you file.
          </p>
          <table className="w-full max-w-2xl text-sm">
            <caption className="mb-2 text-left font-semibold">By kind of supply</caption>
            <thead>
              <tr className="border-b border-border text-left text-text-muted">
                <th className="py-2 font-medium">Supply</th>
                <th className="py-2 text-right font-medium">Before VAT</th>
                <th className="py-2 text-right font-medium">VAT</th>
              </tr>
            </thead>
            <tbody>
              {vat.data.by_code.length === 0 ? (
                <tr>
                  <td colSpan={3} className="py-3 text-text-muted">
                    Nothing issued in this period.
                  </td>
                </tr>
              ) : (
                vat.data.by_code.map((r) => (
                  <tr key={r.vat_code} className="border-b border-border/60">
                    <td className="py-2">{codeNames[r.vat_code] ?? r.vat_code}</td>
                    <td className="py-2 text-right tabular-nums">{money(r.net_minor)}</td>
                    <td className="py-2 text-right tabular-nums">{money(r.vat_minor)}</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
          <table className="w-full text-sm">
            <caption className="mb-2 text-left font-semibold">
              Invoices and credit notes in the period
            </caption>
            <thead>
              <tr className="border-b border-border text-left text-text-muted">
                <th className="py-2 font-medium">Date</th>
                <th className="py-2 font-medium">Number</th>
                <th className="py-2 font-medium">Client</th>
                <th className="py-2 text-right font-medium">Before VAT</th>
                <th className="py-2 text-right font-medium">VAT</th>
                <th className="py-2 text-right font-medium">Total</th>
              </tr>
            </thead>
            <tbody>
              {vat.data.documents.map((d) => (
                <tr key={d.id} className="border-b border-border/60">
                  <td className="py-2">{longDate(d.issued_on)}</td>
                  <td className="py-2">
                    <Link to={`/invoices/${d.id}`} className="text-brand underline">
                      {d.number}
                    </Link>
                    {d.kind === 'credit_note' ? ' (credit)' : ''}
                  </td>
                  <td className="py-2">{d.client}</td>
                  <td className="py-2 text-right tabular-nums">{money(d.net_minor)}</td>
                  <td className="py-2 text-right tabular-nums">{money(d.vat_minor)}</td>
                  <td className="py-2 text-right tabular-nums">{money(d.total_minor)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          <table className="w-full text-sm">
            <caption className="mb-2 text-left font-semibold">
              Supplier invoices in the period
            </caption>
            <thead>
              <tr className="border-b border-border text-left text-text-muted">
                <th className="py-2 font-medium">Date</th>
                <th className="py-2 font-medium">Supplier</th>
                <th className="py-2 font-medium">Their number</th>
                <th className="py-2 text-right font-medium">Before VAT</th>
                <th className="py-2 text-right font-medium">VAT</th>
                <th className="py-2 text-right font-medium">Total</th>
              </tr>
            </thead>
            <tbody>
              {(vat.data.input?.documents ?? []).length === 0 ? (
                <tr>
                  <td colSpan={6} className="py-3 text-text-muted">
                    No confirmed supplier invoices in this period.
                  </td>
                </tr>
              ) : (
                vat.data.input!.documents.map((d) => (
                  <tr key={d.id} className="border-b border-border/60">
                    <td className="py-2">{longDate(d.invoice_date)}</td>
                    <td className="py-2">
                      <Link to={`/purchases/invoices/${d.id}`} className="text-brand underline">
                        {d.supplier ?? 'Supplier'}
                      </Link>
                    </td>
                    <td className="py-2">{d.invoice_number}</td>
                    <td className="py-2 text-right tabular-nums">{money(d.net_minor)}</td>
                    <td className="py-2 text-right tabular-nums">{money(d.vat_minor)}</td>
                    <td className="py-2 text-right tabular-nums">{money(d.total_minor)}</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </>
      ) : (
        <p className="text-sm text-text-muted">Adding it up…</p>
      )}
    </div>
  );
}

function Tile({ label, value, strong }: { label: string; value: number; strong?: boolean }) {
  return (
    <div
      className={`rounded-lg border p-4 ${strong ? 'border-brand/40 bg-brand/5' : 'border-border bg-surface'}`}
    >
      <p className="text-sm text-text-muted">{label}</p>
      <p className="text-2xl font-bold tabular-nums">{money(value)}</p>
    </div>
  );
}

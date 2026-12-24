import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, CircleAlert, Download, Lock } from 'lucide-react';
import { Button, Card } from '../../components/ui';
import {
  longDate,
  useVat,
  type VatFieldKey,
  type VatOverview,
  type VatReturnView,
} from '../../lib/accounting';
import { apiOrigin } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { money, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

const output: { key: VatFieldKey; no: string; label: string }[] = [
  { key: 'f1', no: '1', label: 'Standard rate, not capital goods (including VAT)' },
  { key: 'f1a', no: '1A', label: 'Standard rate, capital goods (including VAT)' },
  { key: 'f2', no: '2', label: 'Zero rate, not exports' },
  { key: 'f2a', no: '2A', label: 'Zero rate, exports' },
  { key: 'f3', no: '3', label: 'Exempt and non-supplies' },
  { key: 'f4', no: '4', label: 'Output tax on field 1' },
  { key: 'f4a', no: '4A', label: 'Output tax on field 1A' },
  { key: 'f13', no: '13', label: 'Total output tax' },
];
const input: { key: VatFieldKey; no: string; label: string }[] = [
  { key: 'f14', no: '14', label: 'Capital goods and services supplied to you' },
  { key: 'f14a', no: '14A', label: 'Capital goods imported' },
  { key: 'f15', no: '15', label: 'Other goods and services supplied to you' },
  { key: 'f15a', no: '15A', label: 'Other goods imported' },
  { key: 'f19', no: '19', label: 'Total input tax' },
];

/** VAT201 from the books (Sprint 34B): pick the period, check, download, mark submitted. */
export function VatView({
  companyId,
  canManage,
  canPost,
  canReopen,
}: {
  companyId: string;
  canManage: boolean;
  canPost: boolean;
  canReopen: boolean;
}) {
  const queryClient = useQueryClient();
  const vat = useVat(companyId);
  const form = useSubmit();
  const [picked, setPicked] = useState<string>();
  const overview = vat.data;
  const to =
    picked ??
    overview?.periods.find((p) => !p.submitted && p.to < today())?.to ??
    overview?.periods[0]?.to;

  async function setCategory(category: string) {
    const r = await form.run(() =>
      sendJson<{ data: VatOverview }>('PUT', 'accounting/vat/category', {
        company_id: companyId,
        category,
      }),
    );
    if (r) queryClient.setQueryData(['vat', companyId], r.data);
  }

  if (!overview) return <p className="text-sm text-text-muted">Opening VAT…</p>;
  if (overview.category === null) {
    return (
      <Card title="How often do you submit VAT to SARS?">
        <p className="mb-3 text-sm text-text-muted">
          It’s on your VAT registration letter and on eFiling. We’ll set up the right periods.
        </p>
        <div className="grid gap-2 sm:grid-cols-3">
          {(Object.keys(overview.categories) as ('A' | 'B' | 'C')[]).map((k) => (
            <button
              key={k}
              type="button"
              disabled={!canManage || form.busy}
              onClick={() => void setCategory(k)}
              className="flex flex-col items-start gap-1 rounded-lg border border-border p-4 text-left hover:border-brand disabled:opacity-60"
            >
              <span className="text-sm font-semibold">Category {k}</span>
              <span className="text-xs text-text-muted">{overview.categories[k]}</span>
            </button>
          ))}
        </div>
        <FormMessage message={form.message} />
      </Card>
    );
  }

  return (
    <div className="grid gap-4 md:grid-cols-[15rem_1fr]">
      <div className="flex flex-col gap-1">
        <p className="px-3 text-xs text-text-muted">Category {overview.category}</p>
        <ul aria-label="VAT periods" className="flex flex-col gap-1">
          {overview.periods.map((p) => (
            <li key={p.to}>
              <button
                type="button"
                aria-current={p.to === to}
                onClick={() => setPicked(p.to)}
                className={`flex w-full flex-col rounded-md px-3 py-2 text-left text-sm ${p.to === to ? 'bg-brand/10 font-semibold' : 'hover:bg-background'}`}
              >
                {p.label}
                <span className="text-xs font-normal">
                  {p.submitted ? (
                    <span className="text-emerald-800">
                      Submitted ·{' '}
                      {p.payable_minor !== null && p.payable_minor < 0 ? 'refund' : 'paid over'}
                    </span>
                  ) : p.to >= today() ? (
                    <span className="text-text-muted">Still running</span>
                  ) : (
                    <span className="text-amber-800">Due {longDate(p.due)}</span>
                  )}
                </span>
              </button>
            </li>
          ))}
        </ul>
      </div>
      {to ? (
        <VatReturnPanel
          key={to}
          companyId={companyId}
          to={to}
          canPost={canPost}
          canReopen={canReopen}
        />
      ) : null}
    </div>
  );
}

function today(): string {
  return new Date().toISOString().slice(0, 10);
}

function VatReturnPanel({
  companyId,
  to,
  canPost,
  canReopen,
}: {
  companyId: string;
  to: string;
  canPost: boolean;
  canReopen: boolean;
}) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [reference, setReference] = useState('');
  const [reason, setReason] = useState('');
  const [show, setShow] = useState(false);
  const ret = useQuery({
    queryKey: ['vat-return', companyId, to],
    queryFn: async () =>
      (await getJson<{ data: VatReturnView }>(`accounting/vat/${to}?company_id=${companyId}`)).data,
  });
  const r = ret.data;
  const f = r?.submitted?.fields ?? r?.fields;

  async function act(path: string, body: Record<string, unknown>) {
    const res = await form.run(() =>
      sendJson<{ data: VatReturnView }>('POST', path, { company_id: companyId, ...body }),
    );
    if (res) {
      queryClient.setQueryData(['vat-return', companyId, to], res.data);
      void queryClient.invalidateQueries({ queryKey: ['vat', companyId] });
    }
  }
  async function download() {
    const response = await fetch(
      `${apiOrigin}/api/v1/accounting/vat/${encodeURIComponent(to)}?${new URLSearchParams({ company_id: companyId, format: 'csv' }).toString()}`,
      { credentials: 'include' },
    );
    if (!response.ok) return;
    const url = URL.createObjectURL(await response.blob());
    const a = document.createElement('a');
    a.href = url;
    a.download = `vat201-${to}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  }
  if (!r || !f) return <p className="text-sm text-text-muted">Working out the return…</p>;
  const pay = f.f20;

  return (
    <section aria-label={`VAT201 ${r.label}`} className="flex flex-col gap-4">
      <header className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 className="text-lg font-semibold">VAT201 · {r.label}</h2>
          <p className="text-xs text-text-muted">
            {longDate(r.from)} to {longDate(r.to)} · on invoices issued and the books
          </p>
        </div>
        <button
          type="button"
          onClick={() => void download()}
          className="inline-flex min-h-10 items-center gap-1 text-sm underline"
        >
          <Download aria-hidden className="h-4 w-4" /> Download for Excel
        </button>
      </header>
      <FormMessage message={form.message} />

      <div className="grid gap-4 lg:grid-cols-2">
        <FieldTable title="A. Output tax" rows={output} fields={f} />
        <FieldTable title="B. Input tax" rows={input} fields={f} />
      </div>
      <div
        className={`flex items-center justify-between rounded-lg border-2 px-4 py-3 ${pay >= 0 ? 'border-brand/40' : 'border-emerald-300 bg-emerald-50'}`}
      >
        <span className="font-semibold">
          <span className="mr-2 rounded bg-background px-1.5 py-0.5 text-xs">20</span>
          {pay >= 0 ? 'Pay SARS' : 'SARS owes you'}
        </span>
        <span className="text-xl font-semibold tabular-nums">{money(Math.abs(pay))}</span>
      </div>

      <ul className="flex flex-col gap-1 text-sm">
        {r.checks.map((c) => (
          <li
            key={c.text}
            className={`flex items-start gap-2 ${c.ok ? 'text-emerald-800' : 'text-amber-900'}`}
          >
            {c.ok ? (
              <CheckCircle2 aria-hidden className="mt-0.5 h-4 w-4 shrink-0" />
            ) : (
              <CircleAlert aria-hidden className="mt-0.5 h-4 w-4 shrink-0" />
            )}
            {c.text}
          </li>
        ))}
        <li className="text-xs text-text-muted">
          Fields 1A, 2A, 4A, 14A and 15A (capital goods sold, exports, imports) aren’t worked out
          for you; add them on eFiling if they apply.
        </li>
      </ul>

      <button
        type="button"
        className="self-start text-sm underline"
        onClick={() => setShow(!show)}
        aria-expanded={show}
      >
        {show ? 'Hide' : 'Show'} what’s in each field (
        {r.documents.output.length + r.documents.input.length})
      </button>
      {show ? (
        <div className="grid gap-4 lg:grid-cols-2 text-sm">
          <ul className="divide-y divide-border rounded-lg border border-border">
            {r.documents.output.map((d, i) => (
              <li key={i} className="flex justify-between gap-3 px-3 py-1.5">
                <span>
                  {d.number} · {d.name}
                  <span className="block text-xs text-text-muted">{longDate(d.date)}</span>
                </span>
                <span className="whitespace-nowrap text-right tabular-nums">
                  {money(d.gross_minor)}
                  <span className="block text-xs text-text-muted">VAT {money(d.vat_minor)}</span>
                </span>
              </li>
            ))}
          </ul>
          <ul className="divide-y divide-border rounded-lg border border-border">
            {r.documents.input.map((d, i) => (
              <li key={i} className="flex justify-between gap-3 px-3 py-1.5">
                <span>
                  {d.name}
                  <span className="block text-xs text-text-muted">
                    {longDate(d.date)} · {d.number}
                    {d.capital ? ' · capital goods' : ''}
                  </span>
                </span>
                <span className="whitespace-nowrap tabular-nums">{money(d.vat_minor)}</span>
              </li>
            ))}
          </ul>
        </div>
      ) : null}

      {r.submitted ? (
        <div className="flex flex-col gap-2 rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-900">
          <p className="flex items-center gap-2 font-semibold">
            <Lock aria-hidden className="h-4 w-4" /> Submitted on{' '}
            {longDate(r.submitted.at.slice(0, 10))}
            {r.submitted.reference ? ` · ${r.submitted.reference}` : ''}
          </p>
          <p className="text-xs">
            The VAT for this period moved to VAT control; match the payment to SARS (or the refund)
            there at the bank.
          </p>
          {canReopen ? (
            <div className="flex flex-wrap items-center gap-2">
              <input
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                placeholder="Why take it back?"
                aria-label="Why take it back"
                className="min-h-9 w-64 rounded-md border border-border bg-surface px-2"
              />
              <Button
                variant="secondary"
                className="min-h-9"
                disabled={reason.trim().length < 5}
                onClick={() => void act(`accounting/vat/${to}/undo`, { reason })}
              >
                Take it back
              </Button>
            </div>
          ) : null}
        </div>
      ) : canPost && r.to < today() ? (
        <div className="flex flex-wrap items-center gap-2">
          <input
            value={reference}
            onChange={(e) => setReference(e.target.value)}
            maxLength={60}
            placeholder="eFiling reference (optional)"
            aria-label="eFiling reference"
            className="min-h-11 w-64 rounded-md border border-border bg-surface px-3"
          />
          <Button
            loading={form.busy}
            onClick={() =>
              void act(`accounting/vat/${to}/submit`, { reference: reference.trim() || null })
            }
          >
            <Lock aria-hidden className="h-4 w-4" /> I’ve submitted it on eFiling
          </Button>
        </div>
      ) : r.to >= today() ? (
        <p className="text-sm text-text-muted">
          The period ends on {longDate(r.to)}; the numbers grow as you invoice and buy.
        </p>
      ) : null}
    </section>
  );
}

function FieldTable({
  title,
  rows,
  fields,
}: {
  title: string;
  rows: { key: VatFieldKey; no: string; label: string }[];
  fields: Record<VatFieldKey, number>;
}) {
  return (
    <div className="rounded-lg border border-border bg-surface">
      <h3 className="border-b border-border px-4 py-2 text-xs font-semibold uppercase tracking-wide text-text-muted">
        {title}
      </h3>
      <ul className="divide-y divide-border text-sm">
        {rows.map((row) => {
          const total = row.key === 'f13' || row.key === 'f19';
          return (
            <li
              key={row.key}
              className={`flex items-center justify-between gap-3 px-4 py-2 ${total ? 'font-semibold' : ''} ${fields[row.key] === 0 && !total ? 'text-text-muted' : ''}`}
            >
              <span className="flex items-center gap-2">
                <span className="w-9 shrink-0 rounded bg-background px-1.5 py-0.5 text-center text-xs">
                  {row.no}
                </span>
                {row.label}
              </span>
              <span className="whitespace-nowrap tabular-nums">{money(fields[row.key])}</span>
            </li>
          );
        })}
      </ul>
    </div>
  );
}

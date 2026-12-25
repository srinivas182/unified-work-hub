import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router';
import { CircleCheck, FileUp, Plug, TriangleAlert, Wallet } from 'lucide-react';
import {
  longDate,
  useAccounts,
  usePayrollJournals,
  type PayrollJournalPreview,
} from '../../lib/accounting';
import { getJson } from '../../lib/jobs';
import { useSubmit } from '../../lib/forms';
import { money, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

const field = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm';

/**
 * Payroll from elsewhere (Sprint 38D, ADR-0108): pay runs finished in
 * SimplePay, or any payroll's journal file (Sage Payroll, PaySpace, VIP),
 * into the books as one journal each, with each line's account chosen once.
 */
export function PayrollJournalsView({
  companyId,
  canPost,
}: {
  companyId: string;
  canPost: boolean;
}) {
  const status = usePayrollJournals(companyId);
  const s = status.data;
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [preview, setPreview] = useState<{
    p: PayrollJournalPreview;
    run?: string;
    file?: { csv: string };
  } | null>(null);
  const [date, setDate] = useState('');
  const [memo, setMemo] = useState('');
  const [csv, setCsv] = useState<string | null>(null);
  const [fileName, setFileName] = useState('');

  if (!s) return <p className="text-sm text-text-muted">Loading…</p>;
  if (preview) {
    return (
      <Preview
        companyId={companyId}
        preview={preview}
        onDone={() => {
          setPreview(null);
          setCsv(null);
          void queryClient.invalidateQueries({ queryKey: ['payroll-journals', companyId] });
        }}
      />
    );
  }

  return (
    <div className="flex flex-col gap-4">
      <section className="rounded-lg border border-border bg-surface p-4">
        <h2 className="flex items-center gap-1.5 text-base font-semibold">
          <Wallet aria-hidden className="h-4 w-4 text-brand" /> Pay runs from SimplePay
        </h2>
        {!s.simplepay ? (
          <p className="mt-1 text-sm text-text-muted">
            Run payroll in SimplePay? Connect it once and each pay run comes in as one journal.{' '}
            <Link
              to="/settings/integrations"
              className="inline-flex items-center gap-1 font-medium text-brand underline"
            >
              <Plug aria-hidden className="h-3.5 w-3.5" /> Connect SimplePay
            </Link>
          </p>
        ) : !s.source ? (
          <div className="mt-2 flex flex-wrap items-end gap-2">
            <label className="flex flex-col gap-1 text-sm">
              <span className="text-xs text-text-muted">Which SimplePay company is this?</span>
              <select
                className={field}
                defaultValue=""
                onChange={async (e) => {
                  if (!e.target.value) return;
                  await form.run(() =>
                    sendJson('PUT', 'accounting/payroll-journals/source', {
                      company_id: companyId,
                      client_id: e.target.value,
                    }),
                  );
                  void queryClient.invalidateQueries({ queryKey: ['payroll-journals', companyId] });
                }}
              >
                <option value="">Choose</option>
                {s.clients.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name}
                  </option>
                ))}
              </select>
            </label>
            <FormMessage message={form.message} />
          </div>
        ) : (
          <>
            <p className="mt-1 text-sm text-text-muted">
              From {s.source.name} in SimplePay. Read-only: nothing changes there.
            </p>
            <ul className="mt-2 divide-y divide-border/60 rounded-lg border border-border">
              {s.runs.map((r) => (
                <li key={r.id} className="flex flex-wrap items-center gap-3 px-3 py-2 text-sm">
                  <span className="flex-1">
                    <span className="font-medium">Pay run to {r.label}</span>
                    <span className="block text-xs text-text-muted">
                      {money(r.total_minor)} take-home
                    </span>
                  </span>
                  {r.entry_id ? (
                    <span className="flex items-center gap-1 text-emerald-800">
                      <CircleCheck aria-hidden className="h-4 w-4" /> In the books
                    </span>
                  ) : canPost ? (
                    <button
                      type="button"
                      disabled={form.busy}
                      onClick={async () => {
                        const p = await form.run(() =>
                          getJson<{ data: PayrollJournalPreview }>(
                            `accounting/payroll-journals/runs/${r.id}?company_id=${companyId}`,
                          ),
                        );
                        if (p) setPreview({ p: p.data, run: r.id });
                      }}
                      className="min-h-9 rounded-md bg-brand px-3 text-sm font-semibold text-white disabled:opacity-60"
                    >
                      Bring in
                    </button>
                  ) : null}
                </li>
              ))}
            </ul>
            <FormMessage message={form.message} />
          </>
        )}
      </section>

      {canPost ? (
        <section className="rounded-lg border border-border bg-surface p-4">
          <h2 className="flex items-center gap-1.5 text-base font-semibold">
            <FileUp aria-hidden className="h-4 w-4 text-brand" /> From another payroll
          </h2>
          <p className="mt-1 text-sm text-text-muted">
            Sage Payroll, PaySpace, VIP or any other: export the pay run’s journal (or general
            ledger) as a CSV with a description and debit and credit columns.
          </p>
          <form
            onSubmit={async (e) => {
              e.preventDefault();
              if (!csv) return;
              const p = await form.run(() =>
                sendJson<{ data: PayrollJournalPreview }>(
                  'POST',
                  'accounting/payroll-journals/file/preview',
                  {
                    company_id: companyId,
                    csv,
                    date,
                    memo: memo || `Payroll, ${longDate(date)}`,
                  },
                ),
              );
              if (p) setPreview({ p: p.data, file: { csv } });
            }}
            className="mt-2 flex flex-wrap items-end gap-3"
          >
            <label className="flex flex-col gap-1 text-sm">
              <span className="text-xs text-text-muted">Journal file (CSV)</span>
              <input
                type="file"
                accept=".csv,text/csv"
                aria-label="Journal file"
                onChange={async (e) => {
                  const f = e.target.files?.[0];
                  setFileName(f?.name ?? '');
                  setCsv(f ? await f.text() : null);
                }}
                className="text-sm"
              />
            </label>
            <label className="flex flex-col gap-1 text-sm">
              <span className="text-xs text-text-muted">Pay date</span>
              <input
                type="date"
                required
                value={date}
                onChange={(e) => setDate(e.target.value)}
                className={field}
              />
            </label>
            <label className="flex flex-col gap-1 text-sm">
              <span className="text-xs text-text-muted">Description</span>
              <input
                value={memo}
                onChange={(e) => setMemo(e.target.value)}
                placeholder="Sage Payroll, January"
                className={field}
              />
            </label>
            <button
              type="submit"
              disabled={!csv || !date || form.busy}
              className="min-h-10 rounded-md bg-brand px-4 text-sm font-semibold text-white disabled:opacity-50"
            >
              Check {fileName ? `“${fileName}”` : 'the file'}
            </button>
          </form>
          <FormMessage message={form.message} />
        </section>
      ) : null}
    </div>
  );
}

function Preview({
  companyId,
  preview,
  onDone,
}: {
  companyId: string;
  preview: { p: PayrollJournalPreview; run?: string; file?: { csv: string } };
  onDone: () => void;
}) {
  const { p } = preview;
  const accounts = useAccounts(companyId);
  const form = useSubmit();
  const [map, setMap] = useState<Record<string, string>>(() =>
    Object.fromEntries(p.lines.map((l) => [l.key, l.account_id])),
  );
  const [posted, setPosted] = useState<string | null>(null);

  async function post() {
    const body = preview.run
      ? { company_id: companyId, mappings: map }
      : {
          company_id: companyId,
          csv: preview.file!.csv,
          date: p.date,
          memo: p.memo,
          mappings: map,
        };
    const r = await form.run(() =>
      sendJson<{ data: { number: string } }>(
        'POST',
        preview.run
          ? `accounting/payroll-journals/runs/${preview.run}`
          : 'accounting/payroll-journals/file',
        body,
      ),
    );
    if (r) setPosted(r.data.number);
  }

  if (posted) {
    return (
      <section className="flex flex-col gap-2 rounded-lg bg-emerald-50 p-4 text-emerald-950">
        <p className="flex items-center gap-1.5 font-semibold">
          <CircleCheck aria-hidden className="h-4 w-4" /> In the books as {posted}
        </p>
        <p className="text-sm">
          Where each line landed is remembered for next time. If something landed wrong, reverse the
          journal and bring it in again.
        </p>
        <button
          type="button"
          onClick={onDone}
          className="min-h-10 self-start rounded-md bg-brand px-4 text-sm font-semibold text-white"
        >
          Done
        </button>
      </section>
    );
  }
  return (
    <section className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4">
      <div>
        <h2 className="text-base font-semibold">{p.memo}</h2>
        <p className="text-sm text-text-muted">
          Dated {longDate(p.date)}. Check where each line lands; your choices are remembered.
        </p>
      </div>
      <div className="overflow-x-auto rounded-lg border border-border">
        <table className="w-full text-sm">
          <thead className="bg-background text-left text-xs uppercase tracking-wide text-text-muted">
            <tr>
              <th className="px-3 py-2">Payroll line</th>
              <th className="px-3 py-2 text-right">Debit</th>
              <th className="px-3 py-2 text-right">Credit</th>
              <th className="px-3 py-2">Lands on</th>
            </tr>
          </thead>
          <tbody>
            {p.lines.map((l, i) => (
              <tr key={i} className="border-t border-border/60">
                <td className="px-3 py-2">{l.label}</td>
                <td className="px-3 py-2 text-right tabular-nums">
                  {l.side === 'debit' ? money(l.amount_minor) : ''}
                </td>
                <td className="px-3 py-2 text-right tabular-nums">
                  {l.side === 'credit' ? money(l.amount_minor) : ''}
                </td>
                <td className="px-3 py-2">
                  <select
                    aria-label={`Account for ${l.label}${l.side === 'debit' ? ' (cost)' : ''}`}
                    value={map[l.key] ?? l.account_id}
                    onChange={(e) => setMap({ ...map, [l.key]: e.target.value })}
                    className={field}
                  >
                    {(accounts.data ?? []).map((a) => (
                      <option key={a.id} value={a.id}>
                        {a.code} {a.name}
                      </option>
                    ))}
                    {!accounts.data ? <option value={l.account_id}>{l.account}</option> : null}
                  </select>
                </td>
              </tr>
            ))}
            <tr className="border-t border-border font-semibold">
              <td className="px-3 py-2">Total</td>
              <td className="px-3 py-2 text-right tabular-nums">{money(p.debits_minor)}</td>
              <td className="px-3 py-2 text-right tabular-nums">{money(p.credits_minor)}</td>
              <td />
            </tr>
          </tbody>
        </table>
      </div>
      {!p.balanced ? (
        <p className="flex items-center gap-1.5 text-sm text-red-800">
          <TriangleAlert aria-hidden className="h-4 w-4" /> Debits and credits don’t match. Check
          the file or the pay run in your payroll.
        </p>
      ) : null}
      <div className="flex gap-2">
        <button
          type="button"
          disabled={!p.balanced || form.busy}
          onClick={() => void post()}
          className="min-h-10 rounded-md bg-brand px-4 text-sm font-semibold text-white disabled:opacity-50"
        >
          Post to the books
        </button>
        <button
          type="button"
          onClick={onDone}
          className="min-h-10 rounded-md border border-border px-3 text-sm"
        >
          Cancel
        </button>
      </div>
      <FormMessage message={form.message} />
    </section>
  );
}

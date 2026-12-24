import { useState } from 'react';
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, CircleAlert, Lock } from 'lucide-react';
import { Button } from '../../components/ui';
import {
  longDate,
  type BankAccountView,
  type MonthSummary,
  type ReconcileMonth,
} from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { money, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

/** Rand typed as "12 345.67" or "-300" into cents; null if it isn't a number. */
function toMinor(text: string): number | null {
  const clean = text.replace(/[\sR]/g, '').replace(',', '.');
  if (!/^-?\d+(\.\d{1,2})?$/.test(clean)) return null;
  return Math.round(Number(clean) * 100);
}

/**
 * Reconcile (Sprint 33C): a month at a time, the bank's balance against the
 * books', with what explains the gap, and a sign-off when it's nil.
 */
export function Reconcile({
  account,
  canManage,
  canReopen,
  onShowToMatch,
}: {
  account: BankAccountView;
  canManage: boolean;
  canReopen: boolean;
  onShowToMatch: () => void;
}) {
  const queryClient = useQueryClient();
  const months = useQuery({
    queryKey: ['bank-months', account.id],
    queryFn: async () =>
      (await getJson<{ data: MonthSummary[] }>(`accounting/bank-accounts/${account.id}/months`))
        .data,
  });
  const [picked, setPicked] = useState<string>();
  const month = picked ?? months.data?.find((m) => !m.signed)?.month ?? months.data?.[0]?.month;
  const [typed, setTyped] = useState('');
  const entered = toMinor(typed);
  const detail = useQuery({
    queryKey: ['bank-month', account.id, month, entered],
    queryFn: async () =>
      (
        await getJson<{ data: ReconcileMonth }>(
          `accounting/bank-accounts/${account.id}/months/${month}${entered !== null ? `?statement_balance_minor=${entered}` : ''}`,
        )
      ).data,
    enabled: Boolean(month),
    placeholderData: keepPreviousData,
  });
  const form = useSubmit();
  const [note, setNote] = useState('');
  const [reason, setReason] = useState('');
  const m = detail.data && Array.isArray(detail.data.unpresented) ? detail.data : undefined;

  function refresh() {
    void queryClient.invalidateQueries({ queryKey: ['bank-months', account.id] });
    void queryClient.invalidateQueries({ queryKey: ['bank-month', account.id] });
  }
  async function signOff() {
    const ok = await form.run(() =>
      sendJson('POST', `accounting/bank-accounts/${account.id}/months/${month}/sign-off`, {
        statement_balance_minor: m?.statement_balance_from === 'statement' ? null : entered,
        note: note.trim() || null,
      }),
    );
    if (ok) {
      setTyped('');
      refresh();
    }
  }
  async function undo() {
    const ok = await form.run(() =>
      sendJson('POST', `accounting/bank-accounts/${account.id}/months/${month}/undo`, { reason }),
    );
    if (ok) {
      setReason('');
      refresh();
    }
  }

  if (months.data && months.data.length === 0) {
    return (
      <p className="py-6 text-center text-sm text-text-muted">
        Bring in a statement first; each month it covers can then be reconciled here.
      </p>
    );
  }

  return (
    <div className="grid gap-4 md:grid-cols-[14rem_1fr]">
      <ul className="flex flex-col gap-1" aria-label="Months">
        {(months.data ?? []).map((x) => (
          <li key={x.month}>
            <button
              type="button"
              onClick={() => {
                setPicked(x.month);
                setTyped('');
              }}
              aria-current={x.month === month}
              className={`flex w-full items-center justify-between gap-2 rounded-md px-3 py-2 text-left text-sm ${x.month === month ? 'bg-brand/10 font-semibold' : 'hover:bg-background'}`}
            >
              {x.label}
              {x.signed ? (
                <span className="inline-flex items-center gap-1 text-xs text-emerald-800">
                  <Lock aria-hidden className="h-3.5 w-3.5" /> Signed off
                </span>
              ) : x.reconciled ? (
                <span className="text-xs text-emerald-800">Ready</span>
              ) : x.to_match > 0 ? (
                <span className="text-xs text-amber-800">{x.to_match} to match</span>
              ) : (
                <span className="text-xs text-text-muted">Check</span>
              )}
            </button>
          </li>
        ))}
      </ul>

      {m ? (
        <section className="flex flex-col gap-4" aria-label={`Reconcile ${m.label}`}>
          <FormMessage message={form.message} />
          <div className="rounded-lg border border-border">
            <Row
              label="The bank says"
              hint={
                m.statement_balance_from === 'statement'
                  ? `Balance on the statement at ${longDate(m.to)}`
                  : `Type the balance on your statement at ${longDate(m.to)}`
              }
              value={
                m.statement_balance_from === 'statement' || m.signed ? (
                  money(m.signed?.statement_balance_minor ?? m.statement_balance_minor ?? 0)
                ) : (
                  <input
                    value={typed}
                    onChange={(e) => setTyped(e.target.value)}
                    inputMode="decimal"
                    placeholder="R 0.00"
                    aria-label="Balance on the statement"
                    className="min-h-9 w-36 rounded-md border border-border bg-surface px-2 text-right tabular-nums"
                  />
                )
              }
              strong
            />
            <Row
              label="The books say"
              hint={`${account.account.code} ${account.account.name} at ${longDate(m.to)}`}
              value={money(m.books_balance_minor)}
              strong
            />
            <div className="border-t border-border bg-background/60 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-text-muted">
              What explains the gap
            </div>
            <Row
              label="In the books, not on the statement yet"
              hint={
                m.unpresented.length === 0
                  ? 'Nothing waiting'
                  : `${m.unpresented.length} amount${m.unpresented.length === 1 ? '' : 's'}, like cheques not yet cleared`
              }
              value={money(-m.unpresented_minor)}
            />
            {m.unpresented.length > 0 ? (
              <ul className="border-t border-border px-4 py-2 text-xs text-text-muted">
                {m.unpresented.slice(0, 8).map((u) => (
                  <li key={u.entry_id} className="flex justify-between gap-3 py-0.5">
                    <span>
                      {longDate(u.date)} · {u.memo} · {u.number}
                    </span>
                    <span className="whitespace-nowrap tabular-nums">{money(u.amount_minor)}</span>
                  </li>
                ))}
              </ul>
            ) : null}
            <Row
              label="On the statement, not matched yet"
              hint={
                m.to_match === 0
                  ? 'All matched'
                  : `${m.to_match} line${m.to_match === 1 ? '' : 's'}`
              }
              value={money(m.to_match_minor)}
              action={
                m.to_match > 0 ? (
                  <button type="button" className="text-xs underline" onClick={onShowToMatch}>
                    Match them
                  </button>
                ) : null
              }
            />
            {m.left_out_minor !== 0 ? (
              <Row
                label="Left out of matching"
                hint="Lines you left out"
                value={money(m.left_out_minor)}
              />
            ) : null}
            <div
              className={`flex items-center justify-between gap-3 border-t-2 px-4 py-3 ${m.difference_minor === 0 ? 'border-emerald-300 bg-emerald-50' : 'border-border'}`}
            >
              <span className="flex items-center gap-2 font-semibold">
                {m.difference_minor === 0 ? (
                  <CheckCircle2 aria-hidden className="h-5 w-5 text-emerald-700" />
                ) : (
                  <CircleAlert aria-hidden className="h-5 w-5 text-amber-700" />
                )}
                {m.difference_minor === null
                  ? 'Type the statement balance to check'
                  : m.difference_minor === 0
                    ? 'The bank and the books agree'
                    : 'Difference to find'}
              </span>
              <span className="text-lg font-semibold tabular-nums">
                {m.difference_minor === null ? '—' : money(m.difference_minor)}
              </span>
            </div>
          </div>

          {m.signed ? (
            <div className="flex flex-col gap-2 rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm">
              <p className="flex items-center gap-2 font-semibold text-emerald-900">
                <Lock aria-hidden className="h-4 w-4" /> {m.label} is signed off (
                {longDate(m.signed.at.slice(0, 10))})
              </p>
              {m.signed.note ? <p className="text-emerald-900">“{m.signed.note}”</p> : null}
              <p className="text-xs text-emerald-900">
                {m.matched} lines matched, {m.auto_matched} of them by themselves. Matches in this
                month are locked.
              </p>
              {canReopen ? (
                <div className="flex flex-wrap items-center gap-2">
                  <input
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                    placeholder="Why take it back?"
                    aria-label="Why take the sign-off back"
                    className="min-h-9 w-64 rounded-md border border-border bg-surface px-2"
                  />
                  <Button
                    variant="secondary"
                    className="min-h-9"
                    disabled={reason.trim().length < 5}
                    onClick={() => void undo()}
                  >
                    Take the sign-off back
                  </Button>
                </div>
              ) : null}
            </div>
          ) : canManage ? (
            <div className="flex flex-wrap items-center gap-2">
              <input
                value={note}
                onChange={(e) => setNote(e.target.value)}
                maxLength={200}
                placeholder="Note (optional)"
                aria-label="Note"
                className="min-h-11 w-64 rounded-md border border-border bg-surface px-3"
              />
              <Button disabled={!m.reconciled} loading={form.busy} onClick={() => void signOff()}>
                <Lock aria-hidden className="h-4 w-4" /> Sign off {m.label}
              </Button>
              {!m.reconciled ? (
                <span className="text-xs text-text-muted">
                  {m.to_match > 0 ? 'Match every line first.' : 'The difference must be R 0.00.'}
                </span>
              ) : null}
            </div>
          ) : null}
        </section>
      ) : null}
    </div>
  );
}

function Row({
  label,
  hint,
  value,
  strong = false,
  action,
}: {
  label: string;
  hint: string;
  value: React.ReactNode;
  strong?: boolean;
  action?: React.ReactNode;
}) {
  return (
    <div className="flex items-center justify-between gap-3 border-t border-border px-4 py-3 first:border-t-0">
      <div>
        <p className={strong ? 'font-semibold' : ''}>{label}</p>
        <p className="text-xs text-text-muted">
          {hint} {action}
        </p>
      </div>
      <span className={`whitespace-nowrap tabular-nums ${strong ? 'text-lg font-semibold' : ''}`}>
        {value}
      </span>
    </div>
  );
}

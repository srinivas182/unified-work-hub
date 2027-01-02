import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { CheckCheck, ExternalLink, X } from 'lucide-react';
import { Link } from 'react-router';
import { Button } from '../../components/ui';
import {
  longDate,
  matchLabels,
  useAccounts,
  type BankAccountView,
  type BankLine,
  ruleText,
  type Suggestion,
} from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { money, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { AccountPicker } from './AccountPicker';
import { LeaveOut } from './LeaveOut';
import { useKeepTyping } from '../../lib/useKeepTyping';

/**
 * Match one bank line (Sprint 33B): what it could be, best first; or put it
 * to an account (with VAT, and a rule for next time); or leave it out.
 */
export function MatchPanel({
  account,
  line,
  onClose,
  onDone,
}: {
  account: BankAccountView;
  line: BankLine;
  onClose: () => void;
  onDone: () => void;
}) {
  const keep = useKeepTyping(onClose); // a stray tap outside doesn't lose typing
  const form = useSubmit();
  const accounts = useAccounts(account.company_id);
  const suggestions = useQuery({
    queryKey: ['bank-suggestions', line.id],
    queryFn: async () =>
      (await getJson<{ data: Suggestion[] }>(`accounting/bank-lines/${line.id}/suggestions`)).data,
  });
  const [accountId, setAccountId] = useState('');
  const [vat, setVat] = useState(false);
  const [saveRule, setSaveRule] = useState(true);
  const [contains, setContains] = useState(() => ruleText(line.description));
  const [leaving, setLeaving] = useState(false);
  const moneyIn = line.amount_minor > 0;

  async function match(body: Record<string, unknown>) {
    if (await form.run(() => sendJson('POST', `accounting/bank-lines/${line.id}/match`, body)))
      onDone();
  }
  async function leaveOut(note: string | null) {
    if (await form.run(() => sendJson('POST', `accounting/bank-lines/${line.id}/ignore`, { note })))
      onDone();
  }
  const choices = (accounts.data ?? []).filter(
    (a) => a.id !== account.account.id && a.subtype !== 'bank' && !a.archived,
  );

  return (
    <>
      <div aria-hidden className="fixed inset-0 z-20 bg-black/20" onClick={keep.closeUnlessTyped} />
      <aside
        {...keep.watch}
        aria-label="Match this line"
        className="fixed inset-y-0 right-0 z-30 flex w-full max-w-xl flex-col gap-4 overflow-y-auto border-l border-border bg-surface p-5 shadow-xl"
      >
        <header className="flex items-start justify-between gap-3">
          <div>
            <p className="text-xs text-text-muted">
              {longDate(line.date)} · {account.name}
            </p>
            <h2 className="text-lg font-semibold">{line.description}</h2>
            <p
              className={`text-xl font-semibold tabular-nums ${moneyIn ? 'text-emerald-800' : ''}`}
            >
              {moneyIn ? 'Money in ' : 'Money out '}
              {money(Math.abs(line.amount_minor))}
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close"
            className="rounded p-1 hover:bg-background"
          >
            <X className="h-5 w-5" />
          </button>
        </header>
        <FormMessage message={form.message} />

        <section className="flex flex-col gap-2">
          <h3 className="text-sm font-semibold">What it could be</h3>
          {suggestions.isLoading ? (
            <p className="text-sm text-text-muted">Looking…</p>
          ) : (suggestions.data ?? []).length === 0 ? (
            <p className="rounded-md bg-background px-3 py-2 text-sm text-text-muted">
              Nothing in the books looks like this{' '}
              {moneyIn
                ? 'yet: no invoice is owed for this amount.'
                : 'yet: no supplier invoice is unpaid for this amount.'}{' '}
              Put it to an account below.
            </p>
          ) : (
            <ul className="flex flex-col gap-2">
              {(suggestions.data ?? []).map((s) => (
                <li
                  key={s.type + s.ref}
                  className={`flex items-center justify-between gap-3 rounded-lg border p-3 ${s.sure ? 'border-emerald-300 bg-emerald-50' : 'border-border'}`}
                >
                  <div className="min-w-0">
                    <p className="flex items-center gap-1 text-xs text-text-muted">
                      {s.sure ? (
                        <CheckCheck aria-hidden className="h-3.5 w-3.5 text-emerald-700" />
                      ) : null}
                      {s.label.startsWith(matchLabels[s.type])
                        ? 'From the books'
                        : matchLabels[s.type]}
                      {s.sure ? ' · sure' : ''}
                    </p>
                    <p className="font-semibold">{s.label}</p>
                    <p className="text-xs text-text-muted">
                      {s.detail}
                      {s.link ? (
                        <>
                          {' · '}
                          <Link to={s.link} className="inline-flex items-center gap-0.5 underline">
                            Open <ExternalLink aria-hidden className="h-3 w-3" />
                          </Link>
                        </>
                      ) : null}
                    </p>
                  </div>
                  <Button
                    variant={s.sure ? 'primary' : 'secondary'}
                    className="min-h-9 shrink-0 px-3"
                    loading={form.busy}
                    onClick={() => void match({ type: s.type, ref: s.ref })}
                    aria-label={`Match: ${s.label}`}
                  >
                    Match
                  </Button>
                </li>
              ))}
            </ul>
          )}
        </section>

        <section className="flex flex-col gap-3 rounded-lg border border-border p-4">
          <h3 className="text-sm font-semibold">Or put it to an account</h3>
          <AccountPicker
            accounts={choices}
            value={accountId}
            onChange={setAccountId}
            label={moneyIn ? 'What the money is for' : 'What it was spent on'}
          />
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={vat} onChange={(e) => setVat(e.target.checked)} />
            The amount includes VAT (15%)
          </label>
          <label className="flex flex-wrap items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={saveRule}
              onChange={(e) => setSaveRule(e.target.checked)}
            />
            Do this by itself next time for lines with
            <input
              value={contains}
              onChange={(e) => setContains(e.target.value)}
              disabled={!saveRule}
              aria-label="Lines with"
              maxLength={80}
              className="min-h-9 w-52 rounded-md border border-border bg-surface px-2 disabled:opacity-50"
            />
          </label>
          <Button
            className="self-start"
            disabled={!accountId || (saveRule && contains.trim().length < 3)}
            loading={form.busy}
            onClick={() =>
              void match({
                type: 'account',
                account_id: accountId,
                vat,
                ...(saveRule ? { rule: { contains: contains.trim() } } : {}),
              })
            }
          >
            Put it there
          </Button>
        </section>

        <section className="text-sm">
          {leaving ? (
            <LeaveOut onCancel={() => setLeaving(false)} onSave={(note) => void leaveOut(note)} />
          ) : (
            <button
              type="button"
              className="text-text-muted underline"
              onClick={() => setLeaving(true)}
            >
              Leave this line out of matching
            </button>
          )}
        </section>
      </aside>
    </>
  );
}

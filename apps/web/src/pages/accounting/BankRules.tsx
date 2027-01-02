import { useQueryClient } from '@tanstack/react-query';
import { Trash2, X } from 'lucide-react';
import { useBankRules } from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';
import { useKeepTyping } from '../../lib/useKeepTyping';

const directionLabel = { in: 'money in', out: 'money out', any: 'money in or out' } as const;

/** The company's bank rules (Sprint 33B): read as sentences, switch them off, or remove them. */
export function BankRules({
  companyId,
  canManage,
  onClose,
}: {
  companyId: string;
  canManage: boolean;
  onClose: () => void;
}) {
  const keep = useKeepTyping(onClose); // a stray tap outside doesn't lose typing
  const queryClient = useQueryClient();
  const rules = useBankRules(companyId);
  const form = useSubmit();
  async function change(id: string, body: Record<string, unknown> | null) {
    if (
      body === null &&
      !(await confirmAction('Delete this bank rule? Lines it already sorted stay as they are.'))
    )
      return;
    const ok = await form.run(() =>
      body === null
        ? sendJson('DELETE', `accounting/bank-rules/${id}`)
        : sendJson('PUT', `accounting/bank-rules/${id}`, body),
    );
    if (ok !== undefined)
      void queryClient.invalidateQueries({ queryKey: ['bank-rules', companyId] });
  }
  return (
    <>
      <div aria-hidden className="fixed inset-0 z-20 bg-black/20" onClick={keep.closeUnlessTyped} />
      <aside
        {...keep.watch}
        aria-label="Bank rules"
        className="fixed inset-y-0 right-0 z-30 flex w-full max-w-lg flex-col gap-4 overflow-y-auto border-l border-border bg-surface p-5 shadow-xl"
      >
        <header className="flex items-start justify-between">
          <div>
            <h2 className="text-lg font-semibold">Bank rules</h2>
            <p className="text-sm text-text-muted">
              Made when you tick “Do this by itself next time”. They match new statements as they
              come in.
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
        {(rules.data ?? []).length === 0 ? (
          <p className="text-sm text-text-muted">
            No rules yet. When you put a line to an account, tick “Do this by itself next time”.
          </p>
        ) : (
          <ul className="flex flex-col gap-2">
            {(rules.data ?? []).map((r) => (
              <li
                key={r.id}
                className="flex items-start justify-between gap-3 rounded-lg border border-border p-3 text-sm"
              >
                <div>
                  <p>
                    When {directionLabel[r.direction]} says{' '}
                    <span className="font-semibold">“{r.contains}”</span>, put it to{' '}
                    <span className="font-semibold">
                      {r.account.code} {r.account.name}
                    </span>
                    {r.vat ? ', with VAT' : ''}.
                  </p>
                  <p className="text-xs text-text-muted">
                    Used {r.times_used} time{r.times_used === 1 ? '' : 's'}
                    {r.auto ? ' · matches by itself' : ' · suggests only'}
                  </p>
                </div>
                {canManage ? (
                  <div className="flex shrink-0 items-center gap-2">
                    <label className="flex items-center gap-1 text-xs">
                      <input
                        type="checkbox"
                        checked={r.auto}
                        onChange={(e) => void change(r.id, { auto: e.target.checked })}
                      />
                      By itself
                    </label>
                    <button
                      type="button"
                      aria-label={`Remove the rule for “${r.contains}”`}
                      onClick={() => void change(r.id, null)}
                      className="rounded p-1 text-text-muted hover:bg-background hover:text-danger"
                    >
                      <Trash2 className="h-4 w-4" />
                    </button>
                  </div>
                ) : null}
              </li>
            ))}
          </ul>
        )}
      </aside>
    </>
  );
}

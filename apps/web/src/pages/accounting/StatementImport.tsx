import { useRef, useState, type DragEvent } from 'react';
import { FileUp, X } from 'lucide-react';
import { Button } from '../../components/ui';
import {
  columnLabels,
  longDate,
  statementForm,
  type BankAccountView,
  type BankImport,
  type ColumnField,
  type ColumnMapping,
  type StatementPreview,
} from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { money, sendForm } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { useKeepTyping } from '../../lib/useKeepTyping';

const pickable: ColumnField[] = [
  'date',
  'description',
  'amount',
  'money_in',
  'money_out',
  'fee',
  'balance',
  'reference',
];
const emptyMapping: ColumnMapping = {
  date: null,
  description: null,
  reference: null,
  amount: null,
  money_in: null,
  money_out: null,
  fee: null,
  balance: null,
};

/**
 * Bring in a statement (Sprint 33A): drop the file, see exactly what will come
 * in (and what's already here), fix the columns if we guessed wrong, then
 * confirm. Nothing is saved until the last step.
 */
export function StatementImport({
  account,
  onClose,
  onDone,
}: {
  account: BankAccountView;
  onClose: () => void;
  onDone: (r: { id: string; added: number; duplicates: number; auto: number }) => void;
}) {
  const keep = useKeepTyping(onClose); // a stray tap outside doesn't lose typing
  const input = useRef<HTMLInputElement>(null);
  const [file, setFile] = useState<File | null>(null);
  const [preview, setPreview] = useState<StatementPreview | null>(null);
  const [mapping, setMapping] = useState<ColumnMapping | null>(null);
  const [dragging, setDragging] = useState(false);
  const form = useSubmit();
  const base = `accounting/bank-accounts/${account.id}`;

  async function read(f: File, m: ColumnMapping | null) {
    setFile(f);
    const r = await form.run(() =>
      sendForm<{ data: StatementPreview }>(`${base}/preview`, statementForm(f, m)),
    );
    if (r) {
      setPreview(r.data);
      setMapping(r.data.mapping ?? m);
    }
  }
  async function confirm() {
    if (!file) return;
    const r = await form.run(() =>
      sendForm<{ data: BankImport }>(`${base}/import`, statementForm(file, mapping)),
    );
    if (r)
      onDone({
        id: r.data.id,
        added: r.data.added,
        duplicates: r.data.duplicates,
        auto: r.data.auto_matched ?? 0,
      });
  }
  function drop(e: DragEvent) {
    e.preventDefault();
    setDragging(false);
    const f = e.dataTransfer.files[0];
    if (f) void read(f, null);
  }
  const needsColumns =
    preview?.format === 'csv' && preview.lines.length === 0 && preview.headers.length > 0;

  return (
    <>
      <div aria-hidden className="fixed inset-0 z-20 bg-black/20" onClick={keep.closeUnlessTyped} />
      <aside
        {...keep.watch}
        aria-label="Bring in a statement"
        className="fixed inset-y-0 right-0 z-30 flex w-full max-w-2xl flex-col gap-4 overflow-y-auto border-l border-border bg-surface p-5 shadow-xl"
      >
        <header className="flex items-start justify-between gap-3">
          <div>
            <h2 className="text-lg font-semibold">Bring in a statement</h2>
            <p className="text-sm text-text-muted">
              Into {account.name}
              {account.summary?.last_date
                ? ` · you have lines up to ${longDate(account.summary.last_date)}`
                : ''}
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

        <div
          onDragOver={(e) => {
            e.preventDefault();
            setDragging(true);
          }}
          onDragLeave={() => setDragging(false)}
          onDrop={drop}
          className={`flex flex-col items-center gap-2 rounded-lg border-2 border-dashed px-4 py-6 text-center ${dragging ? 'border-brand bg-brand/5' : 'border-border'}`}
        >
          <FileUp aria-hidden className="h-8 w-8 text-brand" />
          <p className="text-sm">
            {file ? (
              <>
                <span className="font-semibold">{file.name}</span> ·{' '}
              </>
            ) : (
              'Drop your statement here, or '
            )}
            <button
              type="button"
              className="font-semibold text-brand underline"
              onClick={() => input.current?.click()}
            >
              {file ? 'choose another' : 'choose a file'}
            </button>
          </p>
          <p className="max-w-md text-xs text-text-muted">
            In {account.bank === 'other' ? 'your bank’s' : `${account.bank_label}’s`} online
            banking, open the account’s transactions and download them. OFX is best; CSV works too.
            Overlapping dates are fine: anything already here is skipped.
          </p>
          <input
            ref={input}
            type="file"
            accept=".csv,.ofx,.qfx,.txt"
            className="sr-only"
            aria-label="Statement file"
            onChange={(e) => {
              const f = e.target.files?.[0];
              if (f) void read(f, null);
              e.target.value = '';
            }}
          />
        </div>

        {form.busy && !preview ? (
          <p className="text-sm text-text-muted">Reading the statement…</p>
        ) : null}
        <FormMessage message={form.message} />

        {preview ? (
          <>
            {needsColumns ? (
              <section className="rounded-lg border border-amber-300 bg-amber-50 p-4">
                <h3 className="text-sm font-semibold">Which columns are which?</h3>
                <p className="mb-3 text-xs text-text-muted">
                  We couldn’t tell from this file. Pick the date, a description, and either one
                  amount column or money in and money out.
                </p>
                <div className="grid gap-2 sm:grid-cols-2">
                  {pickable.map((f) => (
                    <label key={f} className="flex items-center justify-between gap-2 text-sm">
                      <span>{columnLabels[f]}</span>
                      <select
                        value={mapping?.[f] ?? ''}
                        onChange={(e) =>
                          setMapping({
                            ...(mapping ?? emptyMapping),
                            [f]: e.target.value === '' ? null : Number(e.target.value),
                          })
                        }
                        className="min-h-9 w-44 rounded-md border border-border bg-surface px-2"
                      >
                        <option value="">Not in this file</option>
                        {preview.headers.map((h, i) => (
                          <option key={i} value={i}>
                            {h || `Column ${i + 1}`}
                          </option>
                        ))}
                      </select>
                    </label>
                  ))}
                </div>
                <Button
                  className="mt-3"
                  variant="secondary"
                  loading={form.busy}
                  onClick={() => file && void read(file, mapping)}
                >
                  Read it again
                </Button>
              </section>
            ) : null}

            {preview.lines.length > 0 ? (
              <section className="flex flex-col gap-2">
                <p className="text-sm">
                  <span className="text-base font-semibold">
                    {preview.new} new transaction{preview.new === 1 ? '' : 's'}
                  </span>{' '}
                  from {longDate(preview.date_from)} to {longDate(preview.date_to)}
                  {preview.duplicates > 0 ? (
                    <span className="text-text-muted">
                      {' '}
                      · {preview.duplicates} already here, skipped
                    </span>
                  ) : null}
                </p>
                {preview.errors.length > 0 ? (
                  <details className="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    <summary className="cursor-pointer font-semibold">
                      {preview.errors.length} row{preview.errors.length === 1 ? '' : 's'} we
                      couldn’t read
                    </summary>
                    <ul className="mt-1 list-disc pl-5">
                      {preview.errors.slice(0, 10).map((e) => (
                        <li key={e.row}>
                          Row {e.row}: {e.problem}
                        </li>
                      ))}
                    </ul>
                  </details>
                ) : null}
                <div className="max-h-[50vh] overflow-y-auto rounded-md border border-border">
                  <table className="w-full text-sm">
                    <thead className="sticky top-0 bg-surface text-left text-xs text-text-muted">
                      <tr>
                        <th className="px-2 py-2">Date</th>
                        <th>Description</th>
                        <th className="whitespace-nowrap px-2 text-right">Amount</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {preview.lines.map((l, i) => (
                        <tr key={i} className={l.duplicate ? 'text-text-muted' : ''}>
                          <td className="whitespace-nowrap px-2 py-1.5">{longDate(l.date)}</td>
                          <td>
                            {l.description}
                            {l.duplicate ? (
                              <span className="ml-2 rounded-full bg-background px-2 text-xs">
                                Already here
                              </span>
                            ) : null}
                          </td>
                          <td
                            className={`whitespace-nowrap px-2 text-right tabular-nums ${l.amount_minor > 0 ? 'text-emerald-800' : ''}`}
                          >
                            {l.amount_minor > 0 ? '+' : ''}
                            {money(l.amount_minor)}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                {preview.shown < preview.new + preview.duplicates ? (
                  <p className="text-xs text-text-muted">
                    Showing the first {preview.shown}; all {preview.new + preview.duplicates} come
                    in.
                  </p>
                ) : null}
                <div className="sticky bottom-0 flex gap-2 bg-surface pt-2">
                  <Button
                    onClick={() => void confirm()}
                    loading={form.busy}
                    disabled={preview.new === 0}
                  >
                    {preview.new === 0
                      ? 'Nothing new to bring in'
                      : `Bring in ${preview.new} transaction${preview.new === 1 ? '' : 's'}`}
                  </Button>
                  <Button variant="secondary" onClick={onClose}>
                    Cancel
                  </Button>
                </div>
              </section>
            ) : null}
          </>
        ) : null}
      </aside>
    </>
  );
}

import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Plus } from 'lucide-react';
import { useSubmit } from '../../lib/forms';
import { usePayItems, type PayItem, type PayKind } from '../../lib/payroll';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

const groups: { kind: PayKind; label: string; help: string }[] = [
  { kind: 'earning', label: 'Earnings', help: 'Added to pay.' },
  { kind: 'deduction', label: 'Deductions', help: 'Taken off pay.' },
  {
    kind: 'employer',
    label: 'Paid by the company',
    help: 'On top of pay; some count as taxable benefits.',
  },
];

function rules(i: PayItem): string {
  const parts = [
    i.taxable_bp === 10000
      ? i.kind === 'deduction'
        ? ''
        : 'taxed'
      : i.taxable_bp === 0
        ? 'not taxed'
        : `${i.taxable_bp / 100}% taxed`,
    i.kind !== 'deduction' && i.uif ? 'counts for UIF' : '',
    i.reduces_tax ? 'lowers taxable pay' : '',
    i.calc === 'percent' ? '% of basic' : '',
  ].filter(Boolean);
  return parts.join(' · ');
}

/** A company's earnings, deductions and company contributions (Sprint 37A). */
export function PayItemsView({ companyId }: { companyId: string }) {
  const items = usePayItems(companyId);
  const [adding, setAdding] = useState<PayKind | null>(null);
  const list = items.data ?? [];

  return (
    <div className="grid gap-4 lg:grid-cols-3">
      {groups.map((g) => (
        <section key={g.kind} className="rounded-lg border border-border bg-surface p-4">
          <h2 className="font-semibold">{g.label}</h2>
          <p className="text-xs text-text-muted">{g.help}</p>
          <ul className="mt-3 divide-y divide-border">
            {list
              .filter((i) => i.kind === g.kind)
              .map((i) => (
                <li key={i.id} className="py-2 text-sm">
                  <div className="flex items-baseline justify-between gap-2">
                    <span className="font-medium">{i.name}</span>
                    {i.sars_code ? (
                      <span className="text-xs text-text-muted">SARS {i.sars_code}</span>
                    ) : null}
                  </div>
                  <p className="text-xs text-text-muted">{rules(i)}</p>
                </li>
              ))}
          </ul>
          {adding === g.kind ? (
            <NewItem companyId={companyId} kind={g.kind} onDone={() => setAdding(null)} />
          ) : (
            <button
              type="button"
              onClick={() => setAdding(g.kind)}
              className="mt-2 inline-flex items-center gap-1 text-sm font-semibold text-brand"
            >
              <Plus aria-hidden className="h-4 w-4" /> Add{' '}
              {g.kind === 'employer'
                ? 'a company contribution'
                : `an ${g.kind}`.replace('an deduction', 'a deduction')}
            </button>
          )}
        </section>
      ))}
    </div>
  );
}

function NewItem({
  companyId,
  kind,
  onDone,
}: {
  companyId: string;
  kind: PayKind;
  onDone: () => void;
}) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [name, setName] = useState('');
  const [code, setCode] = useState('');
  const [taxed, setTaxed] = useState('100');
  const [uif, setUif] = useState(kind === 'earning');
  const [reduces, setReduces] = useState(false);
  const [percent, setPercent] = useState(false);

  async function save(e: React.FormEvent) {
    e.preventDefault();
    const r = await form.run(() =>
      sendJson('POST', 'payroll/items', {
        company_id: companyId,
        kind,
        name,
        sars_code: code || null,
        taxable_bp: Math.round(Number(taxed) * 100),
        uif,
        reduces_tax: reduces,
        calc: percent ? 'percent' : 'fixed',
      }),
    );
    if (r === undefined) return;
    void queryClient.invalidateQueries({ queryKey: ['pay-items', companyId] });
    onDone();
  }

  return (
    <form
      onSubmit={(e) => void save(e)}
      className="mt-3 flex flex-col gap-2 rounded-md bg-background p-3 text-sm"
    >
      <label className="flex flex-col gap-1">
        <span className="text-xs text-text-muted">Name</span>
        <input
          value={name}
          onChange={(e) => setName(e.target.value)}
          className="min-h-9 rounded-md border border-border bg-surface px-2"
          required
        />
      </label>
      <div className="flex gap-2">
        <label className="flex flex-1 flex-col gap-1">
          <span className="text-xs text-text-muted">SARS code (if any)</span>
          <input
            inputMode="numeric"
            value={code}
            onChange={(e) => setCode(e.target.value)}
            className="min-h-9 rounded-md border border-border bg-surface px-2"
          />
        </label>
        {kind !== 'deduction' ? (
          <label className="flex w-24 flex-col gap-1">
            <span className="text-xs text-text-muted">% taxed</span>
            <input
              inputMode="numeric"
              value={taxed}
              onChange={(e) => setTaxed(e.target.value)}
              className="min-h-9 rounded-md border border-border bg-surface px-2"
            />
          </label>
        ) : null}
      </div>
      {kind === 'earning' ? (
        <label className="flex items-center gap-2">
          <input type="checkbox" checked={uif} onChange={(e) => setUif(e.target.checked)} /> Counts
          for UIF
        </label>
      ) : (
        <label className="flex items-center gap-2">
          <input type="checkbox" checked={reduces} onChange={(e) => setReduces(e.target.checked)} />{' '}
          Lowers taxable pay (pension, provident or retirement fund)
        </label>
      )}
      <label className="flex items-center gap-2">
        <input type="checkbox" checked={percent} onChange={(e) => setPercent(e.target.checked)} /> A
        percentage of basic pay
      </label>
      <div className="flex gap-3">
        <button
          type="submit"
          disabled={form.busy}
          className="min-h-9 rounded-md bg-brand px-3 font-semibold text-white"
        >
          Add
        </button>
        <button type="button" onClick={onDone} className="underline">
          Cancel
        </button>
      </div>
      <FormMessage message={form.message} />
    </form>
  );
}

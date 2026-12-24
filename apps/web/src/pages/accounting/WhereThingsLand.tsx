import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '../../components/ui';
import { useAccounts, type Account, type Mappings, type MappingRow } from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

type Kind = 'item' | 'supplier' | 'payment_method';

const fits: Record<Kind, (a: Account) => boolean> = {
  item: (a) => a.type === 'income',
  supplier: (a) =>
    a.type === 'expense' ||
    (a.type === 'asset' &&
      ['current_asset', 'stock', 'fixed_asset', 'non_current_asset'].includes(a.subtype)),
  payment_method: (a) => a.type === 'asset' && a.subtype === 'bank',
};

/**
 * Where things land (Sprint 32C): choose once where an item's income, a
 * supplier's invoices or a payment method's money goes; everything after
 * posts there by itself.
 */
export function WhereThingsLand({
  companyId,
  canManage,
}: {
  companyId: string;
  canManage: boolean;
}) {
  const queryClient = useQueryClient();
  const accounts = useAccounts(companyId);
  const form = useSubmit();
  const map = useQuery({
    queryKey: ['accounting-mappings', companyId],
    queryFn: async () =>
      (await getJson<{ data: Mappings }>(`accounting/mappings?company_id=${companyId}`)).data,
  });
  async function save(kind: Kind, ref: string, accountId: string) {
    const r = await form.run(() =>
      sendJson<{ data: Mappings }>('PUT', 'accounting/mappings', {
        company_id: companyId,
        kind,
        ref,
        account_id: accountId || null,
      }),
    );
    if (r) queryClient.setQueryData(['accounting-mappings', companyId], r.data);
  }
  const m = map.data;
  const sections: { kind: Kind; title: string; hint: string; rows: MappingRow[]; empty: string }[] =
    m
      ? [
          {
            kind: 'item',
            title: 'Income from your items',
            hint: 'Where each saved item’s sales land.',
            rows: m.items,
            empty: 'No saved items yet. Items you save on quotes and invoices appear here.',
          },
          {
            kind: 'supplier',
            title: 'Supplier invoices',
            hint: 'Where each supplier’s invoices land: a cost, or an asset like equipment.',
            rows: m.suppliers,
            empty: 'No suppliers yet.',
          },
          {
            kind: 'payment_method',
            title: 'Payments you receive',
            hint: 'Which bank or cash account each way of paying goes into.',
            rows: m.methods,
            empty: '',
          },
        ]
      : [];
  return (
    <div className="flex flex-col gap-4">
      <p className="text-sm text-text-muted">
        Invoices, payments and supplier invoices post to the books by themselves. Choose once where
        things land; it applies from now on. To move past amounts, post a journal.
      </p>
      <FormMessage message={form.message} />
      {sections.map((s) => (
        <Card key={s.kind} title={s.title}>
          <p className="mb-2 text-sm text-text-muted">{s.hint}</p>
          {s.rows.length === 0 ? <p className="text-sm text-text-muted">{s.empty}</p> : null}
          <ul className="divide-y divide-border">
            {s.rows.map((r) => (
              <li key={r.ref} className="flex flex-wrap items-center gap-3 py-2 text-sm">
                <span className="min-w-48 flex-1 font-medium">{r.name}</span>
                <select
                  aria-label={`Where ${r.name} lands`}
                  value={r.account_id ?? ''}
                  disabled={!canManage}
                  onChange={(e) => void save(s.kind, r.ref, e.target.value)}
                  className={`min-h-10 w-80 rounded-md border bg-surface px-2 ${r.account_id ? 'border-brand' : 'border-border text-text-muted'}`}
                >
                  <option value="">Default: {m?.defaults[s.kind]}</option>
                  {(accounts.data ?? [])
                    .filter((a) => !a.archived && fits[s.kind](a))
                    .map((a) => (
                      <option key={a.id} value={a.id}>
                        {a.code} {a.name}
                      </option>
                    ))}
                </select>
              </li>
            ))}
          </ul>
        </Card>
      ))}
    </div>
  );
}

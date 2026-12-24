import { typeLabels, type Account, type AccountType } from '../../lib/accounting';

const order: AccountType[] = ['asset', 'liability', 'equity', 'income', 'expense'];

/** Pick an account, grouped the way the chart is (Sprint 32B). */
export function AccountPicker({
  accounts,
  value,
  onChange,
  label,
}: {
  accounts: Account[];
  value: string;
  onChange: (id: string) => void;
  label: string;
}) {
  return (
    <select
      aria-label={label}
      value={value}
      onChange={(e) => onChange(e.target.value)}
      className="min-h-10 w-full rounded-md border border-border bg-surface px-2"
    >
      <option value="">Pick an account…</option>
      {order.map((t) => (
        <optgroup key={t} label={typeLabels[t]}>
          {accounts
            .filter((a) => a.type === t && !a.archived)
            .map((a) => (
              <option key={a.id} value={a.id}>
                {a.code} {a.name}
              </option>
            ))}
        </optgroup>
      ))}
    </select>
  );
}

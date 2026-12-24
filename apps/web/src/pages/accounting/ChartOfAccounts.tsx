import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Archive, ArchiveRestore, Lock, Pencil, Plus, Search } from 'lucide-react';
import { Button, Card } from '../../components/ui';
import {
  subtypeLabels,
  subtypesByType,
  typeHints,
  typeLabels,
  useAccounts,
  type Account,
  type AccountType,
} from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

const order: AccountType[] = ['asset', 'liability', 'equity', 'income', 'expense'];
const field = 'min-h-10 rounded-md border border-border bg-surface px-2';

/**
 * The chart of accounts (Sprint 32A), grouped the way owners think about
 * money: what you own, what you owe, income and costs. Accounts the platform
 * posts to carry a lock and can be renamed but not removed.
 */
export function ChartOfAccounts({
  companyId,
  canManage,
}: {
  companyId: string;
  canManage: boolean;
}) {
  const [archived, setArchived] = useState(false);
  const [q, setQ] = useState('');
  const [adding, setAdding] = useState<AccountType | null>(null);
  const accounts = useAccounts(companyId, archived);
  const needle = q.trim().toLowerCase();
  const list = (accounts.data ?? []).filter(
    (a) =>
      !needle || a.name.toLowerCase().includes(needle) || a.code.toLowerCase().startsWith(needle),
  );

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-2">
        <label className="relative flex-1">
          <Search aria-hidden className="absolute left-2.5 top-3 h-4 w-4 text-text-muted" />
          <input
            aria-label="Find an account"
            value={q}
            onChange={(e) => setQ(e.target.value)}
            placeholder="Find an account by name or number"
            className={`w-full pl-8 ${field}`}
          />
        </label>
        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={archived}
            onChange={(e) => setArchived(e.target.checked)}
          />
          Show archived
        </label>
      </div>
      {order.map((type) => {
        const rows = list.filter((a) => a.type === type);
        return (
          <Card key={type}>
            <div className="mb-2 flex flex-wrap items-baseline justify-between gap-2">
              <div>
                <h2 className="text-base font-semibold">{typeLabels[type]}</h2>
                <p className="text-xs text-text-muted">{typeHints[type]}</p>
              </div>
              {canManage ? (
                <Button variant="ghost" onClick={() => setAdding(type)}>
                  <Plus aria-hidden className="h-4 w-4" /> Add
                </Button>
              ) : null}
            </div>
            {adding === type ? (
              <AccountForm companyId={companyId} type={type} onDone={() => setAdding(null)} />
            ) : null}
            <ul className="divide-y divide-border">
              {rows.map((a) => (
                <AccountRow key={a.id} a={a} companyId={companyId} canManage={canManage} />
              ))}
              {rows.length === 0 ? (
                <li className="py-2 text-sm text-text-muted">None match.</li>
              ) : null}
            </ul>
          </Card>
        );
      })}
    </div>
  );
}

function AccountRow({
  a,
  companyId,
  canManage,
}: {
  a: Account;
  companyId: string;
  canManage: boolean;
}) {
  const [editing, setEditing] = useState(false);
  const queryClient = useQueryClient();
  const form = useSubmit();
  async function toggle() {
    const r = await form.run(() =>
      sendJson('POST', `accounting/accounts/${a.id}/${a.archived ? 'restore' : 'archive'}`, {}),
    );
    if (r) await queryClient.invalidateQueries({ queryKey: ['accounting-accounts', companyId] });
  }
  if (editing) {
    return (
      <li className="py-2">
        <AccountForm
          companyId={companyId}
          type={a.type}
          account={a}
          onDone={() => setEditing(false)}
        />
      </li>
    );
  }
  return (
    <li
      className={`flex flex-wrap items-center gap-3 py-2 text-sm ${a.archived ? 'opacity-60' : ''}`}
    >
      <span className="w-14 font-mono text-text-muted">{a.code}</span>
      <span className="min-w-40 flex-1">
        <span className="font-medium">{a.name}</span>
        {a.system ? (
          <span
            className="ml-2 inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 text-xs text-slate-700"
            title="The platform posts to this account by itself"
          >
            <Lock aria-hidden className="h-3 w-3" /> Kept by the platform
          </span>
        ) : null}
        {a.intercompany ? (
          <span className="ml-2 rounded-full bg-violet-100 px-2 text-xs text-violet-800">
            Between companies
          </span>
        ) : null}
        {a.description ? (
          <span className="block text-xs text-text-muted">{a.description}</span>
        ) : null}
      </span>
      <span className="text-xs text-text-muted">{subtypeLabels[a.subtype] ?? a.subtype}</span>
      {canManage ? (
        <span className="flex gap-1">
          <button
            type="button"
            aria-label={`Change ${a.name}`}
            onClick={() => setEditing(true)}
            className="rounded p-1.5 hover:bg-background"
          >
            <Pencil aria-hidden className="h-4 w-4" />
          </button>
          {!a.system ? (
            <button
              type="button"
              aria-label={a.archived ? `Restore ${a.name}` : `Archive ${a.name}`}
              onClick={() => void toggle()}
              className="rounded p-1.5 hover:bg-background"
            >
              {a.archived ? (
                <ArchiveRestore aria-hidden className="h-4 w-4" />
              ) : (
                <Archive aria-hidden className="h-4 w-4" />
              )}
            </button>
          ) : null}
        </span>
      ) : null}
      <FormMessage message={form.message} />
    </li>
  );
}

function AccountForm({
  companyId,
  type,
  account,
  onDone,
}: {
  companyId: string;
  type: AccountType;
  account?: Account;
  onDone: () => void;
}) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [code, setCode] = useState(account?.code ?? '');
  const [name, setName] = useState(account?.name ?? '');
  const [subtype, setSubtype] = useState(account?.subtype ?? subtypesByType[type][0]);
  const [description, setDescription] = useState(account?.description ?? '');
  const choices = account?.system ? [account.subtype] : subtypesByType[type];

  async function save() {
    const body = { code, name, type, subtype, description: description || null };
    const r = await form.run(() =>
      account
        ? sendJson('PUT', `accounting/accounts/${account.id}`, body)
        : sendJson('POST', 'accounting/accounts', { company_id: companyId, ...body }),
    );
    if (r) {
      await queryClient.invalidateQueries({ queryKey: ['accounting-accounts', companyId] });
      onDone();
    }
  }

  return (
    <div className="mb-2 flex flex-col gap-2 rounded-md bg-background p-3 text-sm">
      <div className="flex flex-wrap gap-2">
        <input
          aria-label="Number"
          value={code}
          onChange={(e) => setCode(e.target.value)}
          placeholder="Number, like 6460"
          className={`w-28 ${field}`}
        />
        <input
          aria-label="Name"
          value={name}
          onChange={(e) => setName(e.target.value)}
          placeholder="Name, like Generator fuel"
          className={`flex-1 ${field}`}
        />
        <select
          aria-label="Kind"
          value={subtype}
          onChange={(e) => setSubtype(e.target.value)}
          className={field}
          disabled={choices.length === 1}
        >
          {choices.map((s) => (
            <option key={s} value={s}>
              {subtypeLabels[s] ?? s}
            </option>
          ))}
        </select>
      </div>
      <input
        aria-label="What goes here"
        value={description}
        onChange={(e) => setDescription(e.target.value)}
        placeholder="What goes here (optional), so others pick the right account"
        className={field}
      />
      <FormMessage message={form.message} />
      <div className="flex gap-2">
        <Button onClick={() => void save()} loading={form.busy} disabled={!code || name.length < 2}>
          {account ? 'Save' : 'Add account'}
        </Button>
        <Button variant="ghost" onClick={onDone}>
          Cancel
        </Button>
      </div>
    </div>
  );
}

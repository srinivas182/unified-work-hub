import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Bot, ExternalLink, Plus, Search, Undo2, X } from 'lucide-react';
import { Link } from 'react-router';
import { Button, Card } from '../../components/ui';
import {
  kindLabels,
  longDate,
  sourceLink,
  type EntryDetail,
  type EntryKind,
  type EntrySummary,
} from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { money, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { JournalForm } from './JournalForm';
import { useKeepTyping } from '../../lib/useKeepTyping';

const filters: { key: EntryKind | ''; label: string }[] = [
  { key: '', label: 'All' },
  { key: 'manual', label: 'By hand' },
  { key: 'invoice', label: 'Invoices' },
  { key: 'payment', label: 'Payments' },
  { key: 'supplier_invoice', label: 'Supplier invoices' },
  { key: 'payroll', label: 'Pay runs' },
  { key: 'opening', label: 'Opening balances' },
  { key: 'reversal', label: 'Reversals' },
];

/** Every entry in the books, newest first (Sprint 32B). Most post themselves; journals by hand are a form away. */
export function Journals({ companyId, canPost }: { companyId: string; canPost: boolean }) {
  const [kind, setKind] = useState<EntryKind | ''>('');
  const [q, setQ] = useState('');
  const [open, setOpen] = useState<string | null>(null);
  const [writing, setWriting] = useState(false);
  const list = useQuery({
    queryKey: ['accounting-journals', companyId, kind, q],
    queryFn: async () =>
      await getJson<{ data: EntrySummary[]; meta: { next: string | null } }>(
        `accounting/journals?company_id=${companyId}${kind ? `&kind=${kind}` : ''}${q ? `&q=${encodeURIComponent(q)}` : ''}`,
      ),
  });

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-2">
        <div role="group" aria-label="Show" className="flex flex-wrap gap-1">
          {filters.map((f) => (
            <button
              key={f.key}
              type="button"
              aria-pressed={kind === f.key}
              onClick={() => setKind(f.key)}
              className={`rounded-full border px-3 py-1 text-sm ${kind === f.key ? 'border-brand bg-brand text-white' : 'border-border hover:bg-background'}`}
            >
              {f.label}
            </button>
          ))}
        </div>
        <label className="relative ml-auto">
          <Search aria-hidden className="absolute left-2.5 top-3 h-4 w-4 text-text-muted" />
          <input
            aria-label="Find a journal"
            value={q}
            onChange={(e) => setQ(e.target.value)}
            placeholder="Number or what it’s for"
            className="min-h-10 rounded-md border border-border bg-surface pl-8 pr-2"
          />
        </label>
        {canPost ? (
          <Button onClick={() => setWriting(true)}>
            <Plus aria-hidden className="h-4 w-4" /> New journal
          </Button>
        ) : null}
      </div>
      {writing ? (
        <JournalForm
          companyId={companyId}
          onDone={(id) => {
            setWriting(false);
            if (id) setOpen(id);
          }}
        />
      ) : null}
      <Card>
        <table className="w-full text-sm">
          <thead className="text-left text-xs text-text-muted">
            <tr>
              <th className="py-2">Number</th>
              <th>Date</th>
              <th>What it’s for</th>
              <th>From</th>
              <th className="whitespace-nowrap pl-3 text-right">Amount</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-border">
            {(list.data?.data ?? []).map((e) => (
              <tr
                key={e.id}
                className="cursor-pointer hover:bg-background"
                onClick={() => setOpen(e.id)}
              >
                <td className="whitespace-nowrap py-2 pr-3 font-mono">
                  <button
                    type="button"
                    className="underline-offset-2 hover:underline"
                    onClick={() => setOpen(e.id)}
                  >
                    {e.number}
                  </button>
                </td>
                <td className="whitespace-nowrap pr-3">{longDate(e.date)}</td>
                <td className={e.reversed ? 'text-text-muted line-through' : ''}>{e.memo}</td>
                <td>
                  <span className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 text-xs text-slate-700">
                    {e.by_platform ? (
                      <Bot aria-label="Posted by the platform" className="h-3 w-3" />
                    ) : null}
                    {kindLabels[e.kind]}
                  </span>
                </td>
                <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                  {money(e.total_minor)}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        {list.data && list.data.data.length === 0 ? (
          <p className="py-4 text-center text-sm text-text-muted">
            Nothing here yet. Invoices, payments and supplier invoices will appear as they happen.
          </p>
        ) : null}
      </Card>
      {open ? (
        <JournalPanel
          id={open}
          companyId={companyId}
          canPost={canPost}
          onClose={() => setOpen(null)}
          onOpen={setOpen}
        />
      ) : null}
    </div>
  );
}

function JournalPanel({
  id,
  companyId,
  canPost,
  onClose,
  onOpen,
}: {
  id: string;
  companyId: string;
  canPost: boolean;
  onClose: () => void;
  onOpen: (id: string) => void;
}) {
  const keep = useKeepTyping(onClose); // a stray tap outside doesn't lose typing
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [reason, setReason] = useState('');
  const [reversing, setReversing] = useState(false);
  const entry = useQuery({
    queryKey: ['accounting-journal', id],
    queryFn: async () => (await getJson<{ data: EntryDetail }>(`accounting/journals/${id}`)).data,
  });
  const e = entry.data;
  async function reverse() {
    const r = await form.run(() =>
      sendJson<{ data: EntryDetail }>('POST', `accounting/journals/${id}/reverse`, { reason }),
    );
    if (r) {
      await queryClient.invalidateQueries({ queryKey: ['accounting-journals', companyId] });
      await queryClient.invalidateQueries({ queryKey: ['accounting-journal', id] });
      setReversing(false);
      onOpen(r.data.id);
    }
  }
  return (
    <>
      <div aria-hidden className="fixed inset-0 z-20 bg-black/20" onClick={keep.closeUnlessTyped} />
      <aside
        {...keep.watch}
        aria-label="Journal"
        className="fixed inset-y-0 right-0 z-30 flex w-full max-w-lg flex-col gap-3 overflow-y-auto border-l border-border bg-surface p-5 shadow-xl"
      >
        <div className="flex items-start justify-between">
          <div>
            <h2 className="text-lg font-semibold">
              {e ? `${e.number} · ${kindLabels[e.kind]}` : 'Loading…'}
            </h2>
            {e ? (
              <p className="text-sm text-text-muted">
                {longDate(e.date)} · posted by {e.posted_by ?? 'someone'}
              </p>
            ) : null}
          </div>
          <button
            type="button"
            aria-label="Close"
            onClick={onClose}
            className="rounded p-1.5 hover:bg-background"
          >
            <X aria-hidden className="h-5 w-5" />
          </button>
        </div>
        {e ? (
          <>
            <p className="text-sm">{e.memo}</p>
            {e.reversed_by ? (
              <p className="rounded-md bg-amber-50 px-3 py-2 text-sm">
                Reversed by{' '}
                <button
                  type="button"
                  className="font-semibold underline"
                  onClick={() => onOpen(e.reversed_by!.id)}
                >
                  {e.reversed_by.number}
                </button>
                , so it no longer counts.
              </p>
            ) : null}
            {e.reverses ? (
              <p className="rounded-md bg-slate-50 px-3 py-2 text-sm">
                Puts right{' '}
                <button
                  type="button"
                  className="font-semibold underline"
                  onClick={() => onOpen(e.reverses!.id)}
                >
                  {e.reverses.number}
                </button>
                .
              </p>
            ) : null}
            <table className="w-full text-sm">
              <thead className="text-left text-xs text-text-muted">
                <tr>
                  <th className="py-1">Account</th>
                  <th className="whitespace-nowrap pl-3 text-right">Debit</th>
                  <th className="whitespace-nowrap pl-3 text-right">Credit</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {e.lines.map((l, i) => (
                  <tr key={i}>
                    <td className="py-1.5">
                      {l.account}
                      {l.description ? (
                        <span className="block text-xs text-text-muted">{l.description}</span>
                      ) : null}
                    </td>
                    <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                      {l.debit_minor ? money(l.debit_minor) : ''}
                    </td>
                    <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                      {l.credit_minor ? money(l.credit_minor) : ''}
                    </td>
                  </tr>
                ))}
                <tr className="font-semibold">
                  <td className="py-1.5">Total</td>
                  <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                    {money(e.total_minor)}
                  </td>
                  <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                    {money(e.total_minor)}
                  </td>
                </tr>
              </tbody>
            </table>
            {canPost && !e.reversed && (e.kind === 'manual' || e.kind === 'opening') ? (
              reversing ? (
                <div className="flex flex-col gap-2 rounded-md bg-background p-3 text-sm">
                  <label className="flex flex-col gap-1.5">
                    <span className="font-semibold">
                      Why reverse it? Your accountant will see this.
                    </span>
                    <input
                      value={reason}
                      onChange={(ev) => setReason(ev.target.value)}
                      placeholder="For example: posted to the wrong account"
                      className="min-h-10 rounded-md border border-border bg-surface px-2"
                    />
                  </label>
                  <FormMessage message={form.message} />
                  <div className="flex gap-2">
                    <Button
                      variant="secondary"
                      onClick={() => void reverse()}
                      loading={form.busy}
                      disabled={reason.trim().length < 5}
                    >
                      Reverse it
                    </Button>
                    <Button variant="ghost" onClick={() => setReversing(false)}>
                      Back
                    </Button>
                  </div>
                </div>
              ) : (
                <Button variant="ghost" className="self-start" onClick={() => setReversing(true)}>
                  <Undo2 aria-hidden className="h-4 w-4" /> Reverse…
                </Button>
              )
            ) : null}
            {sourceLink(e.source_type, e.source_id) ? (
              <Link
                to={sourceLink(e.source_type, e.source_id)!}
                className="inline-flex items-center gap-1 self-start text-sm font-semibold underline"
              >
                Open the {kindLabels[e.kind].toLowerCase()}{' '}
                <ExternalLink aria-hidden className="h-3.5 w-3.5" />
              </Link>
            ) : null}
            {e.by_platform ? (
              <p className="text-xs text-text-muted">
                Posted by the platform from {kindLabels[e.kind].toLowerCase()}. To change it, change
                it there (for example with a credit note) and the books follow.
              </p>
            ) : null}
          </>
        ) : null}
      </aside>
    </>
  );
}

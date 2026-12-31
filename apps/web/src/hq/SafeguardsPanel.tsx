import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, ChevronDown, Circle, ShieldCheck, ShieldAlert } from 'lucide-react';
import { Button } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { hq } from './client';

interface Item {
  key: string;
  label: string;
  why: string;
  done: boolean;
  note: string | null;
  confirmed_by: string | null;
  confirmed_at: string | null;
}

interface Checklist {
  cell: string;
  in_country: boolean;
  complete: boolean;
  done: number;
  total: number;
  items: Item[];
}

/**
 * What must be true before a cell holds real personal information (Sprint 48A, ADR-0139):
 * POPIA's operator agreement, encryption, breach plan and information officer, and for a
 * cell outside South Africa, the cross-border basis and customers told where it is kept.
 */
export function SafeguardsPanel({
  cellId,
  complete,
  canManage,
}: {
  cellId: string;
  complete: boolean;
  canManage: boolean;
}) {
  const [open, setOpen] = useState(false);
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [editing, setEditing] = useState<string>();
  const [note, setNote] = useState('');
  const list = useQuery({
    queryKey: ['hq-safeguards', cellId],
    queryFn: () => hq<{ data: Checklist }>('GET', `cells/${cellId}/safeguards`),
    enabled: open,
  });
  const c = list.data?.data;

  async function save(key: string, confirm: boolean) {
    const ok = await form.run(async () => {
      await hq(
        confirm ? 'PUT' : 'DELETE',
        `cells/${cellId}/safeguards/${key}`,
        confirm ? { note } : undefined,
      );
      return true;
    });
    if (ok) {
      setEditing(undefined);
      setNote('');
      await queryClient.invalidateQueries({ queryKey: ['hq-safeguards', cellId] });
      await queryClient.invalidateQueries({ queryKey: ['hq-cells'] });
    }
  }

  const Icon = complete ? ShieldCheck : ShieldAlert;
  return (
    <div className="mt-3 rounded-md border border-border">
      <button
        type="button"
        aria-expanded={open}
        onClick={() => setOpen(!open)}
        className="flex min-h-10 w-full cursor-pointer items-center gap-2 rounded-md px-3 text-left hover:bg-background"
      >
        <Icon
          aria-hidden
          className={`h-4 w-4 ${complete ? 'text-emerald-600' : 'text-amber-600'}`}
        />
        <span className="font-semibold">
          {complete ? 'Ready for real information' : 'Sample information only'}
        </span>
        <span className="ml-auto text-xs text-text-muted">
          {c ? `${c.done} of ${c.total} safeguards` : 'Hosting safeguards'}
        </span>
        <span className="text-xs font-semibold text-brand">{open ? 'Hide' : 'Show'}</span>
        <ChevronDown
          aria-hidden
          className={`h-4 w-4 text-text-muted transition-transform ${open ? 'rotate-180' : ''}`}
        />
      </button>
      {open && c ? (
        <div className="flex flex-col gap-2 border-t border-border p-3">
          <div
            role="progressbar"
            aria-label={`${c.done} of ${c.total} safeguards confirmed`}
            aria-valuenow={c.done}
            aria-valuemin={0}
            aria-valuemax={c.total}
            className="h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"
          >
            <div
              className={`h-full ${c.complete ? 'bg-emerald-500' : 'bg-amber-500'}`}
              style={{ width: `${(c.done / c.total) * 100}%` }}
            />
          </div>
          <p className="text-xs text-text-muted">
            {c.in_country
              ? 'This cell is in South Africa.'
              : 'This cell is outside South Africa, so POPIA section 72 also applies.'}{' '}
            Workspaces in this cell can take real information once every item is confirmed.
          </p>
          <ul className="flex flex-col gap-2">
            {c.items.map((i) => (
              <li key={i.key} className="flex items-start gap-2">
                {i.done ? (
                  <CheckCircle2 aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                ) : (
                  <Circle aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-text-muted" />
                )}
                <div className="flex flex-1 flex-col gap-1">
                  <span className="font-medium">
                    {i.label}
                    <span className="sr-only">: {i.done ? 'confirmed' : 'not yet'}</span>
                  </span>
                  <span className="text-xs text-text-muted">{i.why}</span>
                  {i.done ? (
                    <span className="text-xs">
                      {i.note} · {i.confirmed_by},{' '}
                      {i.confirmed_at
                        ? new Date(i.confirmed_at).toLocaleDateString('en-ZA', {
                            day: 'numeric',
                            month: 'short',
                          })
                        : ''}
                    </span>
                  ) : null}
                  {editing === i.key ? (
                    <div className="flex flex-col gap-2">
                      <label className="flex flex-col gap-1 text-xs">
                        Where's the evidence?
                        <input
                          className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
                          value={note}
                          placeholder="e.g. Signed agreement in Drive → Legal"
                          onChange={(e) => setNote(e.target.value)}
                        />
                      </label>
                      <div className="flex gap-2">
                        <Button
                          loading={form.busy}
                          disabled={note.trim().length < 5}
                          onClick={() => void save(i.key, true)}
                        >
                          Confirm
                        </Button>
                        <Button variant="secondary" onClick={() => setEditing(undefined)}>
                          Cancel
                        </Button>
                      </div>
                    </div>
                  ) : null}
                </div>
                {canManage && editing !== i.key ? (
                  i.done ? (
                    <Button variant="secondary" onClick={() => void save(i.key, false)}>
                      Take back
                    </Button>
                  ) : (
                    <Button variant="secondary" onClick={() => setEditing(i.key)}>
                      Confirm
                    </Button>
                  )
                ) : null}
              </li>
            ))}
          </ul>
          <FormMessage message={form.message} />
        </div>
      ) : null}
    </div>
  );
}

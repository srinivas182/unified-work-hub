import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Plus, Trash2 } from 'lucide-react';
import { Button, Card } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { hq } from './client';
import { useHqCan } from './hooks';
import { healthDot, type Health } from './pilot';

interface Action {
  text: string;
  who: string | null;
  due: string | null;
  done: boolean;
}

interface CheckIn {
  id: string;
  held_on: string;
  health: Health;
  notes: string | null;
  actions: Action[];
  recorded_by: string;
}

const healthWords: Record<Health, string> = {
  green: 'Going well',
  amber: 'Needs attention',
  red: 'At risk',
};

/** A customer's weekly pilot check-ins, and recording a new one (Sprint 49B, ADR-0142). */
export function CheckInsCard({ groupId }: { groupId: string }) {
  const canManage = useHqCan('pilot.manage');
  const queryClient = useQueryClient();
  const form = useSubmit();
  const list = useQuery({
    queryKey: ['hq-checkins', groupId],
    queryFn: () => hq<{ data: CheckIn[] }>('GET', `customers/${groupId}/check-ins`),
  });
  const [adding, setAdding] = useState(false);
  const [heldOn, setHeldOn] = useState(() => new Date().toISOString().slice(0, 10));
  const [health, setHealth] = useState<Health>('green');
  const [notes, setNotes] = useState('');
  const [actions, setActions] = useState<{ text: string; who: string; due: string }[]>([]);

  async function save() {
    if (
      !form.check({
        notes:
          !notes.trim() &&
          !actions.some((a) => a.text.trim()) &&
          'Write what was discussed, or add an action, before saving.',
      })
    )
      return;
    const ok = await form.run(async () => {
      await hq('POST', `customers/${groupId}/check-ins`, {
        held_on: heldOn,
        health,
        notes: notes || null,
        actions: actions
          .filter((a) => a.text.trim())
          .map((a) => ({ text: a.text.trim(), who: a.who || null, due: a.due || null })),
      });
      return true;
    });
    if (ok) {
      setAdding(false);
      setNotes('');
      setActions([]);
      await queryClient.invalidateQueries({ queryKey: ['hq-checkins', groupId] });
      await queryClient.invalidateQueries({ queryKey: ['hq-pilot'] });
    }
  }

  async function tick(c: CheckIn, i: number, done: boolean) {
    await hq('PATCH', `check-ins/${c.id}/actions/${i}`, { done });
    await queryClient.invalidateQueries({ queryKey: ['hq-checkins', groupId] });
  }

  const items = list.data?.data ?? [];
  return (
    <Card title="Weekly check-ins">
      <div className="flex flex-col gap-3 text-sm">
        {items.length === 0 && !adding ? (
          <p className="text-text-muted">No check-ins yet.</p>
        ) : null}
        <ol className="flex flex-col gap-3">
          {items.map((c) => (
            <li key={c.id} className="flex flex-col gap-1 rounded-md border border-border p-3">
              <p className="flex items-center gap-2 font-semibold">
                <span aria-hidden className={`h-3 w-3 rounded-full ${healthDot[c.health]}`} />
                {new Date(`${c.held_on}T12:00:00`).toLocaleDateString('en-ZA', {
                  weekday: 'short',
                  day: 'numeric',
                  month: 'short',
                })}{' '}
                · {healthWords[c.health]}
                <span className="ml-auto text-xs font-normal text-text-muted">{c.recorded_by}</span>
              </p>
              {c.notes ? <p className="whitespace-pre-line">{c.notes}</p> : null}
              {c.actions.length > 0 ? (
                <ul className="flex flex-col gap-1">
                  {c.actions.map((a, i) => (
                    <li key={i}>
                      <label className="flex items-center gap-2">
                        <input
                          type="checkbox"
                          checked={a.done}
                          disabled={!canManage}
                          onChange={(e) => void tick(c, i, e.target.checked)}
                        />
                        <span className={a.done ? 'text-text-muted line-through' : ''}>
                          {a.text}
                          {a.who || a.due ? (
                            <span className="text-xs text-text-muted">
                              {' '}
                              ·{' '}
                              {[
                                a.who,
                                a.due
                                  ? `by ${new Date(`${a.due}T12:00:00`).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })}`
                                  : null,
                              ]
                                .filter(Boolean)
                                .join(', ')}
                            </span>
                          ) : null}
                        </span>
                      </label>
                    </li>
                  ))}
                </ul>
              ) : null}
            </li>
          ))}
        </ol>
        {canManage && adding ? (
          <form
            aria-label="New check-in"
            className="flex flex-col gap-3 rounded-md border border-brand/40 p-3"
            onSubmit={(e) => {
              e.preventDefault();
              void save();
            }}
          >
            <div className="flex flex-wrap items-end gap-3">
              <label className="flex flex-col gap-1">
                Held on
                <input
                  type="date"
                  className="min-h-10 rounded-md border border-border px-2"
                  value={heldOn}
                  onChange={(e) => setHeldOn(e.target.value)}
                />
              </label>
              <fieldset className="flex flex-col gap-1">
                <legend>How it’s going</legend>
                <div className="flex gap-1">
                  {(Object.keys(healthWords) as Health[]).map((h) => (
                    <button
                      key={h}
                      type="button"
                      aria-pressed={health === h}
                      onClick={() => setHealth(h)}
                      className={`flex min-h-10 items-center gap-1.5 rounded-full border px-3 ${health === h ? 'border-brand bg-brand/10 font-semibold' : 'border-border'}`}
                    >
                      <span aria-hidden className={`h-2.5 w-2.5 rounded-full ${healthDot[h]}`} />{' '}
                      {healthWords[h]}
                    </button>
                  ))}
                </div>
              </fieldset>
            </div>
            <label className="flex flex-col gap-1">
              Notes
              <textarea
                name="notes"
                rows={3}
                aria-invalid={form.fieldErrors.notes ? true : undefined}
                className="rounded-md border border-border p-2"
                value={notes}
                onChange={(e) => setNotes(e.target.value)}
              />
            </label>
            <div className="flex flex-col gap-2">
              <span>Actions</span>
              {actions.map((a, i) => (
                <div key={i} className="grid gap-2 sm:grid-cols-[1fr_8rem_9rem_auto]">
                  <input
                    aria-label={`Action ${i + 1}`}
                    className="min-h-10 rounded-md border border-border px-2"
                    value={a.text}
                    onChange={(e) =>
                      setActions(
                        actions.map((x, j) => (j === i ? { ...x, text: e.target.value } : x)),
                      )
                    }
                  />
                  <input
                    aria-label={`Who for action ${i + 1}`}
                    placeholder="Who"
                    className="min-h-10 rounded-md border border-border px-2"
                    value={a.who}
                    onChange={(e) =>
                      setActions(
                        actions.map((x, j) => (j === i ? { ...x, who: e.target.value } : x)),
                      )
                    }
                  />
                  <input
                    aria-label={`Due for action ${i + 1}`}
                    type="date"
                    className="min-h-10 rounded-md border border-border px-2"
                    value={a.due}
                    onChange={(e) =>
                      setActions(
                        actions.map((x, j) => (j === i ? { ...x, due: e.target.value } : x)),
                      )
                    }
                  />
                  <Button
                    type="button"
                    variant="ghost"
                    aria-label={`Remove action ${i + 1}`}
                    onClick={() => setActions(actions.filter((_, j) => j !== i))}
                  >
                    <Trash2 aria-hidden className="h-4 w-4" />
                  </Button>
                </div>
              ))}
              <Button
                type="button"
                variant="secondary"
                className="self-start"
                onClick={() => setActions([...actions, { text: '', who: '', due: '' }])}
              >
                <Plus aria-hidden className="h-4 w-4" /> Add an action
              </Button>
            </div>
            <div className="flex gap-2">
              <Button type="submit" loading={form.busy}>
                Save check-in
              </Button>
              <Button type="button" variant="secondary" onClick={() => setAdding(false)}>
                Cancel
              </Button>
            </div>
            <FormMessage message={form.message} />
          </form>
        ) : canManage ? (
          <Button variant="secondary" className="self-start" onClick={() => setAdding(true)}>
            <Plus aria-hidden className="h-4 w-4" /> Record a check-in
          </Button>
        ) : null}
      </div>
    </Card>
  );
}

import { useState, type FormEvent } from 'react';
import { useSearchParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Plane } from 'lucide-react';
import { Button, Field, FieldError } from '../../components/ui';
import { useMyCover } from '../../lib/approvals';
import { confirmAction } from '../../lib/confirm';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { longDate } from '../quotes/paperUtils';

/**
 * "While I'm away, send my approvals to…" (Batch C, ADR-0171). Opens ready
 * filled in from the leave email (?cover=1&from=…&to=…&to_user=…).
 */
export function AwayCover() {
  const cover = useMyCover();
  const queryClient = useQueryClient();
  const submit = useSubmit();
  const [params, setParams] = useSearchParams();
  const [today] = useState(() =>
    new Date().toLocaleDateString('en-CA', { timeZone: 'Africa/Johannesburg' }),
  );
  const [open, setOpen] = useState(params.get('cover') === '1');
  const [who, setWho] = useState(params.get('to_user') ?? '');
  const [from, setFrom] = useState(params.get('from') ?? today);
  const [to, setTo] = useState(params.get('to') ?? '');
  const [done, setDone] = useState<string>();
  const data = cover.data;
  if (
    !data ||
    (!data.is_approver && data.covers.length === 0 && data.covering.length === 0 && !open)
  )
    return null;

  async function save(e: FormEvent) {
    e.preventDefault();
    const ok = submit.check({
      cover_user_id: who ? '' : 'Choose who decides while you’re away.',
      starts_on: from ? '' : 'Choose the first day.',
      ends_on: !to
        ? 'Choose the last day.'
        : to < from
          ? 'The last day can’t be before the first day.'
          : '',
    });
    if (!ok) return;
    const res = await submit.run(() =>
      sendJson<{ data: { handed_over: number } }>('POST', 'approvals/cover', {
        cover_user_id: who,
        starts_on: from,
        ends_on: to,
      }),
    );
    if (res) {
      const name = data?.colleagues.find((c) => c.id === who)?.name ?? 'They';
      setDone(
        `${name} decides for you from ${longDate(from)} to ${longDate(to)}.${res.data.handed_over > 0 ? ` ${res.data.handed_over} waiting ${res.data.handed_over === 1 ? 'request went' : 'requests went'} to them now.` : ''}`,
      );
      setOpen(false);
      if (params.get('cover')) setParams({});
      void queryClient.invalidateQueries({ queryKey: ['approval-cover'] });
      void queryClient.invalidateQueries({ queryKey: ['approvals'] });
    }
  }

  async function end(id: string, name: string | null) {
    if (
      !(await confirmAction(`End cover by ${name ?? 'them'} now? New requests come to you again.`))
    )
      return;
    await submit.run(() => sendJson('DELETE', `approvals/cover/${id}`));
    void queryClient.invalidateQueries({ queryKey: ['approval-cover'] });
  }

  return (
    <section
      aria-label="While I’m away"
      className="flex flex-col gap-2 rounded-lg border border-border bg-surface p-4 text-sm"
    >
      <div className="flex flex-wrap items-center gap-2">
        <h2 className="flex flex-1 items-center gap-1.5 font-semibold">
          <Plane aria-hidden className="h-4 w-4 text-brand" /> While I’m away
        </h2>
        {!open ? (
          <Button type="button" variant="secondary" onClick={() => setOpen(true)}>
            Choose who decides for me
          </Button>
        ) : null}
      </div>
      {data.covers.length === 0 && !open ? (
        <p className="text-text-muted">
          Going on leave? Choose someone to decide your approvals, so nothing waits for you.
        </p>
      ) : null}
      {data.covers.map((c) => (
        <p key={c.id} className="flex flex-wrap items-center gap-2">
          <span>
            <strong>{c.name ?? 'Someone'}</strong> decides for you{' '}
            {c.active ? 'until' : `from ${longDate(c.starts_on)} to`} {longDate(c.ends_on)}.
          </span>
          <button
            type="button"
            onClick={() => void end(c.id, c.name)}
            className="text-brand underline"
          >
            {c.active ? 'I’m back: end it' : 'Remove'}
          </button>
        </p>
      ))}
      {data.covering.map((c) => (
        <p key={c.id} className="text-text-muted">
          You decide for <strong className="text-text">{c.name ?? 'a colleague'}</strong>{' '}
          {c.active ? 'until' : `from ${longDate(c.starts_on)} to`} {longDate(c.ends_on)}.
        </p>
      ))}
      {done ? <FormMessage tone="success" message={done} /> : null}
      {open ? (
        <form noValidate onSubmit={(e) => void save(e)} className="flex flex-col gap-3">
          <label className="flex flex-col gap-1">
            <span className="font-semibold">Send my approvals to</span>
            <select
              name="cover_user_id"
              value={who}
              onChange={(e) => setWho(e.target.value)}
              className="min-h-11 rounded-md border border-border bg-surface px-2"
            >
              <option value="">Choose someone…</option>
              {data.colleagues.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
            <FieldError message={submit.fieldErrors.cover_user_id} />
          </label>
          <div className="grid gap-3 sm:grid-cols-2">
            <Field
              label="From"
              name="starts_on"
              type="date"
              value={from}
              min={today}
              onChange={(e) => setFrom(e.target.value)}
              error={submit.fieldErrors.starts_on}
            />
            <Field
              label="Until (and including)"
              name="ends_on"
              type="date"
              value={to}
              min={from}
              onChange={(e) => setTo(e.target.value)}
              error={submit.fieldErrors.ends_on}
            />
          </div>
          <p className="text-text-muted">
            They get new requests meant for you, and the ones already waiting. You can still answer
            too. Nobody approves their own request.
          </p>
          <FormMessage message={submit.message} />
          <div className="flex gap-2">
            <Button type="submit" loading={submit.busy}>
              Save
            </Button>
            <Button type="button" variant="ghost" onClick={() => setOpen(false)}>
              Cancel
            </Button>
          </div>
        </form>
      ) : null}
    </section>
  );
}

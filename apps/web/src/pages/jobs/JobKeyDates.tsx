import { useEffect, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { CalendarClock, Check, Plus, Sparkles, Trash2 } from 'lucide-react';
import { Button } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { isoDay, kindWords, useJobKeyDates, whenWords, type KeyDateKind } from '../../lib/keyDates';
import { dayLabel } from '../../lib/leave';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';

/**
 * Key dates on a job (Sprint 27A): SARS deadlines, prescription and court
 * dates with reminders days ahead. SARS dates and prescription are worked
 * out from the rules, so nobody types them from memory.
 */
/** Sprint 57E: hidden on the job while empty (`tucked`); `start` opens it straight into its form. */
export function JobKeyDates({
  job,
  canChange,
  tucked = false,
  start = false,
}: {
  job: { id: string };
  canChange: boolean;
  tucked?: boolean;
  start?: boolean;
}) {
  const list = useJobKeyDates(job.id);
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [adding, setAdding] = useState<null | 'own' | 'sars' | 'prescription'>(
    start ? 'own' : null,
  );
  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ['key-dates', job.id] });
    void queryClient.invalidateQueries({ queryKey: ['key-dates-upcoming'] });
  };
  async function done(id: string, value: boolean) {
    if (await act.run(() => sendJson('PATCH', `key-dates/${id}`, { done: value }))) refresh();
  }
  async function remove(id: string) {
    if (
      (await confirmAction('Remove this date and its reminders?')) &&
      (await act.run(() => sendJson('DELETE', `key-dates/${id}`)))
    )
      refresh();
  }
  const rows = list.data ?? [];
  if (!canChange && rows.length === 0) return null;
  if (tucked && rows.length === 0 && !adding) return null;
  return (
    <section
      aria-label="Key dates"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="flex flex-wrap items-center gap-2">
        <CalendarClock aria-hidden className="h-5 w-5 text-brand" />
        <h2 className="flex-1 font-semibold">Key dates</h2>
        {canChange ? (
          <div className="flex flex-wrap gap-1.5">
            <Button
              type="button"
              variant="ghost"
              onClick={() => setAdding(adding === 'own' ? null : 'own')}
            >
              <Plus aria-hidden className="h-4 w-4" /> Add a date
            </Button>
            <Button
              type="button"
              variant="ghost"
              onClick={() => setAdding(adding === 'sars' ? null : 'sars')}
            >
              <Sparkles aria-hidden className="h-4 w-4" /> SARS dates
            </Button>
            <Button
              type="button"
              variant="ghost"
              onClick={() => setAdding(adding === 'prescription' ? null : 'prescription')}
            >
              Prescription
            </Button>
          </div>
        ) : null}
      </div>
      {adding === 'own' ? (
        <OwnDate
          job={job.id}
          onDone={() => {
            setAdding(null);
            refresh();
          }}
        />
      ) : null}
      {adding === 'sars' ? (
        <SarsDates
          job={job.id}
          onDone={() => {
            setAdding(null);
            refresh();
          }}
        />
      ) : null}
      {adding === 'prescription' ? (
        <Prescription
          job={job.id}
          onDone={() => {
            setAdding(null);
            refresh();
          }}
        />
      ) : null}
      {rows.length === 0 ? (
        <p className="text-sm text-text-muted">
          No key dates yet. Add court dates, filings or SARS deadlines; we’ll remind the owner
          before each one.
        </p>
      ) : (
        <ul className="flex flex-col divide-y divide-border">
          {rows.map((d) => (
            <li
              key={d.id}
              className={`flex flex-wrap items-center gap-3 py-2 text-sm ${d.done ? 'opacity-60' : ''}`}
            >
              <span
                className={`rounded-full px-2 py-0.5 text-xs font-semibold ${kindWords[d.kind].tone}`}
              >
                {kindWords[d.kind].label}
              </span>
              <span className="min-w-0 flex-1">
                <span className={`block font-medium ${d.done ? 'line-through' : ''}`}>
                  {d.label}
                </span>
                <span
                  className={`block text-xs ${!d.done && d.days < 0 ? 'font-semibold text-danger' : !d.done && d.days <= 3 ? 'font-semibold text-amber-800' : 'text-text-muted'}`}
                >
                  {dayLabel(d.due_on)} · {d.done ? 'done' : whenWords(d.days)}
                  {!d.done && d.remind_days.length
                    ? ` · reminders ${d.remind_days.join(', ')} days before`
                    : ''}
                </span>
              </span>
              {canChange ? (
                <>
                  <button
                    type="button"
                    onClick={() => void done(d.id, !d.done)}
                    className="inline-flex items-center gap-1 text-xs font-semibold text-brand underline"
                  >
                    <Check aria-hidden className="h-3.5 w-3.5" /> {d.done ? 'Not done' : 'Done'}
                  </button>
                  <button
                    type="button"
                    aria-label={`Remove ${d.label}`}
                    onClick={() => void remove(d.id)}
                    className="text-text-muted"
                  >
                    <Trash2 aria-hidden className="h-4 w-4" />
                  </button>
                </>
              ) : null}
            </li>
          ))}
        </ul>
      )}
      <FormMessage message={act.message} />
    </section>
  );
}

const input = 'min-h-10 rounded-md border border-border bg-background px-2 text-sm';

function OwnDate({ job, onDone }: { job: string; onDone: () => void }) {
  const act = useSubmit();
  const [label, setLabel] = useState('');
  const [kind, setKind] = useState<KeyDateKind>('court');
  const [due, setDue] = useState('');
  const [remind, setRemind] = useState('14, 3, 1');
  async function save() {
    const days = remind
      .split(/[,\s]+/)
      .filter(Boolean)
      .map(Number)
      .filter((n) => Number.isInteger(n) && n >= 0);
    if (
      await act.run(() =>
        sendJson('POST', `jobs/${job}/key-dates`, { label, kind, due_on: due, remind_days: days }),
      )
    )
      onDone();
  }
  return (
    <div className="flex flex-wrap items-end gap-2 rounded-lg bg-background p-3">
      <label className="flex flex-1 flex-col gap-1 text-sm font-medium">
        What
        <input
          value={label}
          onChange={(e) => setLabel(e.target.value)}
          placeholder="e.g. Plea due"
          className={input}
        />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Kind
        <select
          value={kind}
          onChange={(e) => setKind(e.target.value as KeyDateKind)}
          className={input}
        >
          {(Object.keys(kindWords) as KeyDateKind[]).map((k) => (
            <option key={k} value={k}>
              {kindWords[k].label}
            </option>
          ))}
        </select>
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Date
        <input type="date" value={due} onChange={(e) => setDue(e.target.value)} className={input} />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Remind (days before)
        <input
          value={remind}
          onChange={(e) => setRemind(e.target.value)}
          className={`${input} w-32`}
        />
      </label>
      <Button
        type="button"
        onClick={() => void save()}
        loading={act.busy}
        disabled={!label.trim() || !due}
      >
        Add
      </Button>
      <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
    </div>
  );
}

function SarsDates({ job, onDone }: { job: string; onDone: () => void }) {
  const act = useSubmit();
  const [options, setOptions] = useState<{ date: string; label: string; rule: string }[] | null>(
    null,
  );
  const [picked, setPicked] = useState<string[]>([]);
  useEffect(() => {
    const from = new Date();
    const to = new Date(from.getFullYear() + 1, from.getMonth(), from.getDate());
    let live = true;
    void getJson<{ data: { date: string; label: string; rule: string }[] }>(
      `key-dates/sars?from=${isoDay(from)}&to=${isoDay(to)}`,
    ).then((r) => {
      if (live) setOptions(r.data);
    });
    return () => {
      live = false;
    };
  }, []);
  async function add() {
    const chosen = (options ?? []).filter((o) => picked.includes(o.date + o.label));
    const ok = await act.run(async () => {
      for (const o of chosen)
        await sendJson('POST', `jobs/${job}/key-dates`, {
          label: o.label,
          kind: 'sars',
          due_on: o.date,
        });
      return true;
    });
    if (ok) onDone();
  }
  return (
    <div className="flex flex-col gap-2 rounded-lg bg-background p-3 text-sm">
      <p className="text-text-muted">
        The next 12 months of SARS dates that follow a fixed rule, moved off weekends and public
        holidays. Tick the ones this client needs.
      </p>
      <ul className="flex max-h-64 flex-col gap-1 overflow-y-auto">
        {(options ?? []).map((o) => {
          const key = o.date + o.label;
          return (
            <li key={key}>
              <label className="flex items-start gap-2">
                <input
                  type="checkbox"
                  checked={picked.includes(key)}
                  onChange={(e) =>
                    setPicked(e.target.checked ? [...picked, key] : picked.filter((p) => p !== key))
                  }
                  className="mt-0.5 h-4 w-4"
                />
                <span>
                  <span className="font-medium">{dayLabel(o.date)}</span> · {o.label}
                  <span className="block text-xs text-text-muted">{o.rule}</span>
                </span>
              </label>
            </li>
          );
        })}
      </ul>
      <Button
        type="button"
        onClick={() => void add()}
        loading={act.busy}
        disabled={picked.length === 0}
        className="self-start"
      >
        Add {picked.length || ''} {picked.length === 1 ? 'date' : 'dates'}
      </Button>
      <FormMessage message={act.message} />
    </div>
  );
}

function Prescription({ job, onDone }: { job: string; onDone: () => void }) {
  const act = useSubmit();
  const [kind, setKind] = useState('debt');
  const [from, setFrom] = useState('');
  const [result, setResult] = useState<{ date: string; years: number; rule: string } | null>(null);
  async function work(k: string, f: string) {
    setResult(
      f
        ? (
            await getJson<{ data: { date: string; years: number; rule: string } }>(
              `key-dates/prescription?kind=${k}&from=${f}`,
            )
          ).data
        : null,
    );
  }
  async function add() {
    if (!result) return;
    if (
      await act.run(() =>
        sendJson('POST', `jobs/${job}/key-dates`, {
          label: 'Claim prescribes',
          kind: 'prescription',
          due_on: result.date,
          remind_days: [90, 30, 7],
        }),
      )
    )
      onDone();
  }
  return (
    <div className="flex flex-wrap items-end gap-2 rounded-lg bg-background p-3 text-sm">
      <label className="flex flex-col gap-1 font-medium">
        Kind of claim
        <select
          value={kind}
          onChange={(e) => {
            setKind(e.target.value);
            void work(e.target.value, from);
          }}
          className={input}
        >
          <option value="debt">Most debts (contract, delict)</option>
          <option value="bill">Bill of exchange</option>
          <option value="state">Debt to the State</option>
          <option value="judgment">Judgment or mortgage bond</option>
        </select>
      </label>
      <label className="flex flex-col gap-1 font-medium">
        Debt due from
        <input
          type="date"
          value={from}
          onChange={(e) => {
            setFrom(e.target.value);
            void work(kind, e.target.value);
          }}
          className={input}
        />
      </label>
      {result ? (
        <p role="status" className="flex-1">
          Prescribes on <strong>{dayLabel(result.date)}</strong> ({result.years} years).{' '}
          <span className="text-text-muted">{result.rule}.</span>
        </p>
      ) : null}
      <Button type="button" onClick={() => void add()} loading={act.busy} disabled={!result}>
        Add with reminders 90, 30 and 7 days before
      </Button>
      <FormMessage message={act.message} />
    </div>
  );
}

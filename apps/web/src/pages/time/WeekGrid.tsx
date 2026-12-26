import { useState } from 'react';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Plus, Send } from 'lucide-react';
import { Button } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import {
  clock,
  dayName,
  hours,
  parseDuration,
  statusWords,
  weekDays,
  weekKey,
  type TimeJob,
  type Week,
  type WeekRow,
} from '../../lib/time';
import { FormMessage } from '../auth/AuthLayout';
import { JobSearch } from './JobSearch';

const tones = {
  neutral: 'bg-slate-100 text-slate-700',
  info: 'bg-sky-100 text-sky-900',
  success: 'bg-emerald-100 text-emerald-900',
  warning: 'bg-amber-100 text-amber-900',
};

/**
 * The weekly grid: a row per job, a cell per day. Type "1:30", "1.5" or "90m"
 * and press Tab or Enter; zero clears. Future days can't be filled.
 */
export function WeekGrid({ week, week_param }: { week: Week; week_param: string | undefined }) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [extra, setExtra] = useState<TimeJob[]>([]);
  const [adding, setAdding] = useState(false);
  const [bad, setBad] = useState<string | null>(null);
  const [general, setGeneral] = useState(false);
  const days = weekDays(week.week_start);
  const key = weekKey(week.company_id, week_param);
  const put = (w: Week) => {
    queryClient.setQueryData(key, w);
    void queryClient.invalidateQueries({ queryKey: ['time-job'] });
  };

  const rows: { job: TimeJob | null; row: WeekRow | null }[] = [
    ...week.rows.map((r) => ({ job: r.job, row: r })),
    ...extra
      .filter((j) => !week.rows.some((r) => r.job?.id === j.id))
      .map((j) => ({ job: j, row: null })),
    ...(general && !week.rows.some((r) => r.job === null) ? [{ job: null, row: null }] : []),
  ];
  const generalShown = rows.some((r) => r.job === null);

  async function save(job: TimeJob | null, date: string, text: string, before: number) {
    const minutes = parseDuration(text);
    const cell = `${job?.reference ?? 'General time'} ${dayName(date, 'long')}`;
    if (minutes === null) {
      setBad(`“${text}” isn’t a time we can read for ${cell}. Try 1:30, 1.5 or 90m.`);
      return false;
    }
    setBad(null);
    if (minutes === before) return true;
    const r = await act.run(() =>
      sendJson<{ data: Week }>('PUT', 'time/week/cell', {
        company_id: week.company_id,
        date,
        job_id: job?.id ?? null,
        minutes,
      }),
    );
    if (r) put(r.data);
    return Boolean(r);
  }

  async function billable(job: TimeJob | null, on: boolean) {
    const r = await act.run(() =>
      sendJson<{ data: Week }>('PUT', 'time/week/billable', {
        company_id: week.company_id,
        week: week.week_start,
        job_id: job?.id ?? null,
        billable: on,
      }),
    );
    if (r) put(r.data);
  }

  async function submit() {
    const r = await act.run(() =>
      sendJson<{ data: Week }>('POST', 'time/week/submit', {
        company_id: week.company_id,
        week: week.week_start,
      }),
    );
    if (r) put(r.data);
  }

  const status = statusWords[week.sheet.status];
  const billableTotal = week.rows.filter((r) => r.billable).reduce((s, r) => s + r.total, 0);

  return (
    <section aria-label="My week" className="flex flex-col gap-3">
      <div
        role="region"
        aria-label="Week"
        tabIndex={0}
        className="overflow-x-auto rounded-xl border border-border bg-surface shadow-sm"
      >
        <table className="w-full min-w-[760px] border-collapse text-sm">
          <caption className="sr-only">
            Hours per job and day for the week of {dayName(week.week_start, 'long')}
          </caption>
          <thead>
            <tr className="border-b border-border text-left text-xs text-text-muted">
              <th scope="col" className="px-4 py-3 font-medium">
                Job
              </th>
              {days.map((d, i) => (
                <th
                  key={d}
                  scope="col"
                  className={`w-20 px-1 py-3 text-center font-medium ${d === week.today ? 'text-brand' : ''} ${i > 4 ? 'bg-background' : ''}`}
                >
                  <span className="block">
                    {new Date(`${d}T00:00:00Z`).toLocaleDateString('en-ZA', {
                      weekday: 'short',
                      timeZone: 'UTC',
                    })}
                  </span>
                  <span className="block text-sm font-semibold">{Number(d.slice(8))}</span>
                </th>
              ))}
              <th scope="col" className="w-20 px-2 py-3 text-right font-medium">
                Total
              </th>
              <th scope="col" className="w-24 px-2 py-3 text-center font-medium">
                Billable
              </th>
            </tr>
          </thead>
          <tbody>
            {rows.map(({ job, row }) => (
              <tr key={job?.id ?? 'general'} className="border-b border-border/60">
                <th scope="row" className="max-w-72 px-4 py-2 text-left font-normal">
                  {job ? (
                    <Link to={`/jobs/${job.id}`} className="block truncate hover:underline">
                      <span className="font-mono text-xs text-text-muted">{job.reference}</span>{' '}
                      {job.title}
                    </Link>
                  ) : (
                    <span className="text-text-muted">General time</span>
                  )}
                  {row?.budget && (row.budget.state === 'amber' || row.budget.state === 'red') ? (
                    <span
                      className={`mt-0.5 inline-block rounded-full px-2 py-0.5 text-[11px] font-semibold ${row.budget.state === 'red' ? 'bg-red-100 text-red-900' : 'bg-amber-100 text-amber-900'}`}
                    >
                      {row.budget.state === 'red'
                        ? 'Over budget: check with your supervisor'
                        : `Close to budget (${row.budget.used_percent ?? 0}%)`}
                    </span>
                  ) : null}
                  {row?.notes.length ? (
                    <span className="block truncate text-xs text-text-muted">
                      {row.notes.join(' · ')}
                    </span>
                  ) : null}
                </th>
                {days.map((d, i) => {
                  const value = row?.days[i] ?? 0;
                  const running = row?.entries.some((e) => e.running && e.worked_on === d) ?? false;
                  const future = d > week.today;
                  return (
                    <td key={d} className={`px-1 py-1 ${i > 4 ? 'bg-background' : ''}`}>
                      <input
                        key={`${d}-${value}`}
                        aria-label={`${job ? job.reference : 'General time'}, ${dayName(d, 'long')}`}
                        defaultValue={clock(value)}
                        inputMode="decimal"
                        disabled={week.locked || future || running}
                        title={
                          running
                            ? 'The timer is running on this'
                            : future
                              ? 'This day hasn’t happened yet'
                              : undefined
                        }
                        onFocus={(e) => e.currentTarget.select()}
                        onKeyDown={(e) => {
                          if (e.key === 'Enter') e.currentTarget.blur();
                          if (e.key === 'Escape') {
                            e.currentTarget.value = clock(value);
                            e.currentTarget.blur();
                          }
                        }}
                        onBlur={(e) => {
                          const el = e.currentTarget;
                          void save(job, d, el.value, value).then((ok) => {
                            if (!ok) el.value = clock(value);
                          });
                        }}
                        className={`h-10 w-full rounded-md border bg-transparent text-center tabular-nums focus:border-brand focus:bg-surface focus:outline-none disabled:cursor-not-allowed disabled:opacity-60 ${running ? 'border-brand text-brand' : 'border-transparent hover:border-border'} ${d === week.today ? 'bg-brand/5' : ''}`}
                      />
                    </td>
                  );
                })}
                <td className="px-2 py-2 text-right font-semibold tabular-nums">
                  {clock(row?.total ?? 0) || '–'}
                </td>
                <td className="px-2 py-2 text-center">
                  {row ? (
                    <button
                      type="button"
                      aria-pressed={row.billable}
                      aria-label={`Billable: ${job ? job.reference : 'General time'}`}
                      disabled={week.locked}
                      onClick={() => void billable(job, !row.billable)}
                      className={`min-h-8 rounded-full px-3 text-xs font-semibold ${row.billable ? 'bg-emerald-100 text-emerald-900' : 'bg-slate-100 text-slate-500'}`}
                    >
                      {row.billable ? 'Billable' : 'Not billed'}
                    </button>
                  ) : null}
                </td>
              </tr>
            ))}
            {rows.length === 0 ? (
              <tr>
                <td colSpan={10} className="px-4 py-6 text-center text-text-muted">
                  No time this week yet. Start the timer above, or add a job and type the hours.
                </td>
              </tr>
            ) : null}
          </tbody>
          <tfoot>
            <tr className="text-sm font-semibold">
              <th scope="row" className="px-4 py-3 text-left">
                Total
                {billableTotal ? (
                  <span className="ml-2 text-xs font-normal text-text-muted">
                    {hours(billableTotal)} billable
                  </span>
                ) : null}
              </th>
              {week.totals.map((m, i) => (
                <td
                  key={days[i]}
                  className={`px-1 py-3 text-center tabular-nums ${i > 4 ? 'bg-background' : ''} ${m > 600 ? 'text-amber-700' : ''}`}
                >
                  {clock(m) || '–'}
                </td>
              ))}
              <td className="px-2 py-3 text-right text-base whitespace-nowrap tabular-nums">
                {hours(week.total)}
              </td>
              <td />
            </tr>
          </tfoot>
        </table>
      </div>
      <p className="text-xs text-text-muted">
        Type 1:30, 1.5 or 90m in a box. Enter or Tab saves, Esc undoes, 0 clears.
      </p>
      {bad ? (
        <p role="alert" className="text-sm text-danger">
          {bad}
        </p>
      ) : null}
      <FormMessage message={act.message} />

      {!week.locked ? (
        <div className="flex flex-wrap items-center gap-2">
          {adding ? (
            <div className="w-full max-w-md">
              <JobSearch
                companyId={week.company_id}
                label="Add a job to the week"
                autoFocus
                onPick={(j) => (j && setExtra((x) => [...x, j]), setAdding(false))}
              />
            </div>
          ) : (
            <Button type="button" variant="secondary" onClick={() => setAdding(true)}>
              <Plus aria-hidden className="h-4 w-4" /> Add a job
            </Button>
          )}
          {!generalShown ? (
            <Button type="button" variant="ghost" onClick={() => setGeneral(true)}>
              <Plus aria-hidden className="h-4 w-4" /> General time
            </Button>
          ) : null}
          {week.suggested.filter((s) => !rows.some((r) => r.job?.id === s.id)).length ? (
            <span className="flex flex-wrap items-center gap-2 text-sm text-text-muted">
              From last week:
              {week.suggested
                .filter((s) => !rows.some((r) => r.job?.id === s.id))
                .map((s) => (
                  <button
                    key={s.id}
                    type="button"
                    onClick={() => setExtra((x) => [...x, s])}
                    className="min-h-8 rounded-full border border-border bg-surface px-3 text-xs hover:border-brand"
                  >
                    + {s.reference} {s.title}
                  </button>
                ))}
            </span>
          ) : null}
        </div>
      ) : null}

      <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm">
        <div className="flex items-center gap-3">
          <span className={`rounded-full px-3 py-1 text-xs font-semibold ${tones[status.tone]}`}>
            {status.label}
          </span>
          <span className="text-sm text-text-muted">
            {week.sheet.status === 'submitted'
              ? 'Locked while it waits. Ask your approver to send it back if something’s wrong.'
              : week.sheet.status === 'approved'
                ? 'Locked. Thanks!'
                : `${hours(week.total)} this week.`}
          </span>
        </div>
        {!week.locked ? (
          <Button
            type="button"
            onClick={() => void submit()}
            loading={act.busy}
            disabled={week.total === 0}
          >
            <Send aria-hidden className="h-4 w-4" /> Send for approval
          </Button>
        ) : null}
      </div>
    </section>
  );
}

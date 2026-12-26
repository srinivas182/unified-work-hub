import { useState } from 'react';
import { Link } from 'react-router';
import { BellRing } from 'lucide-react';
import { Button } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { clock, hours, statusWords, useTeamWeek, weekDays } from '../../lib/time';
import { FormMessage } from '../auth/AuthLayout';

const tones = {
  neutral: 'bg-slate-100 text-slate-700',
  info: 'bg-sky-100 text-sky-900',
  success: 'bg-emerald-100 text-emerald-900',
  warning: 'bg-amber-100 text-amber-900',
};

/** Everyone's hours for the week, where each timesheet is, and a reminder for people who haven't sent. */
export function TeamWeek({ companyId, week }: { companyId: string; week: string | undefined }) {
  const team = useTeamWeek(companyId, week, true);
  const act = useSubmit();
  const [said, setSaid] = useState<string | null>(null);
  const t = team.data;
  if (team.isLoading) return <p className="text-sm text-text-muted">Loading…</p>;
  if (!t) return null;
  const days = weekDays(t.week_start);
  const notSent = t.people.filter((p) => p.status === 'open' || p.status === 'returned');
  const done = t.week_start < t.today && weekDays(t.week_start)[4]! <= t.today;

  async function remind() {
    const r = await act.run(() =>
      sendJson<{ data: { reminded: number } }>('POST', 'time/team/remind', {
        company_id: companyId,
        week: t!.week_start,
        user_ids: notSent.map((p) => p.user.id),
      }),
    );
    if (r)
      setSaid(
        `Reminded ${r.data.reminded} ${r.data.reminded === 1 ? 'person' : 'people'} by email and on their phone.`,
      );
  }

  return (
    <section aria-label="Team week" className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-text-muted">
          {t.people.length - notSent.length} of {t.people.length} sent ·{' '}
          {hours(t.people.reduce((s, p) => s + p.total, 0))} logged,{' '}
          {hours(t.people.reduce((s, p) => s + p.billable, 0))} billable
        </p>
        {notSent.length && done ? (
          <Button
            type="button"
            variant="secondary"
            onClick={() => void remind()}
            loading={act.busy}
          >
            <BellRing aria-hidden className="h-4 w-4" /> Remind the {notSent.length} who haven’t
            sent
          </Button>
        ) : null}
      </div>
      {said ? (
        <p role="status" className="text-sm text-success">
          {said}
        </p>
      ) : null}
      <FormMessage message={act.message} />
      <div
        role="region"
        aria-label="Team week"
        tabIndex={0}
        className="overflow-x-auto rounded-xl border border-border bg-surface shadow-sm"
      >
        <table className="w-full min-w-[760px] border-collapse text-sm">
          <caption className="sr-only">Hours per person and day</caption>
          <thead>
            <tr className="border-b border-border text-left text-xs text-text-muted">
              <th scope="col" className="px-4 py-3 font-medium">
                Person
              </th>
              {days.map((d, i) => (
                <th
                  key={d}
                  scope="col"
                  className={`w-16 px-1 py-3 text-center font-medium ${i > 4 ? 'bg-background' : ''}`}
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
              <th scope="col" className="px-3 py-3 font-medium">
                Timesheet
              </th>
            </tr>
          </thead>
          <tbody>
            {t.people.map((p) => {
              const s = statusWords[p.status];
              return (
                <tr key={p.user.id} className="border-b border-border/60">
                  <th scope="row" className="px-4 py-2.5 text-left font-medium">
                    {p.user.name}
                  </th>
                  {p.days.map((m, i) => (
                    <td
                      key={days[i]}
                      className={`px-1 py-2.5 text-center tabular-nums ${i > 4 ? 'bg-background' : ''} ${m > 600 ? 'font-semibold text-amber-700' : m ? '' : 'text-text-muted'}`}
                    >
                      {clock(m) || '–'}
                    </td>
                  ))}
                  <td className="px-2 py-2.5 text-right font-semibold tabular-nums">
                    {hours(p.total)}
                  </td>
                  <td className="px-3 py-2.5">
                    {p.approval_request_id && p.status === 'submitted' ? (
                      <Link
                        to={`/approvals/${p.approval_request_id}`}
                        className={`rounded-full px-2.5 py-1 text-xs font-semibold underline ${tones[s.tone]}`}
                      >
                        {s.label}
                      </Link>
                    ) : (
                      <span
                        className={`rounded-full px-2.5 py-1 text-xs font-semibold ${tones[s.tone]}`}
                      >
                        {p.total === 0 && p.status === 'open' ? 'Nothing logged' : s.label}
                      </span>
                    )}
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </section>
  );
}

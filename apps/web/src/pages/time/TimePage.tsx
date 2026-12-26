import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link, useSearchParams } from 'react-router';
import { ChevronLeft, ChevronRight, Timer } from 'lucide-react';
import { useMe } from '../../lib/api';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { dayName, shiftWeek, useWeek } from '../../lib/time';
import { TeamWeek } from './TeamWeek';
import { TimerBar } from './TimerBar';
import { WeekGrid } from './WeekGrid';

/** Timesheets (Sprint 24B): the timer, my week as a grid, and the team's week for supervisors. */
export function TimePage() {
  const me = useMe();
  const [params, setParams] = useSearchParams();
  const logIds = companiesWhere(me.data, 'time.entry.log');
  const teamIds = companiesWhere(me.data, 'time.team.view');
  const rateIds = companiesWhere(me.data, 'time.rates.manage');
  const companies = memberCompanies(me.data).filter((c) => logIds.includes(c.id));
  const [companyId, setCompanyId] = useState<string>();
  const company = companyId ?? companies[0]?.id;
  const weekParam = params.get('week') ?? undefined;
  const tab =
    params.get('view') === 'team' && company && teamIds.includes(company) ? 'team' : 'mine';
  const week = useWeek(company, weekParam);
  const w = week.data;
  const go = (next: Record<string, string | null>) => {
    const p = new URLSearchParams(params);
    for (const [k, v] of Object.entries(next)) {
      if (v === null) p.delete(k);
      else p.set(k, v);
    }
    setParams(p, { replace: true });
  };
  const start = w?.week_start;
  const thisWeek = w && w.today >= w.week_start && w.today < shiftWeek(w.week_start, 1);

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Timer aria-hidden className="h-6 w-6 text-brand" /> Timesheet
          </h1>
          <p className="text-sm text-text-muted">
            Time on jobs from the timer or typed in. Send the week when it’s right.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {companies.length > 1 ? (
            <select
              aria-label="Company"
              value={company}
              onChange={(e) => setCompanyId(e.target.value)}
              className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
            >
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
          ) : null}
          {start ? (
            <div className="flex items-center rounded-lg border border-border bg-surface">
              <button
                type="button"
                aria-label="Previous week"
                onClick={() => go({ week: shiftWeek(start, -1) })}
                className="flex h-10 w-10 items-center justify-center"
              >
                <ChevronLeft aria-hidden className="h-4 w-4" />
              </button>
              <span className="min-w-40 px-1 text-center text-sm font-medium">
                Week of {dayName(start, 'long')}
              </span>
              <button
                type="button"
                aria-label="Next week"
                disabled={thisWeek}
                onClick={() => go({ week: shiftWeek(start, 1) })}
                className="flex h-10 w-10 items-center justify-center disabled:opacity-30"
              >
                <ChevronRight aria-hidden className="h-4 w-4" />
              </button>
            </div>
          ) : null}
          {company && rateIds.includes(company) ? (
            <Link to="/time/rates" className="text-sm font-medium text-text-muted underline">
              Rates
            </Link>
          ) : null}
          {!thisWeek && w ? (
            <button
              type="button"
              onClick={() => go({ week: null })}
              className="text-sm font-medium text-brand underline"
            >
              This week
            </button>
          ) : null}
        </div>
      </header>

      <ModuleKpis module="time" companyId={company} />

      {company && teamIds.includes(company) ? (
        <div role="tablist" aria-label="Whose time" className="flex gap-1 border-b border-border">
          {(['mine', 'team'] as const).map((k) => (
            <button
              key={k}
              type="button"
              role="tab"
              aria-selected={tab === k}
              onClick={() => go({ view: k === 'team' ? 'team' : null })}
              className={`-mb-px min-h-11 border-b-2 px-4 text-sm font-medium ${tab === k ? 'border-brand text-brand' : 'border-transparent text-text-muted'}`}
            >
              {k === 'mine' ? 'My week' : 'Team'}
            </button>
          ))}
        </div>
      ) : null}

      {!company ? (
        <p className="text-sm text-text-muted">You can’t log time in any company yet.</p>
      ) : tab === 'team' ? (
        <TeamWeek companyId={company} week={weekParam} />
      ) : week.isLoading || !w ? (
        <p className="text-sm text-text-muted">Loading your week…</p>
      ) : (
        <>
          {thisWeek || w.running ? (
            <TimerBar
              companyId={company}
              running={w.running}
              locked={w.locked && Boolean(thisWeek)}
            />
          ) : null}
          <WeekGrid week={w} week_param={weekParam} />
        </>
      )}
    </div>
  );
}

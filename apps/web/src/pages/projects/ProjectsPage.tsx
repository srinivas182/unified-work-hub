import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link } from 'react-router';
import { GanttChart } from 'lucide-react';
import { EmptyState } from '../../components/ui';
import { useMe } from '../../lib/api';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { shortDate, useProjects } from '../../lib/timeline';
import { stateWords, useCostStates } from '../../lib/costing';

/** Projects (Sprint 24A): every job that holds other jobs, with its span, progress and whether anything is late. */
export function ProjectsPage() {
  const me = useMe();
  const ids = [
    ...new Set([
      ...companiesWhere(me.data, 'work.job.view'),
      ...companiesWhere(me.data, 'work.job.view-own'),
    ]),
  ];
  const companies = memberCompanies(me.data).filter((c) => ids.includes(c.id));
  const [companyId, setCompanyId] = useState<string>();
  const company = companyId ?? companies[0]?.id;
  const projects = useProjects(company);
  const rows = projects.data ?? [];
  const costs = useCostStates(rows.map((p) => p.id)).data ?? {};
  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <GanttChart aria-hidden className="h-6 w-6 text-brand" /> Projects
          </h1>
          <p className="text-sm text-text-muted">
            Plan bigger work on a timeline: jobs that wait for others, the critical path, and what
            slipped.
          </p>
        </div>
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
      </header>
      {company ? <ModuleKpis module="projects" companyId={company} /> : null}
      {projects.isLoading ? (
        <p className="text-sm text-text-muted">Loading…</p>
      ) : rows.length === 0 ? (
        <EmptyState
          title="No projects yet"
          message="Open any job and add jobs to it from its timeline. It becomes a project you can plan by dragging."
          icon={GanttChart}
        />
      ) : (
        <ul className="divide-y divide-border overflow-hidden rounded-lg border border-border bg-surface shadow-sm">
          {rows.map((p) => (
            <li key={p.id}>
              <Link
                to={`/jobs/${p.id}/timeline`}
                className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 hover:bg-background"
              >
                <span className="w-24 font-mono text-sm text-text-muted">{p.reference}</span>
                <span className="min-w-0 flex-1 truncate font-semibold">{p.title}</span>
                <span className="text-sm text-text-muted">
                  {p.starts_at
                    ? `${shortDate(p.starts_at)} – ${shortDate(p.due_at)}`
                    : 'No dates yet'}
                </span>
                <span className="w-40" aria-label={`${p.done} of ${p.jobs} jobs done`}>
                  <span className="block h-1.5 overflow-hidden rounded-full bg-border">
                    <span
                      className="block h-full bg-brand"
                      style={{ width: `${p.jobs ? (p.done / p.jobs) * 100 : 0}%` }}
                    />
                  </span>
                  <span className="text-xs text-text-muted">
                    {p.done} of {p.jobs} done
                  </span>
                </span>
                {costs[p.id] && costs[p.id]!.state !== 'none' ? (
                  <span
                    className={`rounded-full px-2 py-0.5 text-xs font-semibold ${stateWords[costs[p.id]!.state].chip}`}
                  >
                    {stateWords[costs[p.id]!.state].label} · {costs[p.id]!.used_percent ?? 0}%
                  </span>
                ) : null}
                {p.late ? (
                  <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">
                    Something’s late
                  </span>
                ) : null}
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { CheckCircle2, Circle, MessageSquarePlus, Rocket } from 'lucide-react';
import { useMe } from '../lib/api';
import { getJson } from '../lib/jobs';
import { companiesWhere } from '../lib/permissions';
import { useBranding, useCompanies } from '../lib/branding-context';

interface Steps {
  pack: string | null;
  pack_name: string | null;
  started_at: string | null;
  steps: {
    key: string;
    label: string;
    link: string | null;
    done_at: string | null;
    minutes: number | null;
  }[];
  done: number;
  total: number;
  minutes_to_finish: number | null;
}

/**
 * A new company's first steps on Home (Sprint 27C): ticked off from what
 * actually happened, with minutes since setup, and a way to say what was hard.
 * Hidden once everything is done.
 */
export function FirstSteps({ companyId: picked }: { companyId?: string } = {}) {
  const me = useMe();
  const { company: active } = useBranding();
  const companies = useCompanies();
  const allowed = companiesWhere(me.data, 'setup.company.run');
  // The company picked on Home, else the one in the switcher, else the first
  // the person sets up. Several companies → the heading names which one.
  const companyId = [picked, active?.id].find((id) => id && allowed.includes(id)) ?? allowed[0];
  const companyName =
    allowed.length > 1 ? companies.data?.data.find((c) => c.id === companyId)?.name : undefined;
  const steps = useQuery({
    queryKey: ['first-steps', companyId],
    enabled: Boolean(companyId),
    retry: false,
    queryFn: async () =>
      (await getJson<{ data: Steps }>(`setup/first-steps?company_id=${companyId}`)).data,
  });
  const s = steps.data;
  if (!s || s.done === s.total) return null;
  return (
    <section
      aria-label="First steps"
      className="flex flex-col gap-3 rounded-xl border border-brand/30 bg-brand/5 p-4"
    >
      <div className="flex flex-wrap items-center gap-2">
        <Rocket aria-hidden className="h-5 w-5 text-brand" />
        <h2 className="flex-1 font-semibold">
          Your first steps
          {companyName ? <span> for {companyName}</span> : null}
          {s.pack_name ? (
            <span className="font-normal text-text-muted"> · {s.pack_name}</span>
          ) : null}
        </h2>
        <span className="text-sm font-semibold">
          {s.done} of {s.total}
        </span>
      </div>
      <div className="h-2 overflow-hidden rounded-full bg-border/60" aria-hidden>
        <div
          className="h-full rounded-full bg-brand"
          style={{ width: `${(s.done / s.total) * 100}%` }}
        />
      </div>
      <ol className="grid gap-1.5 sm:grid-cols-2">
        {s.steps.map((step) => (
          <li key={step.key} className="flex items-center gap-2 text-sm">
            {step.done_at ? (
              <CheckCircle2 aria-label="Done" className="h-4 w-4 shrink-0 text-success" />
            ) : (
              <Circle aria-label="To do" className="h-4 w-4 shrink-0 text-text-muted" />
            )}
            {step.done_at || !step.link ? (
              <span className={step.done_at ? 'text-text-muted line-through' : ''}>
                {step.label}
              </span>
            ) : (
              <Link to={step.link} className="font-medium underline">
                {step.label}
              </Link>
            )}
            {step.minutes !== null && step.minutes > 0 ? (
              <span className="text-xs text-text-muted">{step.minutes} min</span>
            ) : null}
          </li>
        ))}
      </ol>
      <Link
        to="/ideas?new=issue"
        className="inline-flex items-center gap-1.5 self-start text-sm font-semibold text-brand underline"
      >
        <MessageSquarePlus aria-hidden className="h-4 w-4" /> Something hard or missing? Tell us
      </Link>
    </section>
  );
}

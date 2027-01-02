import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { ChevronRight } from 'lucide-react';
import { getJson } from '../../lib/jobs';
import { AiCreditsCard } from './AiCreditsCard';

interface Row {
  key: string | null;
  name: string;
  credits: number;
  uses: number;
  people?: number;
}
interface Usage {
  month: string;
  scope: 'group' | 'company' | 'department' | 'self';
  level: 'companies' | 'departments' | 'people' | 'purposes';
  total: number;
  rows: Row[];
  path: {
    level: string;
    name: string;
    company_id: string | null;
    department: string | null;
    user_id: string | null;
  }[];
  recent?: { purpose: string; at: string; company: string | null }[];
}
interface Where {
  company_id?: string | null;
  department?: string | null;
  user_id?: string | null;
}

const num = (n: number) => n.toLocaleString('en-ZA');
const thisMonth = () => new Date().toISOString().slice(0, 7);
const lastMonth = () => {
  const d = new Date();
  d.setDate(1);
  d.setMonth(d.getMonth() - 1);
  return d.toISOString().slice(0, 7);
};
const heading: Record<Usage['level'], string> = {
  companies: 'Which company used the most',
  departments: 'Which department used the most',
  people: 'Who used the most',
  purposes: 'What the credits were used for',
};

/**
 * Who used AI credits, and for what (R2, ADR-0168): the group sees every
 * company, then departments, people and what each used credits for; each
 * person sees as far as their role allows, down to their own use.
 */
export function AiCreditsPage() {
  const [month, setMonth] = useState(thisMonth);
  const [where, setWhere] = useState<Where>({});
  const params = new URLSearchParams({ month });
  for (const [k, v] of Object.entries(where)) if (v) params.set(k, v);
  const usage = useQuery({
    queryKey: ['ai-usage', params.toString()],
    queryFn: async () => (await getJson<{ data: Usage }>(`ai-credits/usage?${params}`)).data,
  });
  const u = usage.data;
  const top = Math.max(1, ...(u?.rows.map((r) => r.credits) ?? [1]));

  function open(r: Row) {
    if (!u) return;
    if (u.level === 'companies') setWhere({ company_id: r.key });
    else if (u.level === 'departments') setWhere({ ...where, department: r.key });
    else if (u.level === 'people') setWhere({ ...where, user_id: r.key });
  }
  const canOpen = u ? u.level !== 'purposes' : false;

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-5">
      <header>
        <h1 className="text-2xl font-bold">AI credits</h1>
        <p className="text-sm text-text-muted">
          How many are left, and who used them for what. Only what each use was for is kept, never
          what was asked.
        </p>
      </header>
      <AiCreditsCard />
      <section className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="text-lg font-semibold">{u ? heading[u.level] : 'Use'}</h2>
          <div role="group" aria-label="Month" className="flex gap-1">
            {(
              [
                [thisMonth(), 'This month'],
                [lastMonth(), 'Last month'],
              ] as const
            ).map(([m, label]) => (
              <button
                key={m}
                type="button"
                aria-pressed={month === m}
                onClick={() => setMonth(m)}
                className={`min-h-9 rounded-full border px-3 text-sm ${month === m ? 'border-brand bg-brand/10 font-semibold text-brand' : 'border-border'}`}
              >
                {label}
              </button>
            ))}
          </div>
        </div>
        {u && (u.path.length > 0 || u.scope === 'group') ? (
          <nav aria-label="Where you are" className="flex flex-wrap items-center gap-1 text-sm">
            {u.scope === 'group' ? (
              <button type="button" className="underline" onClick={() => setWhere({})}>
                The whole group
              </button>
            ) : null}
            {u.path.map((p, i) => (
              <span key={`${p.level}-${i}`} className="inline-flex items-center gap-1">
                {u.scope === 'group' || i > 0 ? (
                  <ChevronRight aria-hidden className="h-4 w-4 text-text-muted" />
                ) : null}
                {i === u.path.length - 1 ? (
                  <span className="font-semibold">{p.name}</span>
                ) : (
                  <button
                    type="button"
                    className="underline"
                    onClick={() =>
                      setWhere({
                        company_id: p.company_id,
                        department: p.level === 'company' ? null : p.department,
                        user_id: null,
                      })
                    }
                  >
                    {p.name}
                  </button>
                )}
              </span>
            ))}
          </nav>
        ) : null}
        {usage.isError ? <p className="text-sm">You can’t see this one.</p> : null}
        {u && u.rows.length === 0 ? (
          <p className="text-sm text-text-muted">
            No AI credits used {month === thisMonth() ? 'this month' : 'that month'} yet. Ask My
            Buddy something and it shows up here.
          </p>
        ) : null}
        {u && u.rows.length > 0 ? (
          <>
            <p className="text-sm">
              <strong>{num(u.total)}</strong> credits used in all.
            </p>
            <ul className="flex flex-col divide-y divide-border">
              {u.rows.map((r) => {
                const inner = (
                  <>
                    <span className="flex min-w-0 flex-1 flex-col gap-1">
                      <span className="flex items-center justify-between gap-2">
                        <span className="truncate font-semibold">{r.name}</span>
                        <span className="tabular-nums">{num(r.credits)}</span>
                      </span>
                      <span className="h-2 overflow-hidden rounded-full bg-border">
                        <span
                          className="block h-full bg-brand"
                          style={{ width: `${Math.round((r.credits / top) * 100)}%` }}
                        />
                      </span>
                      <span className="text-xs text-text-muted">
                        {num(r.uses)} {r.uses === 1 ? 'use' : 'uses'}
                        {r.people !== undefined
                          ? ` · ${r.people} ${r.people === 1 ? 'person' : 'people'}`
                          : ''}
                      </span>
                    </span>
                    {canOpen ? (
                      <ChevronRight aria-hidden className="h-4 w-4 text-text-muted" />
                    ) : null}
                  </>
                );
                return (
                  <li key={r.key ?? 'none'}>
                    {canOpen ? (
                      <button
                        type="button"
                        onClick={() => open(r)}
                        className="flex w-full items-center gap-3 py-3 text-left"
                        aria-label={`Open ${r.name}: ${num(r.credits)} credits`}
                      >
                        {inner}
                      </button>
                    ) : (
                      <div className="flex items-center gap-3 py-3">{inner}</div>
                    )}
                  </li>
                );
              })}
            </ul>
          </>
        ) : null}
        {u?.recent && u.recent.length > 0 ? (
          <details className="text-sm">
            <summary className="cursor-pointer font-semibold">Each use ({u.recent.length})</summary>
            <ul className="mt-2 flex flex-col gap-1">
              {u.recent.map((r, i) => (
                <li key={i} className="flex justify-between gap-2">
                  <span>
                    {r.purpose}
                    {r.company ? ` · ${r.company}` : ''}
                  </span>
                  <span className="text-text-muted">
                    {new Date(r.at).toLocaleString('en-ZA', {
                      day: 'numeric',
                      month: 'short',
                      hour: '2-digit',
                      minute: '2-digit',
                    })}
                  </span>
                </li>
              ))}
            </ul>
          </details>
        ) : null}
      </section>
    </div>
  );
}

import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Activity, Flag, Gauge, Save } from 'lucide-react';
import { Button, Card, EmptyState } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

interface Question {
  key: string;
  label: string;
  help: string;
  unit: string;
  max: number;
  measured: string | null;
}

type Values = Record<string, number | string | string[] | null>;

interface CompanyBaseline {
  company_id: string;
  company: string;
  before: { values: Values; taken_at: string } | null;
  measured: { values: Values; taken_at: string }[];
}

interface Page {
  data: CompanyBaseline[];
  questions: Question[];
  tools: string[];
}

const tiles: { key: string; label: string; suffix?: string }[] = [
  { key: 'jobs_open', label: 'Open jobs' },
  { key: 'jobs_overdue', label: 'Overdue' },
  { key: 'jobs_created_7d', label: 'New this week' },
  { key: 'jobs_done_7d', label: 'Finished this week' },
  { key: 'late_percent', label: 'Late', suffix: '%' },
  { key: 'inbox_waiting_over_day', label: 'Messages waiting over a day' },
];

const day = (iso: string) =>
  new Date(iso).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short', year: 'numeric' });

/**
 * Settings → Starting point (Sprint 48B, ADR-0140): how each company works before the pilot,
 * in the owner's own estimates, beside what the app measures. Sprint 50 compares the two.
 */
export function StartingPointPage() {
  const page = useQuery({ queryKey: ['baseline'], queryFn: () => getJson<Page>('setup/baseline') });
  const companies = page.data?.data ?? [];
  const [picked, setPicked] = useState<string>();
  const current = companies.find((c) => c.company_id === picked) ?? companies[0];

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4 p-4">
      <header className="flex flex-col gap-1">
        <h1 className="flex items-center gap-2 text-2xl font-semibold">
          <Flag aria-hidden className="h-6 w-6 text-brand" /> Starting point
        </h1>
        <p className="text-text-muted">
          A few numbers about how each company works today, so after the pilot you can see what
          changed. Your best guesses are fine.
        </p>
      </header>
      {page.isSuccess && companies.length === 0 ? (
        <EmptyState
          icon={Gauge}
          title="Nothing to record here"
          message="Company owners and admins record their company’s starting point."
        />
      ) : null}
      {companies.length > 1 ? (
        <div role="tablist" aria-label="Company" className="flex flex-wrap gap-2">
          {companies.map((c) => (
            <button
              key={c.company_id}
              role="tab"
              type="button"
              aria-selected={current?.company_id === c.company_id}
              onClick={() => setPicked(c.company_id)}
              className={`min-h-10 rounded-full border px-4 text-sm font-medium ${
                current?.company_id === c.company_id
                  ? 'border-brand bg-brand text-white'
                  : 'border-border bg-surface'
              }`}
            >
              {c.company}
              {c.before ? ' ✓' : ''}
            </button>
          ))}
        </div>
      ) : null}
      {current && page.data ? (
        <CompanyPanel
          key={current.company_id}
          c={current}
          questions={page.data.questions}
          tools={page.data.tools}
        />
      ) : null}
    </div>
  );
}

function CompanyPanel({
  c,
  questions,
  tools,
}: {
  c: CompanyBaseline;
  questions: Question[];
  tools: string[];
}) {
  const queryClient = useQueryClient();
  const save = useSubmit();
  const measure = useSubmit();
  const [values, setValues] = useState<Values>(c.before?.values ?? {});
  const [saved, setSaved] = useState(false);
  const edit = (next: Values) => {
    setValues(next);
    setSaved(false);
  };
  const latest = c.measured.at(-1);
  const chosen = (values.tools as string[] | undefined) ?? [];

  async function store() {
    const ok = await save.run(async () => {
      await sendJson('PUT', `setup/baseline/${c.company_id}`, { values });
      return true;
    });
    if (ok) {
      await queryClient.invalidateQueries({ queryKey: ['baseline'] });
      setSaved(true);
    }
  }

  async function now() {
    const ok = await measure.run(async () => {
      await sendJson('POST', `setup/baseline/${c.company_id}/measure`);
      return true;
    });
    if (ok) await queryClient.invalidateQueries({ queryKey: ['baseline'] });
  }

  return (
    <>
      <Card title="Measured by the app">
        <div className="flex flex-col gap-3 text-sm">
          {latest ? (
            <>
              <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                {tiles.map((t) => {
                  const v = latest.values[t.key];
                  return (
                    <div key={t.key} className="rounded-md border border-border p-3">
                      <p className="text-xs text-text-muted">{t.label}</p>
                      <p className="text-2xl font-semibold">
                        {v === null || v === undefined ? '—' : `${String(v)}${t.suffix ?? ''}`}
                      </p>
                    </div>
                  );
                })}
              </div>
              <p className="text-xs text-text-muted">
                Last measured {day(latest.taken_at)} · {c.measured.length}{' '}
                {c.measured.length === 1 ? 'measurement' : 'measurements'} so far
              </p>
              <Compare questions={questions} before={c.before?.values} now={latest.values} />
            </>
          ) : (
            <p className="text-text-muted">
              Nothing measured yet. Measure once at go-live and again each week of the pilot.
            </p>
          )}
          <Button
            variant="secondary"
            className="self-start"
            loading={measure.busy}
            onClick={() => void now()}
          >
            <Activity aria-hidden className="h-4 w-4" /> Measure now
          </Button>
          <FormMessage message={measure.message} />
        </div>
      </Card>

      <Card title={`How ${c.company} works today`}>
        <form
          className="flex flex-col gap-4 text-sm"
          onSubmit={(e) => {
            e.preventDefault();
            void store();
          }}
        >
          <div className="grid gap-3 sm:grid-cols-2">
            {questions.map((q) => (
              <label key={q.key} className="flex flex-col gap-1">
                <span className="font-medium">{q.label}</span>
                <span className="flex items-center gap-2">
                  <input
                    type="number"
                    inputMode="decimal"
                    min={0}
                    max={q.max}
                    step="any"
                    className="min-h-10 w-28 rounded-md border border-border bg-surface px-2"
                    value={
                      values[q.key] === null || values[q.key] === undefined
                        ? ''
                        : String(values[q.key])
                    }
                    onChange={(e) =>
                      edit({
                        ...values,
                        [q.key]: e.target.value === '' ? null : Number(e.target.value),
                      })
                    }
                  />
                  <span className="text-text-muted">{q.unit}</span>
                </span>
                <span className="text-xs text-text-muted">{q.help}</span>
              </label>
            ))}
          </div>
          <fieldset className="flex flex-col gap-2">
            <legend className="font-medium">Where work is tracked today</legend>
            <div className="flex flex-wrap gap-2">
              {tools.map((t) => {
                const on = chosen.includes(t);
                return (
                  <button
                    key={t}
                    type="button"
                    aria-pressed={on}
                    onClick={() =>
                      edit({
                        ...values,
                        tools: on ? chosen.filter((x) => x !== t) : [...chosen, t],
                      })
                    }
                    className={`min-h-10 rounded-full border px-3 ${on ? 'border-brand bg-brand/10 font-semibold text-brand' : 'border-border'}`}
                  >
                    {t}
                  </button>
                );
              })}
            </div>
          </fieldset>
          <label className="flex flex-col gap-1">
            <span className="font-medium">What gets in the way most?</span>
            <textarea
              rows={3}
              maxLength={500}
              className="rounded-md border border-border bg-surface p-2"
              value={(values.pain as string | null | undefined) ?? ''}
              onChange={(e) => edit({ ...values, pain: e.target.value })}
            />
          </label>
          <div className="flex items-center gap-3">
            <Button type="submit" loading={save.busy}>
              <Save aria-hidden className="h-4 w-4" /> Save starting point
            </Button>
            {saved ? (
              <span role="status" className="text-emerald-700 dark:text-emerald-300">
                Saved
              </span>
            ) : null}
            {c.before ? (
              <span className="text-xs text-text-muted">Last saved {day(c.before.taken_at)}</span>
            ) : null}
          </div>
          <FormMessage message={save.message} />
        </form>
      </Card>
    </>
  );
}

/** Your estimate beside what the app measures, for the questions it can measure. */
function Compare({
  questions,
  before,
  now,
}: {
  questions: Question[];
  before?: Values;
  now: Values;
}) {
  const pairs = questions
    .filter(
      (q) =>
        q.measured && typeof before?.[q.key] === 'number' && typeof now[q.measured] === 'number',
    )
    .map((q) => ({ q, a: before![q.key] as number, b: now[q.measured!] as number }));
  if (pairs.length === 0) return null;
  return (
    <section
      aria-label="Before and now"
      className="flex flex-col gap-2 rounded-md bg-slate-50 p-3 dark:bg-slate-900"
    >
      <h3 className="text-xs font-semibold uppercase tracking-wide text-text-muted">
        Your estimate · now
      </h3>
      {pairs.map(({ q, a, b }) => {
        const top = Math.max(a, b, 1);
        return (
          <div key={q.key} className="flex flex-col gap-1">
            <span className="text-xs">{q.label}</span>
            <div className="flex items-center gap-2">
              <div
                className="h-2 rounded-full bg-slate-400"
                style={{ width: `${(a / top) * 60}%` }}
              />
              <span className="text-xs text-text-muted">{a}</span>
            </div>
            <div className="flex items-center gap-2">
              <div className="h-2 rounded-full bg-brand" style={{ width: `${(b / top) * 60}%` }} />
              <span className="text-xs font-semibold">{b}</span>
            </div>
          </div>
        );
      })}
    </section>
  );
}

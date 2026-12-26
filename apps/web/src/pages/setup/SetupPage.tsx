import { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router';
import { Button, Card } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { useSubmit } from '../../lib/forms';
import { fieldTypeLabel } from '../../lib/jobs';
import { roleNames, type SetupPlan, type SetupResult } from '../../lib/setup';
import { FormMessage } from '../auth/AuthLayout';
import { useGettingStarted } from '../../lib/gettingStarted';

const input = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm font-normal';

/**
 * A company sets itself up from a few sentences. We suggest an industry pack;
 * the owner keeps what fits, and nothing changes until they apply it.
 * Workflows start off; routing words go to the group owner to approve.
 */
export function SetupPage() {
  const me = useMe();
  const allowed = companiesWhere(me.data, 'setup.company.run');
  const companies = memberCompanies(me.data).filter((c) => allowed.includes(c.id));
  const [company, setCompany] = useState('');
  const companyId = company || companies[0]?.id || '';
  const [description, setDescription] = useState('');
  const [plan, setPlan] = useState<SetupPlan | null>(null);
  const [results, setResults] = useState<SetupResult[] | null>(null);
  const suggestForm = useSubmit();
  // From sign-up (Sprint 29B): their own words are already here, and the suggestion starts by itself.
  const [params] = useSearchParams();
  const fromSignUp = params.get('from') === 'sign-up';
  const started = useGettingStarted(fromSignUp);
  const signUpWords = started.data?.description ?? '';
  const [prefilledWith, setPrefilledWith] = useState('');
  if (signUpWords !== '' && prefilledWith !== signUpWords) {
    setPrefilledWith(signUpWords);
    setDescription(signUpWords);
  }
  const auto = useQuery({
    queryKey: ['setup-suggest-from-sign-up', signUpWords],
    enabled: signUpWords !== '',
    staleTime: Infinity,
    retry: false,
    queryFn: async () =>
      (
        unwrap(
          await api.POST('/setup/suggest', { body: { description: signUpWords } as never }),
        ) as unknown as { data: SetupPlan }
      ).data,
  });
  const shown = plan ?? auto.data ?? null;

  async function suggest(pack?: string, words: string = description) {
    const r = await suggestForm.run(async () =>
      unwrap(
        await api.POST('/setup/suggest', {
          body: { description: words, ...(pack ? { pack } : {}) } as never,
        }),
      ),
    );
    if (r) {
      setPlan((r as unknown as { data: SetupPlan }).data);
      setResults(null);
    }
  }

  if (results)
    return (
      <Done results={results} companyName={companies.find((c) => c.id === companyId)?.name ?? ''} />
    );

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-4">
      <div>
        <h1 className="text-2xl font-bold">Set up your company</h1>
        <p className="text-sm text-text-muted">
          Tell us about your business in a few sentences. We suggest your words, job forms, starter
          workflows and who to invite. You choose what to keep.
        </p>
      </div>
      <Card title="1. Describe your business">
        <div className="flex flex-col gap-2">
          {companies.length > 1 ? (
            <label className="flex items-center gap-2 text-sm font-semibold">
              Company
              <select
                className={input}
                value={companyId}
                onChange={(e) => setCompany(e.target.value)}
              >
                {companies.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name}
                  </option>
                ))}
              </select>
            </label>
          ) : null}
          <textarea
            aria-label="Describe your business"
            rows={4}
            className={`${input} py-2`}
            value={description}
            onChange={(e) => setDescription(e.target.value)}
            placeholder="We install Wi-Fi and networks for schools and offices in Soweto, fix laptops and printers, and run support contracts with after-hours call-outs."
          />
          <FormMessage message={suggestForm.message ?? suggestForm.fieldErrors.description} />
          <Button
            className="self-start"
            disabled={description.trim().length < 10}
            loading={suggestForm.busy || auto.isFetching}
            onClick={() => void suggest()}
          >
            Suggest a set-up
          </Button>
        </div>
      </Card>
      {shown ? (
        <Review
          key={shown.pack}
          plan={shown}
          companyId={companyId}
          onPick={(k) => void suggest(k)}
          onDone={setResults}
        />
      ) : null}
    </div>
  );
}

function Review({
  plan,
  companyId,
  onPick,
  onDone,
}: {
  plan: SetupPlan;
  companyId: string;
  onPick: (key: string) => void;
  onDone: (r: SetupResult[]) => void;
}) {
  const form = useSubmit();
  const [wording, setWording] = useState(plan.wording !== null);
  const [types, setTypes] = useState(plan.job_types.map((t) => t.key));
  const [flows, setFlows] = useState(plan.workflows.map((w) => w.key));
  const [words, setWords] = useState(plan.routing_words.join(', '));
  const toggle = (list: string[], set: (v: string[]) => void, key: string) =>
    set(list.includes(key) ? list.filter((x) => x !== key) : [...list, key]);

  async function apply() {
    const r = await form.run(async () =>
      unwrap(
        await api.POST('/setup/apply', {
          body: {
            company_id: companyId,
            pack: plan.pack,
            wording,
            job_types: plan.job_types.filter((t) => types.includes(t.key)),
            workflows: flows,
            routing_words: words
              .split(',')
              .map((w) => w.trim())
              .filter(Boolean),
          } as never,
        }),
      ),
    );
    if (r) onDone((r as unknown as { data: SetupResult[] }).data);
  }

  return (
    <>
      <Card title={`2. We suggest: ${plan.name}`}>
        <div className="flex flex-col gap-2 text-sm">
          {plan.description ? <p className="font-medium">{plan.description}</p> : null}
          {plan.not_included ? (
            <p className="rounded-md bg-amber-50 px-2 py-1 text-amber-950">
              Not included: {plan.not_included}
            </p>
          ) : null}
          {plan.checks?.length ? (
            <p className="rounded-md bg-emerald-50 px-2 py-1 text-emerald-950">
              Compliance checks it adds: {plan.checks.join(', ')}. You can change or pause them
              later.
            </p>
          ) : null}
          <p>
            {plan.why}{' '}
            {plan.source === 'ai' ? (
              <span className="text-text-muted">(suggested by Claude)</span>
            ) : null}
          </p>
          <label className="flex flex-wrap items-center gap-2">
            Not right? Choose another:
            <select
              aria-label="Industry pack"
              className={input}
              value={plan.pack}
              onChange={(e) => onPick(e.target.value)}
            >
              {plan.alternatives.map((a) => (
                <option key={a.key} value={a.key}>
                  {a.name}
                </option>
              ))}
            </select>
          </label>
        </div>
      </Card>
      <Card title="3. Keep what fits">
        <div className="flex flex-col gap-4 text-sm">
          {plan.wording ? (
            <label className="flex items-start gap-2">
              <input
                type="checkbox"
                checked={wording}
                onChange={(e) => setWording(e.target.checked)}
              />
              <span>
                <strong>Your words:</strong>{' '}
                {Object.entries(plan.wording)
                  .map(([k, v]) => `${k.split('.')[0]} → ${v}`)
                  .filter((x, i, a) => a.indexOf(x) === i)
                  .join(', ')}
              </span>
            </label>
          ) : null}
          {plan.job_types.length ? (
            <fieldset className="flex flex-col gap-2">
              <legend className="mb-1 font-semibold">Job forms</legend>
              {plan.job_types.map((t) => (
                <label
                  key={t.key}
                  className="flex items-start gap-2 rounded-md border border-border p-2"
                >
                  <input
                    type="checkbox"
                    checked={types.includes(t.key)}
                    onChange={() => toggle(types, setTypes, t.key)}
                  />
                  <span>
                    <strong>{t.name}</strong>
                    {t.statuses === 'quoted' ? ' (with a “Quoted” step)' : ''}
                    <span className="block text-text-muted">
                      {t.fields.length
                        ? t.fields
                            .map(
                              (f) =>
                                `${f.label} (${fieldTypeLabel[f.type].toLowerCase()}${f.required ? ', needed' : ''})`,
                            )
                            .join(' · ')
                        : 'No extra details'}
                    </span>
                  </span>
                </label>
              ))}
            </fieldset>
          ) : null}
          <fieldset className="flex flex-col gap-2">
            <legend className="mb-1 font-semibold">
              Starter workflows (they stay off until you test and switch them on)
            </legend>
            {plan.workflows.map((w) => (
              <label key={w.key} className="flex items-start gap-2">
                <input
                  type="checkbox"
                  checked={flows.includes(w.key)}
                  onChange={() => toggle(flows, setFlows, w.key)}
                />
                <span>
                  <strong>{w.name}</strong>
                  <span className="block text-text-muted">{w.description}</span>
                </span>
              </label>
            ))}
          </fieldset>
          <label className="flex flex-col gap-1">
            <span className="font-semibold">Words customers use when they need you</span>
            <input className={input} value={words} onChange={(e) => setWords(e.target.value)} />
            <span className="text-xs text-text-muted">
              Sent to your group owner to approve, so requests with these words come straight to
              you.
            </span>
          </label>
          <div>
            <span className="font-semibold">People to invite</span>
            <ul className="mt-1 flex flex-col gap-1">
              {plan.roles.map((r) => (
                <li key={r.role}>
                  {roleNames[r.role] ?? r.role}: <span className="text-text-muted">{r.why}</span>
                </li>
              ))}
            </ul>
          </div>
          <FormMessage message={form.message} />
          <Button className="self-start" loading={form.busy} onClick={() => void apply()}>
            Set it up
          </Button>
        </div>
      </Card>
    </>
  );
}

function Done({ results, companyName }: { results: SetupResult[]; companyName: string }) {
  useEffect(() => {
    window.scrollTo?.({ top: 0 });
  }, []);
  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-4">
      <h1 className="text-2xl font-bold">{companyName} is set up</h1>
      <Card title="What we did">
        <ul className="flex flex-col gap-2 text-sm">
          {results.map((r, i) => (
            <li key={i} className="flex items-start gap-2">
              <span aria-hidden className={r.done ? 'text-success' : 'text-warning'}>
                {r.done ? '✓' : '!'}
              </span>
              <span>
                {r.text}{' '}
                {r.link ? (
                  <Link className="underline" to={r.link}>
                    Open
                  </Link>
                ) : null}
              </span>
            </li>
          ))}
        </ul>
      </Card>
      <Card title="Next steps">
        <ol className="flex list-decimal flex-col gap-1 pl-5 text-sm">
          <li>
            <Link className="underline" to="/settings/people">
              Invite your team
            </Link>
          </li>
          <li>
            <Link className="underline" to="/workflows">
              Test a starter workflow and switch it on
            </Link>
          </li>
          <li>
            <Link className="underline" to="/settings/inbox">
              Connect your email or WhatsApp
            </Link>
          </li>
          <li>
            <Link className="underline" to="/jobs">
              Create your first job
            </Link>
          </li>
        </ol>
        <p className="mt-2 text-xs text-text-muted">
          Stuck? Open the guide in the corner: it can show you, or do it for you once you say yes.
        </p>
      </Card>
    </div>
  );
}

import { Building2, Mail, MessageCircle } from 'lucide-react';
import { RuleFlow } from '../../components/RuleFlow';
import { useState, type FormEvent } from 'react';
import { Route as RouteIcon } from 'lucide-react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, EmptyState } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useCompanies } from '../../lib/branding-context';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import {
  pickLabel,
  roleLabel,
  strategyLabel,
  type Pick,
  type RoutingRule,
  type RoutingSettings,
  type Strategy,
} from '../../lib/routing';
import { FormMessage } from '../auth/AuthLayout';

const input = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm font-normal';

type Draft = Omit<RoutingRule, 'id' | 'position'> & { id?: string };

const blank = (companyId: string): Draft => ({
  name: '',
  active: true,
  channels: [],
  mailbox_ids: [],
  words: [],
  targets: [{ company_id: companyId, assign: { strategy: 'workload', role: 'staff' } }],
  pick: 'all',
});

/** How new requests in the group's inbox are sent to companies (group admins). */
export function RoutingPage() {
  const companies = useCompanies();
  const queryClient = useQueryClient();
  const data = useQuery({
    queryKey: ['routing-rules'],
    queryFn: () =>
      getJson<{ data: RoutingRule[]; settings: RoutingSettings; roles: string[] }>('routing/rules'),
  });
  const [editing, setEditing] = useState<Draft | null>(null);
  const names = Object.fromEntries((companies.data?.data ?? []).map((c) => [c.id, c.name]));
  const reload = () => void queryClient.invalidateQueries({ queryKey: ['routing-rules'] });

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4">
      <div>
        <h1 className="text-2xl font-bold">Sending requests to companies</h1>
        <p className="text-sm text-text-muted">
          New emails and WhatsApps in the group’s inbox are checked against these rules, top to
          bottom. A request that fits rules for two companies becomes a linked job in each. One that
          fits nothing waits in “Requests to sort”.
        </p>
      </div>
      {data.data ? <SettingsCard settings={data.data.settings} onSaved={reload} /> : null}
      <TestBox />
      <Card
        title="Rules"
        actions={
          editing ? null : (
            <Button
              variant="secondary"
              onClick={() => setEditing(blank(companies.data?.data[0]?.id ?? ''))}
            >
              Add a rule
            </Button>
          )
        }
      >
        <div className="flex flex-col gap-2">
          {data.data?.data.length === 0 && !editing ? (
            <EmptyState
              icon={RouteIcon}
              title="No rules yet"
              message="Add a rule, for example: “app” or “website” goes to Julocode."
            />
          ) : null}
          {data.data?.data.map((r) =>
            editing?.id === r.id ? (
              <RuleForm
                key={r.id}
                draft={editing}
                onDone={() => {
                  setEditing(null);
                  reload();
                }}
                onCancel={() => setEditing(null)}
              />
            ) : (
              <div
                key={r.id}
                className={`flex flex-wrap items-start justify-between gap-2 rounded-md border border-border p-3 text-sm ${r.active ? '' : 'opacity-60'}`}
              >
                <span className="flex flex-col gap-0.5">
                  <span className="font-semibold">{r.name}</span>
                  <span className="my-1">
                    <RuleFlow
                      label={`${r.words.length ? `Mentions ${r.words.join(' or ')}` : 'Any words'} goes to ${r.targets.map((t) => names[t.company_id] ?? 'Unknown').join(', ')}`}
                      chips={[
                        {
                          tone: 'when',
                          icon:
                            r.channels.length === 1 && r.channels[0] === 'whatsapp'
                              ? MessageCircle
                              : Mail,
                          label: r.words.length
                            ? r.words.map((w) => `“${w}”`).join(' or ')
                            : 'Any words',
                          hint: r.channels.length
                            ? `on ${r.channels.map((c) => (c === 'whatsapp' ? 'WhatsApp' : 'email')).join(' or ')}`
                            : undefined,
                        },
                        ...r.targets.map((t) => ({
                          tone: 'who' as const,
                          icon: Building2,
                          label: names[t.company_id] ?? 'Unknown',
                          hint: `${strategyLabel[t.assign.strategy].toLowerCase()}${t.assign.skill ? `: ${t.assign.skill}` : ''}`,
                        })),
                        ...(r.targets.length > 1
                          ? [{ tone: 'then' as const, label: pickLabel[r.pick] }]
                          : []),
                      ]}
                    />
                  </span>
                </span>
                <Button variant="ghost" onClick={() => setEditing({ ...r })}>
                  Change
                </Button>
              </div>
            ),
          )}
          {editing && !editing.id ? (
            <RuleForm
              draft={editing}
              onDone={() => {
                setEditing(null);
                reload();
              }}
              onCancel={() => setEditing(null)}
            />
          ) : null}
        </div>
      </Card>
      <SkillsCard />
    </div>
  );
}

function SettingsCard({ settings, onSaved }: { settings: RoutingSettings; onSaved: () => void }) {
  const form = useSubmit();
  const [s, setS] = useState(settings);
  async function save() {
    if (
      await form.run(async () => unwrap(await api.PUT('/routing/settings', { body: s as never })))
    )
      onSaved();
  }
  return (
    <Card title="How it works">
      <div className="flex flex-col gap-2 text-sm">
        <label className="flex items-center gap-2">
          <input
            type="checkbox"
            checked={s.auto_route}
            onChange={(e) => setS({ ...s, auto_route: e.target.checked })}
          />
          Send requests automatically when a rule fits (off: everything waits to be sorted, with the
          rules’ suggestion)
        </label>
        <label className="flex items-center gap-2">
          <input
            type="checkbox"
            checked={s.known_clients_first}
            onChange={(e) => setS({ ...s, known_clients_first: e.target.checked })}
          />
          When no rule fits, send known clients to the company that usually serves them
        </label>
        <label className="flex flex-wrap items-center gap-2">
          Requests waiting to be sorted are escalated to the group owner after
          <input
            type="number"
            min={5}
            max={2880}
            className={`${input} w-24`}
            value={s.triage_minutes}
            onChange={(e) => setS({ ...s, triage_minutes: Number(e.target.value) })}
          />
          working minutes
        </label>
        <FormMessage message={form.message ?? form.fieldErrors.triage_minutes} />
        <Button
          className="self-start"
          variant="secondary"
          loading={form.busy}
          onClick={() => void save()}
        >
          Save
        </Button>
      </div>
    </Card>
  );
}

function TestBox() {
  const companies = useCompanies();
  const form = useSubmit();
  const [text, setText] = useState('');
  const [result, setResult] = useState<{
    outcome: string;
    reason: string;
    companies: string[];
  } | null>(null);
  const names = Object.fromEntries((companies.data?.data ?? []).map((c) => [c.id, c.name]));
  async function run() {
    const r = await form.run(async () =>
      unwrap(await api.POST('/routing/test', { body: { text } as never })),
    );
    if (r)
      setResult(
        (r as unknown as { data: { outcome: string; reason: string; companies: string[] } }).data,
      );
  }
  return (
    <Card title="Try a message">
      <div className="flex flex-col gap-2 text-sm">
        <textarea
          aria-label="Message to try"
          rows={2}
          className={`${input} py-2`}
          value={text}
          onChange={(e) => setText(e.target.value)}
          placeholder="We need a new app and Wi-Fi in the hall"
        />
        <Button
          className="self-start"
          variant="secondary"
          disabled={!text.trim()}
          loading={form.busy}
          onClick={() => void run()}
        >
          Where would it go?
        </Button>
        {result ? (
          <p role="status" className="rounded-md bg-slate-50 p-2">
            <strong>
              {result.outcome === 'triage'
                ? result.companies.length
                  ? `Waits to be sorted (suggested: ${result.companies.map((c) => names[c]).join(', ')})`
                  : 'Waits to be sorted'
                : result.outcome === 'split'
                  ? `Split: a linked job at ${result.companies.map((c) => names[c]).join(' and ')}`
                  : `Goes to ${names[result.companies[0] ?? ''] ?? ''}`}
            </strong>
            <br />
            <span className="text-text-muted">{result.reason}</span>
          </p>
        ) : null}
      </div>
    </Card>
  );
}

function RuleForm({
  draft,
  onDone,
  onCancel,
}: {
  draft: Draft;
  onDone: () => void;
  onCancel: () => void;
}) {
  const companies = useCompanies();
  const form = useSubmit();
  const [d, setD] = useState<Draft>(draft);
  const [words, setWords] = useState(draft.words.join(', '));
  const setTarget = (
    i: number,
    patch: { company_id?: string; strategy?: Strategy; role?: string | null; skill?: string },
  ) =>
    setD({
      ...d,
      targets: d.targets.map((x, j) =>
        j !== i
          ? x
          : {
              company_id: patch.company_id ?? x.company_id,
              assign: {
                strategy: patch.strategy ?? x.assign.strategy,
                role: 'role' in patch ? patch.role : x.assign.role,
                skill: 'skill' in patch ? patch.skill : x.assign.skill,
              },
            },
      ),
    });

  async function save(e: FormEvent) {
    e.preventDefault();
    const body = {
      ...d,
      words: words
        .split(',')
        .map((w) => w.trim())
        .filter(Boolean),
    };
    const ok = await form.run(async () =>
      d.id
        ? unwrap(
            await api.PUT('/routing/rules/{rule}', {
              params: { path: { rule: d.id } },
              body: body as never,
            }),
          )
        : unwrap(await api.POST('/routing/rules', { body: body as never })),
    );
    if (ok) onDone();
  }

  async function remove() {
    if (
      d.id &&
      (await form.run(async () =>
        unwrap(
          await api.DELETE('/routing/rules/{rule}', { params: { path: { rule: d.id ?? '' } } }),
        ),
      )) !== undefined
    )
      onDone();
  }

  return (
    <form
      onSubmit={(e) => void save(e)}
      className="flex flex-col gap-3 rounded-md border border-brand p-3 text-sm"
      noValidate
    >
      <label className="flex flex-col gap-1 font-semibold">
        Name
        <input
          className={input}
          value={d.name}
          onChange={(e) => setD({ ...d, name: e.target.value })}
          placeholder="Apps and websites"
        />
      </label>
      <label className="flex flex-col gap-1 font-semibold">
        When the email or WhatsApp mentions any of
        <input
          className={input}
          value={words}
          onChange={(e) => setWords(e.target.value)}
          placeholder="app, website, mobile"
        />
        <span className="text-xs font-normal text-text-muted">
          Separate with commas. Whole words only, any capitals. Add spellings people use (wifi,
          wi-fi).
        </span>
      </label>
      <fieldset className="flex gap-3">
        <legend className="mb-1 font-semibold">Only on (optional)</legend>
        {(['email', 'whatsapp'] as const).map((c) => (
          <label key={c} className="flex items-center gap-1">
            <input
              type="checkbox"
              checked={d.channels.includes(c)}
              onChange={(e) =>
                setD({
                  ...d,
                  channels: e.target.checked
                    ? [...d.channels, c]
                    : d.channels.filter((x) => x !== c),
                })
              }
            />
            {c === 'whatsapp' ? 'WhatsApp' : 'Email'}
          </label>
        ))}
      </fieldset>
      <div className="flex flex-col gap-2">
        <span className="font-semibold">Send it to</span>
        {d.targets.map((t, i) => (
          <div
            key={i}
            className="grid gap-2 rounded-md bg-slate-50 p-2 sm:grid-cols-[1fr_1fr_1fr_auto]"
          >
            <select
              aria-label="Company"
              className={input}
              value={t.company_id}
              onChange={(e) => setTarget(i, { company_id: e.target.value })}
            >
              {companies.data?.data.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
            <select
              aria-label="Who gets it"
              className={input}
              value={t.assign.strategy}
              onChange={(e) => setTarget(i, { strategy: e.target.value as Strategy })}
            >
              {Object.entries(strategyLabel).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
            {t.assign.strategy === 'skill' ? (
              <input
                aria-label="Skill"
                className={input}
                value={t.assign.skill ?? ''}
                onChange={(e) => setTarget(i, { skill: e.target.value })}
                placeholder="Skill, e.g. cctv"
              />
            ) : t.assign.strategy !== 'none' ? (
              <select
                aria-label="Among"
                className={input}
                value={t.assign.role ?? ''}
                onChange={(e) => setTarget(i, { role: e.target.value || null })}
              >
                <option value="">Anyone in the company</option>
                {Object.entries(roleLabel).map(([k, v]) => (
                  <option key={k} value={k}>
                    {v}
                  </option>
                ))}
              </select>
            ) : (
              <span />
            )}
            <button
              type="button"
              className="text-sm underline"
              disabled={d.targets.length === 1}
              onClick={() => setD({ ...d, targets: d.targets.filter((_, j) => j !== i) })}
            >
              Remove
            </button>
          </div>
        ))}
        <button
          type="button"
          className="self-start text-sm underline"
          onClick={() =>
            setD({
              ...d,
              targets: [
                ...d.targets,
                {
                  company_id:
                    companies.data?.data.find((c) => !d.targets.some((t) => t.company_id === c.id))
                      ?.id ?? '',
                  assign: { strategy: 'workload', role: 'staff' },
                },
              ],
            })
          }
        >
          Add another company
        </button>
        {d.targets.length > 1 ? (
          <label className="flex flex-col gap-1 font-semibold">
            With more than one company
            <select
              className={input}
              value={d.pick}
              onChange={(e) => setD({ ...d, pick: e.target.value as Pick })}
            >
              {Object.entries(pickLabel).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
          </label>
        ) : null}
      </div>
      <label className="flex items-center gap-2">
        <input
          type="checkbox"
          checked={d.active}
          onChange={(e) => setD({ ...d, active: e.target.checked })}
        />{' '}
        Rule is on
      </label>
      <FormMessage
        message={
          form.message ??
          form.fieldErrors.words ??
          form.fieldErrors.targets ??
          form.fieldErrors.name ??
          Object.values(form.fieldErrors)[0]
        }
      />
      <div className="flex gap-2">
        <Button type="submit" loading={form.busy}>
          Save rule
        </Button>
        <Button type="button" variant="ghost" onClick={onCancel}>
          Cancel
        </Button>
        {d.id ? (
          <Button type="button" variant="ghost" onClick={() => void remove()}>
            Remove rule
          </Button>
        ) : null}
      </div>
    </form>
  );
}

function SkillsCard() {
  const companies = useCompanies();
  const [company, setCompany] = useState('');
  const companyId = company || companies.data?.data[0]?.id || '';
  const people = useQuery({
    queryKey: ['skills', companyId],
    queryFn: async () =>
      (
        await getJson<{ data: { id: string; name: string; skills: string[] }[] }>(
          `companies/${companyId}/skills`,
        )
      ).data,
    enabled: !!companyId,
    retry: false,
  });
  return (
    <Card title="People’s skills">
      <div className="flex flex-col gap-2 text-sm">
        <p className="text-text-muted">
          Used by rules that give work to “someone with a skill”. If nobody has it, the least busy
          person gets the job.
        </p>
        <select
          aria-label="Company"
          className={`${input} self-start`}
          value={companyId}
          onChange={(e) => setCompany(e.target.value)}
        >
          {companies.data?.data.map((c) => (
            <option key={c.id} value={c.id}>
              {c.name}
            </option>
          ))}
        </select>
        {people.data?.map((p) => (
          <SkillRow key={`${companyId}-${p.id}`} companyId={companyId} person={p} />
        ))}
      </div>
    </Card>
  );
}

function SkillRow({
  companyId,
  person,
}: {
  companyId: string;
  person: { id: string; name: string; skills: string[] };
}) {
  const form = useSubmit();
  const [value, setValue] = useState(person.skills.join(', '));
  async function save() {
    await form.run(async () =>
      unwrap(
        await api.PUT('/companies/{company}/skills/{user}', {
          params: { path: { company: companyId, user: person.id } },
          body: {
            skills: value
              .split(',')
              .map((s) => s.trim())
              .filter(Boolean),
          } as never,
        }),
      ),
    );
  }
  return (
    <div className="grid items-center gap-2 sm:grid-cols-[180px_1fr]">
      <span>{person.name}</span>
      <input
        aria-label={`Skills for ${person.name}`}
        className={input}
        value={value}
        onChange={(e) => setValue(e.target.value)}
        onBlur={() => void save()}
        placeholder="cctv, fibre, networking"
      />
    </div>
  );
}

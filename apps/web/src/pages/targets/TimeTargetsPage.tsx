import { CheckCircle2, Flag, Hand, Siren } from 'lucide-react';
import { RuleFlow } from '../../components/RuleFlow';
import { useState, type FormEvent } from 'react';
import { Timer as TimerIcon } from 'lucide-react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, EmptyState, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { hoursText, roleLabel, whoText } from '../../lib/approvals';
import { useCompanies } from '../../lib/branding-context';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { weekdays, type TargetRule, type WorkingHours } from '../../lib/targets';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';
import { Loading } from '../../components/PageState';

const priorities = {
  '': 'Any priority',
  urgent: 'Urgent',
  high: 'High',
  normal: 'Normal',
  low: 'Low',
} as const;

/** Working hours, time targets and who hears about late work. Never called an "SLA" here. */
export function TimeTargetsPage() {
  const queryClient = useQueryClient();
  const companies = useCompanies();
  const [editing, setEditing] = useState<TargetRule | 'new' | null>(null);
  const rules = useQuery({
    queryKey: ['target-rules'],
    queryFn: () => getJson<{ data: TargetRule[]; can_manage_group: boolean }>('time-targets/rules'),
  });
  const companyName = (id: string | null) =>
    id === null
      ? 'Whole group'
      : (companies.data?.data.find((c) => c.id === id)?.name ?? 'Company');

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-4">
      <h1 className="text-2xl font-bold">Time targets</h1>
      <p className="text-sm text-text-muted">
        Time targets count working hours only: evenings, weekends, South African public holidays and
        your closed days don’t count. Clocks pause while a job waits for the client.
      </p>
      <HoursCard canGroup={rules.data?.can_manage_group ?? false} />
      <Card
        title="Time targets"
        actions={
          editing === null ? (
            <Button onClick={() => setEditing('new')}>Add a time target</Button>
          ) : null
        }
      >
        {editing !== null ? (
          <RuleEditor
            rule={editing === 'new' ? null : editing}
            canGroup={rules.data?.can_manage_group ?? false}
            onDone={() => {
              setEditing(null);
              void queryClient.invalidateQueries({ queryKey: ['target-rules'] });
            }}
          />
        ) : null}
        {rules.isLoading ? <Loading /> : null}
        {rules.data?.data.length === 0 && editing === null ? (
          <EmptyState
            icon={TimerIcon}
            title="No time targets yet"
            message="Add one, for example: urgent jobs finished within 4 working hours."
          />
        ) : null}
        <ul className="flex flex-col gap-2">
          {rules.data?.data.map((r) => (
            <li
              key={r.id}
              className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border p-3 text-sm"
            >
              <span className="flex flex-col">
                <span className="font-semibold">{r.name}</span>
                <span className="my-1">
                  <RuleFlow
                    label={`${priorities[r.priority ?? '']}${r.job_type ? ` ${r.job_type}` : ''} jobs: finished within ${hoursText(r.resolve_minutes)}`}
                    chips={[
                      {
                        tone: 'when',
                        icon: Flag,
                        label:
                          `${priorities[r.priority ?? '']}${r.job_type ? ` ${r.job_type}` : ''} jobs`.trim(),
                      },
                      ...(r.respond_minutes
                        ? [
                            {
                              tone: 'who' as const,
                              icon: Hand,
                              label: 'Picked up',
                              hint: `within ${hoursText(r.respond_minutes)}`,
                            },
                          ]
                        : []),
                      {
                        tone: 'then',
                        icon: CheckCircle2,
                        label: 'Finished',
                        hint: `within ${hoursText(r.resolve_minutes)}`,
                      },
                      ...r.escalation.map((e) => ({
                        tone: 'warn' as const,
                        icon: Siren,
                        label: e.to.map(whoText).join(' and '),
                        hint:
                          e.after_minutes === 0
                            ? 'if late'
                            : `${hoursText(e.after_minutes)} after it’s late`,
                      })),
                    ]}
                  />
                </span>
                <span className="text-xs text-text-muted">
                  {companyName(r.company_id)} · reminder at {r.remind_at}%, warning at {r.warn_at}%
                  of the time
                </span>
              </span>
              <Button variant="secondary" onClick={() => setEditing(r)}>
                Change
              </Button>
            </li>
          ))}
        </ul>
      </Card>
      <HolidaysCard />
    </div>
  );
}

function HoursCard({ canGroup }: { canGroup: boolean }) {
  const companies = useCompanies();
  const form = useSubmit();
  const [chosen, setCompanyId] = useState<string | null>(null);
  const companyId = chosen ?? (canGroup ? '' : (companies.data?.data[0]?.id ?? ''));
  const key = companyId || 'group';
  const hours = useQuery({
    queryKey: ['target-hours', key],
    queryFn: async () =>
      (
        await getJson<{ data: WorkingHours }>(
          `time-targets/hours${companyId ? `?company_id=${companyId}` : ''}`,
        )
      ).data,
    enabled: canGroup || companyId !== '',
  });
  // Unsaved changes per company; otherwise what's saved.
  const [edits, setEdits] = useState<Record<string, WorkingHours['week']>>({});
  const week = edits[key] ?? hours.data?.week ?? null;
  const setWeek = (w: WorkingHours['week']) => setEdits((all) => ({ ...all, [key]: w }));

  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    await form.run(async () =>
      unwrap(
        await api.PUT('/time-targets/hours', {
          body: {
            company_id: companyId || null,
            week,
            public_holidays: data.get('public_holidays') === 'on',
            closed_days: String(data.get('closed_days') ?? '')
              .split(/[\s,]+/)
              .filter(Boolean),
          } as never,
        }),
      ),
    );
    setEdits((all) => {
      const { [key]: _saved, ...rest } = all;
      return rest;
    });
    void hours.refetch();
  }

  return (
    <Card title="Working hours">
      <div className="mb-3 flex flex-col gap-1.5">
        <label htmlFor="hours-company" className="text-sm font-semibold">
          For
        </label>
        <select
          id="hours-company"
          value={companyId}
          onChange={(e) => setCompanyId(e.target.value)}
          className="min-h-11 rounded-md border border-border bg-surface px-3"
        >
          {canGroup ? <option value="">The whole group (default)</option> : null}
          {companies.data?.data.map((c) => (
            <option key={c.id} value={c.id}>
              {c.name}
            </option>
          ))}
        </select>
        {hours.data?.inherited && companyId ? (
          <p className="text-xs text-text-muted">
            Using the group’s hours. Save to give this company its own.
          </p>
        ) : null}
      </div>
      {week ? (
        <form onSubmit={(e) => void save(e)} className="flex flex-col gap-2 text-sm">
          {weekdays.map((name, i) => {
            const d = String(i + 1);
            const slot = week[d]?.[0];
            return (
              <div key={d} className="flex flex-wrap items-center gap-2">
                <label className="flex w-36 items-center gap-2">
                  <input
                    type="checkbox"
                    checked={!!slot}
                    onChange={(e) =>
                      setWeek({ ...week, [d]: e.target.checked ? [['08:00', '17:00']] : [] })
                    }
                  />
                  {name}
                </label>
                {slot ? (
                  <>
                    <input
                      aria-label={`${name} opens`}
                      type="time"
                      value={slot[0]}
                      onChange={(e) => setWeek({ ...week, [d]: [[e.target.value, slot[1]]] })}
                      className="min-h-11 rounded-md border border-border bg-surface px-2"
                    />
                    <span>to</span>
                    <input
                      aria-label={`${name} closes`}
                      type="time"
                      value={slot[1]}
                      onChange={(e) => setWeek({ ...week, [d]: [[slot[0], e.target.value]] })}
                      className="min-h-11 rounded-md border border-border bg-surface px-2"
                    />
                  </>
                ) : (
                  <span className="text-text-muted">Closed</span>
                )}
              </div>
            );
          })}
          <label className="mt-2 flex items-center gap-2">
            <input
              type="checkbox"
              name="public_holidays"
              defaultChecked={hours.data?.public_holidays ?? true}
              key={key}
            />{' '}
            Closed on South African public holidays
          </label>
          <Field
            label="Other closed days"
            name="closed_days"
            key={`cd-${key}`}
            defaultValue={(hours.data?.closed_days ?? []).join(', ')}
            placeholder="2027-12-24, 2027-12-31"
            hint="For example the December shutdown. Dates as YYYY-MM-DD."
          />
          <FormMessage message={form.message} />
          <Button type="submit" className="self-start" loading={form.busy}>
            Save working hours
          </Button>
        </form>
      ) : null}
    </Card>
  );
}

function RuleEditor({
  rule,
  canGroup,
  onDone,
}: {
  rule: TargetRule | null;
  canGroup: boolean;
  onDone: () => void;
}) {
  const companies = useCompanies();
  const form = useSubmit();

  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const d = new FormData(e.currentTarget);
    const hours = (name: string) =>
      String(d.get(name) ?? '') === '' ? null : Math.round(Number(d.get(name)) * 60);
    const body = {
      company_id: rule ? rule.company_id : String(d.get('company_id')) || null,
      name: String(d.get('name')),
      priority: String(d.get('priority')) || null,
      respond_minutes: hours('respond'),
      resolve_minutes: hours('resolve'),
      pause_statuses: d.get('pause') === 'on' ? ['waiting'] : [],
      remind_at: Number(d.get('remind_at')),
      warn_at: Number(d.get('warn_at')),
      escalation: [
        { after_minutes: 0, to: [{ kind: 'owner' }, { kind: 'role', role: 'supervisor' }] },
        {
          after_minutes: hours('second_after') ?? 120,
          to: [{ kind: 'role', role: String(d.get('second_role')) }],
        },
        { after_minutes: hours('third_after') ?? 540, to: [{ kind: 'role', role: 'group_owner' }] },
      ],
      active: d.get('active') === 'on',
    };
    const ok = await form.run(async () =>
      rule
        ? unwrap(
            await api.PUT('/time-targets/rules/{rule}', {
              params: { path: { rule: rule.id } },
              body: body as never,
            }),
          )
        : unwrap(await api.POST('/time-targets/rules', { body: body as never })),
    );
    if (ok) onDone();
  }

  async function remove() {
    if (!rule) return;
    if (
      !(await confirmAction(
        `Delete the time target “${rule.name}”? Jobs that already have its targets keep them; new jobs won’t get them.`,
      ))
    )
      return;
    const ok = await form.run(async () => {
      const r = await api.DELETE('/time-targets/rules/{rule}', {
        params: { path: { rule: rule.id } },
      });
      if (!r.response.ok) unwrap(r);
      return true;
    });
    if (ok) onDone();
  }

  const h = (m: number | null | undefined) => (m == null ? '' : String(m / 60));
  return (
    <form
      onSubmit={(e) => void save(e)}
      className="mb-4 flex flex-col gap-3 rounded-md border border-border p-3"
    >
      <Field
        label="Name"
        name="name"
        required
        defaultValue={rule?.name ?? ''}
        placeholder="Urgent jobs"
      />
      {!rule ? (
        <div className="flex flex-col gap-1.5">
          <label htmlFor="t-company" className="text-sm font-semibold">
            Applies to
          </label>
          <select
            id="t-company"
            name="company_id"
            className="min-h-11 rounded-md border border-border bg-surface px-3"
          >
            {canGroup ? <option value="">Every company in the group</option> : null}
            {companies.data?.data.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </div>
      ) : null}
      <div className="grid gap-3 sm:grid-cols-3">
        <div className="flex flex-col gap-1.5">
          <label htmlFor="t-priority" className="text-sm font-semibold">
            Jobs with
          </label>
          <select
            id="t-priority"
            name="priority"
            defaultValue={rule?.priority ?? ''}
            className="min-h-11 rounded-md border border-border bg-surface px-3"
          >
            {Object.entries(priorities).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </select>
        </div>
        <Field
          label="Pick up within (hours)"
          name="respond"
          type="number"
          step="0.25"
          min="0.25"
          defaultValue={h(rule?.respond_minutes)}
          hint="Optional"
        />
        <Field
          label="Finish within (hours)"
          name="resolve"
          type="number"
          step="0.25"
          min="0.25"
          required
          defaultValue={h(rule?.resolve_minutes)}
        />
      </div>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field
          label="Reminder to the owner at (%)"
          name="remind_at"
          type="number"
          min="10"
          max="95"
          defaultValue={String(rule?.remind_at ?? 50)}
        />
        <Field
          label="Warning to owner and supervisor at (%)"
          name="warn_at"
          type="number"
          min="20"
          max="99"
          defaultValue={String(rule?.warn_at ?? 75)}
        />
      </div>
      <fieldset className="flex flex-col gap-2 text-sm">
        <legend className="font-semibold">If it’s late</legend>
        <p>1. Right away: the owner and supervisors, with a summary.</p>
        <div className="flex flex-wrap items-end gap-2">
          <span>2. After</span>
          <Field
            label="hours late"
            name="second_after"
            type="number"
            step="0.5"
            min="0.5"
            defaultValue={h(rule?.escalation[1]?.after_minutes ?? 120)}
          />
          <div className="flex flex-col gap-1.5">
            <label htmlFor="t-second" className="font-semibold">
              tell
            </label>
            <select
              id="t-second"
              name="second_role"
              defaultValue={rule?.escalation[1]?.to[0]?.role ?? 'company_owner'}
              className="min-h-11 rounded-md border border-border bg-surface px-3"
            >
              {Object.entries(roleLabel).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
          </div>
        </div>
        <div className="flex flex-wrap items-end gap-2">
          <span>3. After</span>
          <Field
            label="hours late"
            name="third_after"
            type="number"
            step="0.5"
            min="1"
            defaultValue={h(rule?.escalation[2]?.after_minutes ?? 540)}
          />
          <span>tell the group owner.</span>
        </div>
      </fieldset>
      <label className="flex items-center gap-2 text-sm">
        <input
          type="checkbox"
          name="pause"
          defaultChecked={rule ? rule.pause_statuses.includes('waiting') : true}
        />{' '}
        Pause the clock while the job is “Waiting”
      </label>
      <label className="flex items-center gap-2 text-sm">
        <input type="checkbox" name="active" defaultChecked={rule?.active ?? true} /> On
      </label>
      <FormMessage message={form.message} />
      <div className="flex flex-wrap gap-2">
        <Button type="submit" loading={form.busy}>
          Save time target
        </Button>
        <Button type="button" variant="ghost" onClick={onDone}>
          Cancel
        </Button>
        {rule ? (
          <Button type="button" variant="danger" onClick={() => void remove()}>
            Delete
          </Button>
        ) : null}
      </div>
    </form>
  );
}

function HolidaysCard() {
  const [year] = useState(() => new Date().getFullYear());
  const list = useQuery({
    queryKey: ['holidays', year],
    queryFn: async () =>
      (
        await getJson<{ data: { date: string; name: string }[] }>(
          `time-targets/holidays?year=${year}`,
        )
      ).data,
  });
  return (
    <Card title={`Public holidays ${year}`}>
      <ul className="grid gap-1 text-sm sm:grid-cols-2">
        {list.data?.map((h) => (
          <li key={h.date}>
            <span className="inline-block w-28 text-text-muted">
              {new Date(`${h.date}T12:00:00`).toLocaleDateString('en-ZA', {
                weekday: 'short',
                day: 'numeric',
                month: 'short',
              })}
            </span>
            {h.name}
          </li>
        ))}
      </ul>
    </Card>
  );
}

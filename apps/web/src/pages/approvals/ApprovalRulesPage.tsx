import { BadgeCheck, Receipt, UserCheck } from 'lucide-react';
import { RuleFlow } from '../../components/RuleFlow';
import { useState, type FormEvent } from 'react';
import { ShieldCheck as ShieldCheckIcon } from 'lucide-react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, EmptyState, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import {
  formatMoney,
  hoursText,
  roleLabel,
  subjectLabel,
  toMinor,
  whoText,
  type ApprovalRule,
  type RuleStep,
  type SubjectType,
} from '../../lib/approvals';
import { useCompanies } from '../../lib/branding-context';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';
import { Loading } from '../../components/PageState';

const newStep = (name: string, role: string): RuleStep => ({
  name,
  approvers: [{ kind: 'role', role }],
  mode: 'any',
  remind_after_minutes: 240,
  escalate_after_minutes: 960,
  escalate_to: [{ kind: 'role', role: 'group_owner' }],
});

function ruleSummary(r: ApprovalRule): string {
  const what = r.subject_type ? subjectLabel[r.subject_type].toLowerCase() + 's' : 'anything';
  const from = r.min_amount !== null ? ` from ${formatMoney(r.min_amount, r.currency)}` : '';
  const chain = r.steps
    .map((s) => s.approvers.map(whoText).join(s.mode === 'all' ? ' and ' : ' or '))
    .join(', then ');
  return `${what[0]?.toUpperCase()}${what.slice(1)}${from}: ${chain}.`;
}

/** Who approves what: per company or for the whole group, with a "try it" preview. */
export function ApprovalRulesPage() {
  const queryClient = useQueryClient();
  const companies = useCompanies();
  const [editing, setEditing] = useState<ApprovalRule | 'new' | null>(null);
  const rules = useQuery({
    queryKey: ['approval-rules'],
    queryFn: () => getJson<{ data: ApprovalRule[]; can_manage_group: boolean }>('approval-rules'),
  });
  const companyName = (id: string | null) =>
    id === null
      ? 'Whole group'
      : (companies.data?.data.find((c) => c.id === id)?.name ?? 'Company');
  const done = () => {
    setEditing(null);
    void queryClient.invalidateQueries({ queryKey: ['approval-rules'] });
  };

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-2xl font-bold">Who approves what</h1>
        {editing === null ? <Button onClick={() => setEditing('new')}>Add a rule</Button> : null}
      </div>
      <p className="text-sm text-text-muted">
        The rule with the highest “from” amount that a request reaches applies. So group limits
        always win for big amounts, and each company keeps its own everyday rules.
      </p>
      {editing !== null ? (
        <RuleEditor
          rule={editing === 'new' ? null : editing}
          canGroup={rules.data?.can_manage_group ?? false}
          onDone={done}
        />
      ) : null}
      {rules.isLoading ? <Loading /> : null}
      {rules.data?.data.length === 0 && editing === null ? (
        <EmptyState
          icon={ShieldCheckIcon}
          title="No approval rules yet"
          message="Without a rule, requests go to the company owner. Add rules for quotes, purchases or expenses by amount."
          action={<Button onClick={() => setEditing('new')}>Add a rule</Button>}
        />
      ) : null}
      <ul className="flex flex-col gap-2">
        {rules.data?.data.map((r) => (
          <li
            key={r.id}
            className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-surface p-3"
          >
            <span className="flex flex-col">
              <span className="font-semibold">
                {r.name} {!r.active ? <span className="text-xs text-text-muted">(off)</span> : null}
              </span>
              <span className="my-1">
                <RuleFlow
                  label={ruleSummary(r)}
                  chips={[
                    {
                      tone: 'when',
                      icon: Receipt,
                      label: r.subject_type ? subjectLabel[r.subject_type] + 's' : 'Anything',
                      hint:
                        r.min_amount !== null
                          ? `from ${formatMoney(r.min_amount, r.currency)}`
                          : undefined,
                    },
                    ...r.steps.map((st) => ({
                      tone: 'who' as const,
                      icon: UserCheck,
                      label: st.approvers.map(whoText).join(st.mode === 'all' ? ' and ' : ' or '),
                      hint: st.escalate_after_minutes
                        ? `after ${hoursText(st.escalate_after_minutes)}: ${st.escalate_to.map(whoText).join(', ').toLowerCase() || 'escalate'}`
                        : undefined,
                    })),
                    { tone: 'then', icon: BadgeCheck, label: 'Approved' },
                  ]}
                />
              </span>
              <span className="text-xs text-text-muted">
                {companyName(r.company_id)}
                {r.quick_approve_limit !== null
                  ? ` · email and WhatsApp approval up to ${formatMoney(r.quick_approve_limit, r.currency)}`
                  : ' · approve from email or WhatsApp'}
              </span>
            </span>
            <Button variant="secondary" onClick={() => setEditing(r)}>
              Change
            </Button>
          </li>
        ))}
      </ul>
      <TryIt />
    </div>
  );
}

function RuleEditor({
  rule,
  canGroup,
  onDone,
}: {
  rule: ApprovalRule | null;
  canGroup: boolean;
  onDone: () => void;
}) {
  const companies = useCompanies();
  const form = useSubmit();
  const [steps, setSteps] = useState<RuleStep[]>(
    rule?.steps ?? [newStep('Company owner', 'company_owner')],
  );
  const setStep = (i: number, s: Partial<RuleStep>) =>
    setSteps((all) => all.map((x, j) => (j === i ? { ...x, ...s } : x)));

  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const body = {
      company_id: rule ? rule.company_id : String(data.get('company_id')) || null,
      name: String(data.get('name')),
      subject_type: (String(data.get('subject_type')) || null) as SubjectType | null,
      min_amount: toMinor(String(data.get('min_amount') ?? '')),
      quick_approve_limit: toMinor(String(data.get('quick_limit') ?? '')),
      active: data.get('active') === 'on',
      steps: steps.map(({ approvers, escalate_to, ...s }) => ({
        ...s,
        approvers: approvers.map(({ kind, role, id }) => ({ kind, role, id })),
        escalate_to: escalate_to.map(({ kind, role, id }) => ({ kind, role, id })),
      })),
    };
    const ok = await form.run(async () =>
      rule
        ? unwrap(
            await api.PUT('/approval-rules/{rule}', {
              params: { path: { rule: rule.id } },
              body: body as never,
            }),
          )
        : unwrap(await api.POST('/approval-rules', { body: body as never })),
    );
    if (ok) onDone();
  }

  async function remove() {
    if (!rule) return;
    if (
      !(await confirmAction(
        `Delete the approval rule “${rule.name}”? Requests already waiting keep their approvers; new ones won’t use this rule.`,
      ))
    )
      return;
    const ok = await form.run(async () => {
      const r = await api.DELETE('/approval-rules/{rule}', { params: { path: { rule: rule.id } } });
      if (!r.response.ok) unwrap(r);
      return true;
    });
    if (ok) onDone();
  }

  return (
    <Card title={rule ? 'Change rule' : 'New rule'}>
      <form onSubmit={(e) => void save(e)} className="flex flex-col gap-3">
        <Field
          label="Name"
          name="name"
          required
          defaultValue={rule?.name ?? ''}
          placeholder="Big quotes need the group owner"
          error={form.fieldErrors.name}
        />
        {!rule ? (
          <div className="flex flex-col gap-1.5">
            <label htmlFor="company_id" className="text-sm font-semibold">
              Applies to
            </label>
            <select
              id="company_id"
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
        <div className="grid gap-3 sm:grid-cols-2">
          <div className="flex flex-col gap-1.5">
            <label htmlFor="subject_type" className="text-sm font-semibold">
              For
            </label>
            <select
              id="subject_type"
              name="subject_type"
              defaultValue={rule?.subject_type ?? ''}
              className="min-h-11 rounded-md border border-border bg-surface px-3"
            >
              <option value="">Anything</option>
              {Object.entries(subjectLabel).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}s
                </option>
              ))}
            </select>
          </div>
          <Field
            label="From amount (rand)"
            name="min_amount"
            inputMode="decimal"
            defaultValue={rule?.min_amount != null ? String(rule.min_amount / 100) : ''}
            hint="Empty = any amount"
          />
        </div>

        <fieldset className="flex flex-col gap-3">
          <legend className="text-sm font-semibold">Steps, in order</legend>
          {steps.map((s, i) => (
            <div key={i} className="flex flex-col gap-2 rounded-md border border-border p-3">
              <div className="flex flex-wrap items-end gap-2">
                <Field
                  label={`Step ${i + 1} name`}
                  value={s.name}
                  onChange={(e) => setStep(i, { name: e.target.value })}
                />
                <div className="flex flex-col gap-1.5">
                  <label htmlFor={`step-role-${i}`} className="text-sm font-semibold">
                    Who approves
                  </label>
                  <select
                    id={`step-role-${i}`}
                    value={s.approvers[0]?.role ?? 'company_owner'}
                    onChange={(e) =>
                      setStep(i, { approvers: [{ kind: 'role', role: e.target.value }] })
                    }
                    className="min-h-11 rounded-md border border-border bg-surface px-3"
                  >
                    {Object.entries(roleLabel).map(([k, v]) => (
                      <option key={k} value={k}>
                        {v}
                      </option>
                    ))}
                  </select>
                </div>
                <div className="flex flex-col gap-1.5">
                  <label htmlFor={`step-mode-${i}`} className="text-sm font-semibold">
                    If several people
                  </label>
                  <select
                    id={`step-mode-${i}`}
                    value={s.mode}
                    onChange={(e) => setStep(i, { mode: e.target.value as 'any' | 'all' })}
                    className="min-h-11 rounded-md border border-border bg-surface px-3"
                  >
                    <option value="any">Any one of them</option>
                    <option value="all">All of them</option>
                  </select>
                </div>
              </div>
              <p className="text-xs text-text-muted">
                Reminder after {hoursText(s.remind_after_minutes)} of working time; after{' '}
                {hoursText(s.escalate_after_minutes)},{' '}
                {whoText(s.escalate_to[0] ?? { kind: 'role', role: 'group_owner' }).toLowerCase()}{' '}
                is brought in.
              </p>
              {steps.length > 1 ? (
                <Button
                  type="button"
                  variant="ghost"
                  className="self-start"
                  onClick={() => setSteps((all) => all.filter((_, j) => j !== i))}
                >
                  Remove step
                </Button>
              ) : null}
            </div>
          ))}
          <Button
            type="button"
            variant="secondary"
            className="self-start"
            onClick={() => setSteps((all) => [...all, newStep('Group owner', 'group_owner')])}
          >
            Add a step
          </Button>
        </fieldset>

        <Field
          label="Approve from email or WhatsApp up to (rand)"
          name="quick_limit"
          inputMode="decimal"
          defaultValue={
            rule?.quick_approve_limit != null ? String(rule.quick_approve_limit / 100) : ''
          }
          hint="Above this, approvers must sign in to the app. Empty = no limit."
        />
        <label className="flex items-center gap-2 text-sm">
          <input type="checkbox" name="active" defaultChecked={rule?.active ?? true} /> On
        </label>
        <FormMessage message={form.message} />
        <div className="flex flex-wrap gap-2">
          <Button type="submit" loading={form.busy}>
            Save rule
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
    </Card>
  );
}

/** "Who would approve a R185 000 quote at Ekasi?" */
function TryIt() {
  const companies = useCompanies();
  const [result, setResult] = useState<{
    rule: ApprovalRule | null;
    steps: { name: string; people: string[] }[];
  } | null>(null);
  const form = useSubmit();

  async function run(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const q = new URLSearchParams({
      company_id: String(data.get('company_id')),
      subject_type: String(data.get('subject_type')),
    });
    const amount = toMinor(String(data.get('amount') ?? ''));
    if (amount !== null) q.set('amount', String(amount));
    const r = await form.run(
      async () => (await getJson<{ data: typeof result }>(`approval-rules/preview?${q}`)).data,
    );
    if (r) setResult(r);
  }

  return (
    <Card title="Try it">
      <form onSubmit={(e) => void run(e)} className="flex flex-wrap items-end gap-2">
        <div className="flex flex-col gap-1.5">
          <label htmlFor="try-company" className="text-sm font-semibold">
            Company
          </label>
          <select
            id="try-company"
            name="company_id"
            className="min-h-11 rounded-md border border-border bg-surface px-3"
          >
            {companies.data?.data.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </div>
        <div className="flex flex-col gap-1.5">
          <label htmlFor="try-type" className="text-sm font-semibold">
            Type
          </label>
          <select
            id="try-type"
            name="subject_type"
            className="min-h-11 rounded-md border border-border bg-surface px-3"
          >
            {Object.entries(subjectLabel).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </select>
        </div>
        <Field label="Amount (rand)" name="amount" inputMode="decimal" placeholder="185 000" />
        <Button type="submit" variant="secondary" loading={form.busy}>
          Who approves?
        </Button>
      </form>
      <FormMessage message={form.message} />
      {result ? (
        <div className="mt-3 text-sm" role="status">
          <p className="font-semibold">
            {result.rule
              ? `Rule: ${result.rule.name}`
              : 'No rule applies: it goes to the company owner.'}
          </p>
          <ol className="list-decimal pl-5">
            {result.steps.map((s, i) => (
              <li key={i}>
                {s.name}:{' '}
                {s.people.length > 0
                  ? s.people.join(', ')
                  : 'nobody yet (the group owner will be asked)'}
              </li>
            ))}
          </ol>
        </div>
      ) : null}
    </Card>
  );
}

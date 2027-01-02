import { roleLabel } from '../../../lib/approvals';
import {
  describe,
  readable,
  type Condition,
  type StepType,
  type WhoRef,
} from '../../../lib/workflows';
import { useConditionFields } from './fieldsContext';
import { triggerFields, triggerGroups } from '../../../lib/workflowTriggers';
import { links, ops, parseValue, typeLabel, type PlacedStep } from './steps';

const input =
  'min-h-10 w-full rounded-md border border-border bg-surface px-2 text-sm disabled:opacity-60';

function Row({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <label className="flex flex-col gap-1 text-sm">
      <span className="font-semibold">{label}</span>
      {children}
    </label>
  );
}

function WhoPicker({
  value,
  onChange,
  disabled,
  owner = true,
}: {
  value: WhoRef | undefined;
  onChange: (w: WhoRef) => void;
  disabled: boolean;
  owner?: boolean;
}) {
  const current =
    value?.kind === 'role' ? `role:${value.role}` : value?.kind === 'user' ? 'user' : 'job_owner';
  return (
    <select
      className={input}
      disabled={disabled}
      value={current}
      onChange={(e) =>
        onChange(
          e.target.value === 'job_owner'
            ? { kind: 'job_owner' }
            : { kind: 'role', role: e.target.value.slice(5) },
        )
      }
    >
      {owner ? <option value="job_owner">The job owner</option> : null}
      {current === 'user' ? <option value="user">A named person</option> : null}
      {Object.entries(roleLabel).map(([k, v]) => (
        <option key={k} value={`role:${k}`}>
          Least busy {v.toLowerCase()}
        </option>
      ))}
    </select>
  );
}

function Conditions({
  value,
  onChange,
  disabled,
  event,
}: {
  value: Condition[];
  event?: string;
  onChange: (c: Condition[]) => void;
  disabled: boolean;
}) {
  // What happened (the trigger's own fields) first, then the job's fields.
  const conditionFields = [...triggerFields(event), ...useConditionFields()];
  return (
    <div className="flex flex-col gap-2">
      {value.map((c, i) => (
        <div key={i} className="grid grid-cols-[1fr_1fr] gap-1 rounded-md border border-border p-2">
          <select
            aria-label="Field"
            className={input}
            disabled={disabled}
            value={c.field}
            onChange={(e) =>
              onChange(value.map((x, j) => (j === i ? { ...x, field: e.target.value } : x)))
            }
          >
            {conditionFields.map((f) => (
              <option key={f.value} value={f.value}>
                {f.label}
              </option>
            ))}
            {!conditionFields.some((f) => f.value === c.field) ? (
              <option value={c.field}>{c.field}</option>
            ) : null}
          </select>
          <select
            aria-label="Test"
            className={input}
            disabled={disabled}
            value={c.op}
            onChange={(e) =>
              onChange(value.map((x, j) => (j === i ? { ...x, op: e.target.value } : x)))
            }
          >
            {ops.map((o) => (
              <option key={o.value} value={o.value}>
                {o.label}
              </option>
            ))}
          </select>
          {!['is_empty', 'is_not_empty'].includes(c.op) ? (
            <input
              aria-label="Value"
              className={`${input} col-span-2`}
              disabled={disabled}
              defaultValue={Array.isArray(c.value) ? c.value.join(', ') : String(c.value ?? '')}
              onBlur={(e) =>
                onChange(
                  value.map((x, j) =>
                    j === i ? { ...x, value: parseValue(x.op, e.target.value) } : x,
                  ),
                )
              }
            />
          ) : null}
          <button
            type="button"
            disabled={disabled}
            className="col-span-2 text-left text-xs underline"
            onClick={() => onChange(value.filter((_, j) => j !== i))}
          >
            Remove this test
          </button>
        </div>
      ))}
      <button
        type="button"
        disabled={disabled}
        className="self-start text-sm underline"
        onClick={() => onChange([...value, { field: 'job.priority', op: 'is', value: 'urgent' }])}
      >
        Add a test
      </button>
    </div>
  );
}

/** Settings for the selected step. Locked group rules are read-only unless you're a group admin. */
export function StepSettings({
  step,
  steps,
  companies,
  canLock,
  onChange,
  onDelete,
}: {
  step: PlacedStep;
  steps: PlacedStep[];
  companies: { id: string; name: string }[];
  canLock: boolean;
  onChange: (s: PlacedStep) => void;
  onDelete: () => void;
}) {
  const locked = !!step.locked && !canLock;
  const set = (patch: Partial<PlacedStep>) => onChange({ ...step, ...patch });
  const others = steps.filter((s) => s.id !== step.id && s.type !== 'trigger');
  const t: StepType = step.type;

  return (
    <div className="flex flex-col gap-3">
      <div className="flex items-center justify-between">
        <h2 className="text-base font-semibold">{typeLabel[t]}</h2>
        {step.locked ? (
          <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-warning">
            🔒 Group rule
          </span>
        ) : null}
      </div>
      {locked ? (
        <p className="text-xs text-text-muted">
          This step is a group rule. You can change what happens after it, but not the step itself.
        </p>
      ) : null}

      {t === 'trigger' ? (
        <>
          <Row label="When">
            <select
              className={input}
              disabled={locked}
              value={step.event}
              onChange={(e) => set({ event: e.target.value })}
            >
              {triggerGroups().map((g) => (
                <optgroup key={g.group} label={g.group}>
                  {g.triggers.map((tr) => (
                    <option key={tr.value} value={tr.value}>
                      {tr.label.charAt(0).toUpperCase() + tr.label.slice(1)}
                    </option>
                  ))}
                </optgroup>
              ))}
            </select>
          </Row>
          <Row label="Only if">
            <Conditions
              event={t === 'trigger' ? step.event : steps.find((x) => x.type === 'trigger')?.event}
              value={step.conditions ?? []}
              onChange={(c) => set({ conditions: c })}
              disabled={locked}
            />
          </Row>
        </>
      ) : null}
      {t === 'task' ? (
        <>
          <Row label="Task">
            <input
              className={input}
              disabled={locked}
              value={step.title ?? ''}
              onChange={(e) => set({ title: e.target.value })}
            />
          </Row>
          <Row label="For">
            <WhoPicker value={step.assign} disabled={locked} onChange={(w) => set({ assign: w })} />
          </Row>
          <Row label="Due in (working hours)">
            <input
              className={input}
              type="number"
              min={0.25}
              step={0.25}
              disabled={locked}
              value={(step.due_in_minutes ?? 0) / 60 || ''}
              onChange={(e) =>
                set({
                  due_in_minutes: e.target.value
                    ? Math.round(Number(e.target.value) * 60)
                    : undefined,
                })
              }
            />
          </Row>
          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              disabled={locked}
              checked={!!step.wait}
              onChange={(e) => set({ wait: e.target.checked })}
            />{' '}
            Wait until it’s done
          </label>
        </>
      ) : null}
      {t === 'condition' ? (
        <>
          <Row label="Name">
            <input
              className={input}
              disabled={locked}
              value={step.label ?? ''}
              onChange={(e) => set({ label: e.target.value })}
            />
          </Row>
          <Row label="Yes when">
            <select
              className={input}
              disabled={locked}
              value={step.match ?? 'all'}
              onChange={(e) => set({ match: e.target.value as 'all' | 'any' })}
            >
              <option value="all">All of these are true</option>
              <option value="any">Any of these is true</option>
            </select>
          </Row>
          <Conditions
            event={steps.find((x) => x.type === 'trigger')?.event}
            value={step.conditions ?? []}
            onChange={(c) => set({ conditions: c })}
            disabled={locked}
          />
        </>
      ) : null}
      {t === 'approval' ? (
        <>
          <Row label="What">
            <select
              className={input}
              disabled={locked}
              value={step.subject_type}
              onChange={(e) => set({ subject_type: e.target.value })}
            >
              {['quote', 'purchase', 'expense', 'discount', 'leave', 'contract', 'other'].map(
                (x) => (
                  <option key={x} value={x}>
                    {x[0]!.toUpperCase() + x.slice(1)}
                  </option>
                ),
              )}
            </select>
          </Row>
          <Row label="Title">
            <input
              className={input}
              disabled={locked}
              value={step.title ?? ''}
              onChange={(e) => set({ title: e.target.value })}
            />
          </Row>
          <p className="text-xs text-text-muted">
            Who approves comes from your approval rules (Who approves what).
          </p>
        </>
      ) : null}
      {t === 'message' ? (
        <>
          <Row label="To">
            <select
              className={input}
              disabled={locked}
              value={
                step.to === 'client'
                  ? 'client'
                  : 'role:' + ((step.to as WhoRef[] | undefined)?.[0]?.role ?? 'supervisor')
              }
              onChange={(e) =>
                set({
                  to:
                    e.target.value === 'client'
                      ? 'client'
                      : [{ kind: 'role', role: e.target.value.slice(5) }],
                })
              }
            >
              <option value="client">The client (on their email or WhatsApp)</option>
              {Object.entries(roleLabel).map(([k, v]) => (
                <option key={k} value={`role:${k}`}>
                  {v}s
                </option>
              ))}
            </select>
          </Row>
          <Row label="Text">
            <textarea
              className={`${input} min-h-20 py-1`}
              disabled={locked}
              value={step.text ?? ''}
              onChange={(e) => set({ text: e.target.value })}
            />
          </Row>
          <p className="text-xs text-text-muted">
            Use {'{{job.reference}}'} and {'{{job.title}}'} to fill in the job.
          </p>
        </>
      ) : null}
      {t === 'escalation' ? (
        <>
          <Row label="To">
            <select
              className={input}
              disabled={locked}
              value={(step.to as WhoRef[] | undefined)?.[0]?.role ?? 'supervisor'}
              onChange={(e) => set({ to: [{ kind: 'role', role: e.target.value }] })}
            >
              {Object.entries(roleLabel).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}s
                </option>
              ))}
            </select>
          </Row>
          <Row label="If still open after (working hours, empty = straight away)">
            <input
              className={input}
              type="number"
              min={0.25}
              step={0.25}
              disabled={locked}
              value={(step.after_minutes ?? 0) / 60 || ''}
              onChange={(e) =>
                set({
                  after_minutes: e.target.value
                    ? Math.round(Number(e.target.value) * 60)
                    : undefined,
                })
              }
            />
          </Row>
          <Row label="Message">
            <input
              className={input}
              disabled={locked}
              value={step.text ?? ''}
              onChange={(e) => set({ text: e.target.value })}
            />
          </Row>
        </>
      ) : null}
      {t === 'handover' ? (
        <>
          <Row label="Company">
            <select
              className={input}
              disabled={locked}
              value={step.to_company ?? ''}
              onChange={(e) => set({ to_company: e.target.value || undefined })}
            >
              <option value="">This company</option>
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
          </Row>
          <Row label="To">
            <WhoPicker
              value={step.to as WhoRef | undefined}
              disabled={locked}
              onChange={(w) => set({ to: w })}
              owner={!step.to_company}
            />
          </Row>
        </>
      ) : null}

      <div className="flex flex-col gap-2 border-t border-border pt-3">
        {links[t].map((l) => (
          <Row key={l.key} label={l.label}>
            <select
              className={input}
              value={(step[l.key] as string | null | undefined) ?? ''}
              onChange={(e) => set({ [l.key]: e.target.value || null } as Partial<PlacedStep>)}
            >
              <option value="">Finish here</option>
              {others.map((o) => (
                <option key={o.id} value={o.id}>
                  {typeLabel[o.type]}:{' '}
                  {readable(o.title ?? o.label ?? o.text ?? describe(o)).slice(0, 48)}
                </option>
              ))}
            </select>
          </Row>
        ))}
      </div>
      {canLock && t !== 'trigger' ? (
        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={!!step.locked}
            onChange={(e) => set({ locked: e.target.checked || undefined })}
          />{' '}
          Lock as a group rule (companies can’t change or remove it)
        </label>
      ) : null}
      {t !== 'trigger' && !locked ? (
        <button
          type="button"
          className="self-start text-sm font-semibold text-danger underline"
          onClick={onDelete}
        >
          Remove this step
        </button>
      ) : null}
    </div>
  );
}

import { TRIGGERS } from '../../../lib/workflowTriggers';
import { useState, type ReactNode } from 'react';
import {
  ArrowRightLeft,
  BadgeCheck,
  CheckSquare,
  GitBranch,
  MessageSquare,
  Plus,
  Siren,
  Trash2,
  X,
  Zap,
  type LucideIcon,
  ArrowDown,
  ArrowUp,
  GripVertical,
} from 'lucide-react';
import { roleLabel } from '../../../lib/approvals';
import {
  conditionText,
  readable,
  type Condition,
  type Definition,
  type Step,
  type StepType,
  type WhoRef,
} from '../../../lib/workflows';
import { conditionFields, ops, parseValue } from '../builder/steps';
import {
  deleteStep,
  insertStep,
  moveStep,
  movable,
  neighbours,
  replaceStep,
  type LinkKey,
  type Slot,
} from './flow';

const look: Record<StepType, { icon: LucideIcon; label: string; tone: string }> = {
  trigger: { icon: Zap, label: 'Starts when', tone: 'bg-amber-100 text-amber-800' },
  task: { icon: CheckSquare, label: 'Task', tone: 'bg-sky-100 text-sky-800' },
  condition: { icon: GitBranch, label: 'Check', tone: 'bg-violet-100 text-violet-800' },
  approval: { icon: BadgeCheck, label: 'Approval', tone: 'bg-green-100 text-green-800' },
  message: { icon: MessageSquare, label: 'Message', tone: 'bg-teal-100 text-teal-800' },
  escalation: { icon: Siren, label: 'Escalate', tone: 'bg-red-100 text-red-700' },
  handover: { icon: ArrowRightLeft, label: 'Hand over', tone: 'bg-slate-100 text-slate-700' },
};

const choices: { type: StepType; label: string; hint: string }[] = [
  { type: 'task', label: 'Give someone a task', hint: 'Added to the job’s checklist' },
  { type: 'message', label: 'Send a message', hint: 'To the client or the team' },
  { type: 'approval', label: 'Ask for approval', hint: 'Uses your approval rules' },
  { type: 'condition', label: 'Check something', hint: 'Go one way or another' },
  { type: 'escalation', label: 'Escalate', hint: 'If it’s still open after a while' },
  { type: 'handover', label: 'Hand over', hint: 'To a person or another company' },
];

const events = TRIGGERS.map((t) => ({ value: t.value, label: t.label }));

const durations = [
  { value: 0, label: 'no deadline' },
  { value: 30, label: '30 minutes' },
  { value: 60, label: '1 hour' },
  { value: 120, label: '2 hours' },
  { value: 240, label: '4 hours' },
  { value: 480, label: '1 working day' },
  { value: 960, label: '2 working days' },
];

const subjects = ['quote', 'purchase', 'expense', 'discount', 'contract', 'other'];
const roles = Object.keys(roleLabel);

const blank =
  'mx-0.5 rounded border-b-2 border-dashed border-brand/60 bg-brand/5 px-1 font-semibold text-text outline-none focus:border-solid focus:bg-brand/10 disabled:border-transparent disabled:bg-transparent';

function whoValue(w: WhoRef | undefined): string {
  return !w || w.kind === 'job_owner' ? 'job_owner' : `role:${w.role ?? ''}`;
}
function whoFrom(v: string): WhoRef {
  return v === 'job_owner' ? { kind: 'job_owner' } : { kind: 'role', role: v.slice(5) };
}

function WhoSelect({
  value,
  onChange,
  disabled,
  label,
}: {
  value: WhoRef | undefined;
  onChange: (w: WhoRef) => void;
  disabled: boolean;
  label: string;
}) {
  return (
    <select
      aria-label={label}
      disabled={disabled}
      className={blank}
      value={whoValue(value)}
      onChange={(e) => onChange(whoFrom(e.currentTarget.value))}
    >
      <option value="job_owner">the job owner</option>
      {roles.map((r) => (
        <option key={r} value={`role:${r}`}>
          the least busy {roleLabel[r]?.toLowerCase()}
        </option>
      ))}
    </select>
  );
}

function RolesSelect({
  value,
  onChange,
  disabled,
  label,
}: {
  value: WhoRef[];
  onChange: (w: WhoRef[]) => void;
  disabled: boolean;
  label: string;
}) {
  return (
    <select
      aria-label={label}
      disabled={disabled}
      className={blank}
      value={value[0]?.role ?? 'supervisor'}
      onChange={(e) => onChange([{ kind: 'role', role: e.currentTarget.value }])}
    >
      {roles.map((r) => (
        <option key={r} value={r}>
          {roleLabel[r]?.toLowerCase()}s
        </option>
      ))}
    </select>
  );
}

function Text({
  value,
  onChange,
  disabled,
  label,
  wide,
}: {
  value: string;
  onChange: (v: string) => void;
  disabled: boolean;
  label: string;
  wide?: boolean;
}) {
  return (
    <input
      aria-label={label}
      disabled={disabled}
      value={readable(value)}
      title={value}
      onChange={(e) =>
        onChange(
          e.currentTarget.value
            .replace('[job number]', '{{job.reference}}')
            .replace('[job title]', '{{job.title}}'),
        )
      }
      className={`${blank} ${wide ? 'w-full' : ''}`}
      size={Math.max(8, Math.min(48, readable(value).length + 1))}
    />
  );
}

/** "and priority is urgent ×", plus "+ only when…" to add one. */
function Conditions({
  list,
  onChange,
  disabled,
  joiner,
  lead = false,
  event,
}: {
  list: Condition[];
  onChange: (c: Condition[]) => void;
  disabled: boolean;
  joiner: string;
  /** Starts with "and" (after "When a job is created"). */
  lead?: boolean;
  /** The trigger, so conditions use its own words ("how many days"). */
  event?: string;
}) {
  const [adding, setAdding] = useState(false);
  const [field, setField] = useState(conditionFields[0]!.value);
  const [op, setOp] = useState('is');
  const [value, setValue] = useState('');
  return (
    <span className="inline">
      {list.map((c, i) => (
        <span
          key={i}
          className="mx-0.5 inline-flex items-center gap-1 rounded-full bg-violet-50 px-2 py-0.5 text-sm text-violet-900"
        >
          {i > 0 ? `${joiner} ` : lead ? 'and ' : ''}
          {conditionText(c, event)}
          {disabled ? null : (
            <button
              type="button"
              aria-label={`Remove “${conditionText(c, event)}”`}
              onClick={() => onChange(list.filter((_, k) => k !== i))}
            >
              <X aria-hidden className="h-3 w-3" />
            </button>
          )}
        </span>
      ))}
      {disabled ? null : adding ? (
        <span className="mx-1 inline-flex flex-wrap items-center gap-1 rounded-md border border-border bg-surface p-1 text-sm">
          <select
            aria-label="What to check"
            value={field}
            onChange={(e) => setField(e.currentTarget.value)}
            className="rounded border border-border"
          >
            {conditionFields.map((f) => (
              <option key={f.value} value={f.value}>
                {f.label}
              </option>
            ))}
          </select>
          <select
            aria-label="How"
            value={op}
            onChange={(e) => setOp(e.currentTarget.value)}
            className="rounded border border-border"
          >
            {ops.map((o) => (
              <option key={o.value} value={o.value}>
                {o.label}
              </option>
            ))}
          </select>
          {op === 'is_empty' || op === 'is_not_empty' ? null : (
            <input
              aria-label="Value"
              value={value}
              onChange={(e) => setValue(e.currentTarget.value)}
              placeholder="urgent"
              className="w-28 rounded border border-border px-1"
            />
          )}
          <button
            type="button"
            className="rounded bg-brand px-2 font-semibold text-brand-contrast"
            onClick={() => {
              onChange([...list, { field, op, value: parseValue(op, value) }]);
              setAdding(false);
              setValue('');
            }}
          >
            Add
          </button>
        </span>
      ) : (
        <button
          type="button"
          onClick={() => setAdding(true)}
          className="mx-1 text-sm text-brand underline"
        >
          + only when…
        </button>
      )}
    </span>
  );
}

/** One step as a sentence with blanks you can click (Sprint 20C). */
function Sentence({
  step,
  set,
  disabled,
  companies,
}: {
  step: Step;
  set: (s: Step) => void;
  disabled: boolean;
  companies: Record<string, string>;
}) {
  const p = (patch: Partial<Step>) => set({ ...step, ...patch });
  switch (step.type) {
    case 'trigger':
      return (
        <>
          When
          <select
            aria-label="Starts when"
            disabled={disabled}
            className={blank}
            value={step.event}
            onChange={(e) => p({ event: e.currentTarget.value })}
          >
            {events.map((e) => (
              <option key={e.value} value={e.value}>
                {e.label}
              </option>
            ))}
          </select>
          <Conditions
            list={step.conditions ?? []}
            onChange={(c) => p({ conditions: c })}
            disabled={disabled}
            joiner="and"
            lead
            event={step.event}
          />
        </>
      );
    case 'task':
      return (
        <>
          Give
          <WhoSelect
            label="Who does the task"
            value={step.assign}
            onChange={(w) => p({ assign: w })}
            disabled={disabled}
          />
          a task:
          <Text
            label="Task"
            value={step.title ?? ''}
            onChange={(v) => p({ title: v })}
            disabled={disabled}
          />
          , due in
          <select
            aria-label="Due in"
            disabled={disabled}
            className={blank}
            value={step.due_in_minutes ?? 0}
            onChange={(e) => p({ due_in_minutes: Number(e.currentTarget.value) || undefined })}
          >
            {durations.map((d) => (
              <option key={d.value} value={d.value}>
                {d.label}
              </option>
            ))}
          </select>
          <label className="ml-1 inline-flex items-center gap-1 text-sm">
            <input
              type="checkbox"
              disabled={disabled}
              checked={!!step.wait}
              onChange={(e) => p({ wait: e.currentTarget.checked })}
            />
            wait until it’s done
          </label>
        </>
      );
    case 'message':
      return (
        <>
          Tell
          <select
            aria-label="Who to tell"
            disabled={disabled}
            className={blank}
            value={
              step.to === 'client'
                ? 'client'
                : ((step.to as WhoRef[] | undefined)?.[0]?.role ?? 'supervisor')
            }
            onChange={(e) =>
              p({
                to:
                  e.currentTarget.value === 'client'
                    ? 'client'
                    : [{ kind: 'role', role: e.currentTarget.value }],
              })
            }
          >
            <option value="client">the client</option>
            {roles.map((r) => (
              <option key={r} value={r}>
                {roleLabel[r]?.toLowerCase()}s
              </option>
            ))}
          </select>
          :
          <Text
            label="Message"
            value={step.text ?? ''}
            onChange={(v) => p({ text: v })}
            disabled={disabled}
            wide
          />
        </>
      );
    case 'escalation':
      return (
        <>
          If it’s still open after
          <select
            aria-label="After"
            disabled={disabled}
            className={blank}
            value={step.after_minutes ?? 60}
            onChange={(e) => p({ after_minutes: Number(e.currentTarget.value) || undefined })}
          >
            {durations.slice(1).map((d) => (
              <option key={d.value} value={d.value}>
                {d.label}
              </option>
            ))}
          </select>
          , tell
          <RolesSelect
            label="Escalate to"
            value={(step.to as WhoRef[] | undefined) ?? []}
            onChange={(w) => p({ to: w })}
            disabled={disabled}
          />
        </>
      );
    case 'approval':
      return (
        <>
          Ask for approval of the
          <select
            aria-label="What needs approval"
            disabled={disabled}
            className={blank}
            value={step.subject_type ?? 'quote'}
            onChange={(e) => p({ subject_type: e.currentTarget.value })}
          >
            {subjects.map((s) => (
              <option key={s} value={s}>
                {s}
              </option>
            ))}
          </select>
          :
          <Text
            label="Approval title"
            value={step.title ?? ''}
            onChange={(v) => p({ title: v })}
            disabled={disabled}
          />
          <span className="block text-xs text-text-muted">
            Who approves comes from your approval rules.
          </span>
        </>
      );
    case 'condition':
      return (
        <>
          Check if
          <Conditions
            list={step.conditions ?? []}
            onChange={(c) => p({ conditions: c })}
            disabled={disabled}
            joiner={step.match === 'any' ? 'or' : 'and'}
          />
        </>
      );
    case 'handover':
      return (
        <>
          Hand the job over to
          <select
            aria-label="Hand over to"
            disabled={disabled}
            className={blank}
            value={step.to_company ? `company:${step.to_company}` : whoValue(step.to as WhoRef)}
            onChange={(e) => {
              const v = e.currentTarget.value;
              if (v.startsWith('company:'))
                p({ to_company: v.slice(8), to: { kind: 'role', role: 'supervisor' } });
              else p({ to_company: undefined, to: whoFrom(v) });
            }}
          >
            <option value="job_owner">the job owner</option>
            {roles.map((r) => (
              <option key={r} value={`role:${r}`}>
                the least busy {roleLabel[r]?.toLowerCase()}
              </option>
            ))}
            {Object.entries(companies).map(([id, name]) => (
              <option key={id} value={`company:${id}`}>
                {name}
              </option>
            ))}
          </select>
        </>
      );
  }
}

function AddHere({
  slot,
  onAdd,
  label,
  onDropStep,
  dragging,
}: {
  slot: Slot;
  onAdd: (slot: Slot, type: StepType) => void;
  label?: string;
  onDropStep?: (id: string, slot: Slot) => void;
  dragging?: boolean;
}) {
  const [open, setOpen] = useState(false);
  const [over, setOver] = useState(false);
  return (
    <div
      className={`relative flex flex-col items-center py-1 ${dragging ? 'rounded-lg' : ''} ${over ? 'bg-brand/10' : ''}`}
      onDragOver={(e) => {
        if (!onDropStep || !dragging) return;
        e.preventDefault();
        setOver(true);
      }}
      onDragLeave={() => setOver(false)}
      onDrop={(e) => {
        setOver(false);
        const id = e.dataTransfer.getData('text/step');
        if (id && onDropStep) {
          e.preventDefault();
          onDropStep(id, slot);
        }
      }}
    >
      {dragging ? (
        <span
          className={`mb-1 rounded-full border-2 border-dashed px-3 py-1 text-xs font-semibold ${over ? 'border-brand text-brand' : 'border-slate-300 text-text-muted'}`}
        >
          Drop here
        </span>
      ) : null}
      <span aria-hidden className="h-3 w-px bg-border" />
      <button
        type="button"
        aria-label={label ?? 'Add a step here'}
        aria-expanded={open}
        onClick={() => setOpen(!open)}
        className="flex h-7 w-7 items-center justify-center rounded-full border border-dashed border-brand bg-surface text-brand hover:bg-brand hover:text-brand-contrast"
      >
        <Plus aria-hidden className="h-4 w-4" />
      </button>
      <span aria-hidden className="h-3 w-px bg-border" />
      {open ? (
        <div
          role="menu"
          className="absolute top-10 z-20 grid w-72 gap-1 rounded-lg border border-border bg-surface p-2 shadow-xl"
        >
          {choices.map((c) => {
            const Icon = look[c.type].icon;
            return (
              <button
                key={c.type}
                type="button"
                role="menuitem"
                onClick={() => {
                  setOpen(false);
                  onAdd(slot, c.type);
                }}
                className="flex items-center gap-3 rounded-md p-2 text-left hover:bg-background"
              >
                <span
                  className={`flex h-8 w-8 items-center justify-center rounded-md ${look[c.type].tone}`}
                >
                  <Icon aria-hidden className="h-4 w-4" />
                </span>
                <span>
                  <span className="block text-sm font-semibold">{c.label}</span>
                  <span className="block text-xs text-text-muted">{c.hint}</span>
                </span>
              </button>
            );
          })}
        </div>
      ) : null}
    </div>
  );
}

const branchLinks: Partial<Record<StepType, [LinkKey, string][]>> = {
  condition: [
    ['then', 'If yes'],
    ['else', 'If no'],
  ],
  approval: [
    ['approved', 'If approved'],
    ['rejected', 'If not approved'],
  ],
};

/**
 * The simple builder (Sprint 20C): steps top to bottom as sentences, each
 * blank clickable, "+" between steps, branches side by side. Without
 * `onChange` it's a read-only picture of the workflow.
 */
export function SimpleFlow({
  definition,
  onChange,
  companies = {},
  highlight = new Set<string>(),
}: {
  definition: Definition;
  onChange?: (d: Definition) => void;
  companies?: Record<string, string>;
  highlight?: Set<string>;
}) {
  const byId = new Map(definition.steps.map((s) => [s.id, s]));
  const start = definition.steps.find((s) => s.type === 'trigger');
  const disabled = !onChange;
  const [dragging, setDragging] = useState<string | null>(null);
  const add = (slot: Slot, type: StepType) => onChange?.(insertStep(definition, slot, type).def);
  const drop = (id: string, slot: Slot) => {
    setDragging(null);
    onChange?.(moveStep(definition, id, slot));
  };
  const addHere = (slot: Slot, label?: string) => (
    <AddHere
      slot={slot}
      onAdd={add}
      label={label}
      onDropStep={drop}
      dragging={dragging !== null && dragging !== slot.after}
    />
  );

  function chain(id: string | null | undefined, seen: Set<string>): ReactNode {
    if (!id || seen.has(id)) return null;
    const step = byId.get(id);
    if (!step) return null;
    seen.add(id);
    const L = look[step.type];
    const branches = branchLinks[step.type];
    return (
      <>
        <article
          aria-label={`${L.label} step`}
          draggable={!disabled && movable(step)}
          onDragStart={(e) => {
            e.dataTransfer.setData('text/step', step.id);
            e.dataTransfer.effectAllowed = 'move';
            setDragging(step.id);
          }}
          onDragEnd={() => setDragging(null)}
          className={`group relative w-full rounded-xl border bg-surface p-3 text-sm shadow-sm transition ${highlight.has(step.id) ? 'border-brand ring-2 ring-brand/30' : 'border-border'} ${dragging === step.id ? 'opacity-50' : ''} ${!disabled && movable(step) ? 'cursor-grab' : ''}`}
        >
          <div className="mb-1.5 flex items-center justify-between">
            <span
              className={`inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-semibold ${L.tone}`}
            >
              <L.icon aria-hidden className="h-3.5 w-3.5" />
              {L.label}
              {highlight.has(step.id) ? (
                <span className="ml-1 rounded bg-brand px-1 text-[10px] text-brand-contrast">
                  changed
                </span>
              ) : null}
            </span>
            {disabled || step.type === 'trigger' ? null : (
              <span className="flex items-center">
                {movable(step) ? (
                  <>
                    <GripVertical
                      aria-hidden
                      className="h-4 w-4 text-text-muted opacity-0 transition group-hover:opacity-100"
                    />
                    {neighbours(definition, step.id).up ? (
                      <button
                        type="button"
                        aria-label={`Move this ${L.label.toLowerCase()} step up`}
                        onClick={() => {
                          const up = neighbours(definition, step.id).up;
                          if (up) onChange?.(moveStep(definition, step.id, up));
                        }}
                        className="rounded p-1 text-text-muted opacity-0 transition group-focus-within:opacity-100 group-hover:opacity-100 hover:text-text"
                      >
                        <ArrowUp aria-hidden className="h-4 w-4" />
                      </button>
                    ) : null}
                    {neighbours(definition, step.id).down ? (
                      <button
                        type="button"
                        aria-label={`Move this ${L.label.toLowerCase()} step down`}
                        onClick={() => {
                          const down = neighbours(definition, step.id).down;
                          if (down) onChange?.(moveStep(definition, step.id, down));
                        }}
                        className="rounded p-1 text-text-muted opacity-0 transition group-focus-within:opacity-100 group-hover:opacity-100 hover:text-text"
                      >
                        <ArrowDown aria-hidden className="h-4 w-4" />
                      </button>
                    ) : null}
                  </>
                ) : null}
                <button
                  type="button"
                  aria-label={`Remove this ${L.label.toLowerCase()} step`}
                  onClick={() => onChange?.(deleteStep(definition, step.id))}
                  className="rounded p-1 text-text-muted opacity-0 transition group-focus-within:opacity-100 group-hover:opacity-100 hover:text-danger"
                >
                  <Trash2 aria-hidden className="h-4 w-4" />
                </button>
              </span>
            )}
          </div>
          <p className="leading-8">
            <Sentence
              step={step}
              set={(s) => onChange?.(replaceStep(definition, s))}
              disabled={disabled}
              companies={companies}
            />
          </p>
        </article>
        {branches ? (
          <div className="mt-1 grid w-full gap-3 md:grid-cols-2">
            {branches.map(([key, label]) => (
              <div
                key={key}
                className="flex flex-col items-center rounded-xl border border-dashed border-border p-2"
              >
                <span className="self-start rounded-full bg-background px-2 py-0.5 text-xs font-semibold text-text-muted">
                  {label}
                </span>
                {disabled ? (
                  <span aria-hidden className="h-3 w-px bg-border" />
                ) : (
                  addHere({ after: step.id, link: key }, `Add a step: ${label.toLowerCase()}`)
                )}
                {chain(step[key] as string | null, seen)}
                {!step[key] && disabled ? (
                  <span className="py-2 text-xs text-text-muted">Nothing more</span>
                ) : null}
              </div>
            ))}
          </div>
        ) : (
          <>
            {disabled ? (
              step.next ? (
                <span aria-hidden className="h-4 w-px bg-border" />
              ) : null
            ) : (
              addHere({ after: step.id, link: 'next' })
            )}
            {chain(step.next, seen)}
          </>
        )}
      </>
    );
  }

  return (
    <div className="flex flex-col items-center">
      {start ? (
        chain(start.id, new Set())
      ) : (
        <p className="text-sm text-text-muted">No steps yet.</p>
      )}
    </div>
  );
}

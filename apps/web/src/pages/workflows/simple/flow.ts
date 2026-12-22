import type { Definition, Step, StepType } from '../../../lib/workflows';
import { describe } from '../../../lib/workflows';
import { newStep, nextId } from '../builder/steps';

export type LinkKey = 'next' | 'then' | 'else' | 'approved' | 'rejected';

/** Where a new step goes: after a step on one of its links. */
export interface Slot {
  after: string;
  link: LinkKey;
}

/** Puts a new step into a slot; what used to follow carries on after it. */
export function insertStep(
  def: Definition,
  slot: Slot,
  type: StepType,
): { def: Definition; id: string } {
  const id = nextId(def, type);
  const parent = def.steps.find((s) => s.id === slot.after);
  const following = (parent?.[slot.link] as string | null | undefined) ?? null;
  const fresh = newStep(type, id, 0, 0) as Step & { ui?: unknown };
  delete fresh.ui;
  // A branching step continues on its "yes"/"approved" side.
  if (type === 'condition') fresh.then = following;
  else if (type === 'approval') fresh.approved = following;
  else fresh.next = following;
  return {
    id,
    def: {
      steps: [
        ...def.steps.map((s) => (s.id === slot.after ? { ...s, [slot.link]: id } : s)),
        fresh,
      ],
    },
  };
}

/** Removes a step and joins what came before to what came after (its main path). */
export function deleteStep(def: Definition, id: string): Definition {
  const gone = def.steps.find((s) => s.id === id);
  if (!gone || gone.type === 'trigger') return def;
  const after =
    (gone.type === 'condition'
      ? gone.then
      : gone.type === 'approval'
        ? gone.approved
        : gone.next) ?? null;
  return {
    steps: def.steps
      .filter((s) => s.id !== id)
      .map((s) => {
        const c = { ...s };
        for (const k of ['next', 'then', 'else', 'approved', 'rejected'] as const)
          if (c[k] === id) c[k] = after;
        return c;
      }),
  };
}

export function replaceStep(def: Definition, step: Step): Definition {
  return { steps: def.steps.map((s) => (s.id === step.id ? step : s)) };
}

export interface Change {
  kind: 'added' | 'removed' | 'changed';
  id: string;
  text: string;
}

/** What a new version of a workflow changed, step by step, in plain words. */
export function changes(
  before: Definition | null,
  after: Definition,
  companies: Record<string, string> = {},
): Change[] {
  if (!before) return [];
  const old = new Map(before.steps.map((s) => [s.id, s]));
  const now = new Map(after.steps.map((s) => [s.id, s]));
  const out: Change[] = [];
  // What a step says, not where it leads: a new step after it doesn't make it "changed".
  const shape = (s: Step) =>
    JSON.stringify({
      ...s,
      ui: undefined,
      locked: undefined,
      next: undefined,
      then: undefined,
      else: undefined,
      approved: undefined,
      rejected: undefined,
    });
  for (const s of after.steps) {
    const was = old.get(s.id);
    if (!was) out.push({ kind: 'added', id: s.id, text: describe(s, companies) });
    else if (shape(was) !== shape(s))
      out.push({ kind: 'changed', id: s.id, text: describe(s, companies) });
  }
  for (const s of before.steps)
    if (!now.has(s.id)) out.push({ kind: 'removed', id: s.id, text: describe(s, companies) });
  return out;
}

/** A starting point when there is no AI: when a job is created, then nothing yet. */
export function blankDefinition(): Definition {
  return {
    steps: [{ id: 'start', type: 'trigger', event: 'job.created', conditions: [], next: null }],
  };
}

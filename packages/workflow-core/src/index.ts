/**
 * Workflow definition model (ADR-0008).
 *
 * A workflow version is a JSON document of steps interpreted by the API's
 * workflow engine. The same schema is used by the web builder (to edit and
 * validate) and by the mobile app (to display steps). Published versions are
 * immutable; running instances stay on the version they started with.
 */
import { z } from 'zod';

export const stepTypes = [
  'trigger',
  'task',
  'condition',
  'approval',
  'message',
  'escalation',
  'handover',
  'create_record',
] as const;
export type StepType = (typeof stepTypes)[number];

const baseStep = z.object({
  id: z.string().min(1).max(64),
  label: z.string().min(1).max(120),
  /** Locked steps come from group rules and cannot be removed or edited by companies. */
  locked: z.boolean().default(false),
  next: z.array(z.string()).default([]),
});

const triggerStep = baseStep.extend({
  type: z.literal('trigger'),
  config: z.object({
    event: z.enum([
      'request.received',
      'job.created',
      'job.status_changed',
      'form.submitted',
      'schedule',
    ]),
    filters: z.record(z.string(), z.unknown()).default({}),
  }),
});

const taskStep = baseStep.extend({
  type: z.literal('task'),
  config: z.object({
    assignTo: z.union([
      z.object({ kind: z.literal('user'), userId: z.string() }),
      z.object({ kind: z.literal('role'), role: z.string() }),
      z.object({
        kind: z.literal('rule'),
        strategy: z.enum(['skills', 'workload', 'round_robin']),
      }),
    ]),
    timeTargetMinutes: z.number().int().positive().optional(),
  }),
});

const conditionStep = baseStep.extend({
  type: z.literal('condition'),
  config: z.object({
    field: z.string().min(1),
    operator: z.enum(['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'in', 'contains']),
    value: z.unknown(),
    /** Step ids for the true and false branches. */
    ifTrue: z.string(),
    ifFalse: z.string(),
  }),
});

const approvalStep = baseStep.extend({
  type: z.literal('approval'),
  config: z.object({
    approvers: z.array(z.object({ kind: z.enum(['user', 'role']), value: z.string() })).min(1),
    mode: z.enum(['sequential', 'parallel_all', 'parallel_any']).default('sequential'),
    timeTargetMinutes: z.number().int().positive().optional(),
  }),
});

const messageStep = baseStep.extend({
  type: z.literal('message'),
  config: z.object({
    channel: z.enum(['whatsapp', 'email', 'in_app', 'sms']),
    to: z.enum(['client', 'owner', 'supervisor', 'role']),
    template: z.string().min(1),
    delayMinutes: z.number().int().nonnegative().default(0),
  }),
});

const escalationStep = baseStep.extend({
  type: z.literal('escalation'),
  config: z.object({
    thresholds: z
      .array(
        z.object({
          percent: z.number().min(1).max(200),
          notify: z.enum(['owner', 'supervisor', 'company_owner', 'group_owner']),
        }),
      )
      .min(1),
  }),
});

const handoverStep = baseStep.extend({
  type: z.literal('handover'),
  config: z.object({ toCompanyId: z.string(), jobType: z.string() }),
});

const createRecordStep = baseStep.extend({
  type: z.literal('create_record'),
  config: z.object({
    module: z.string(),
    resource: z.string(),
    fields: z.record(z.string(), z.unknown()),
  }),
});

export const workflowStepSchema = z.discriminatedUnion('type', [
  triggerStep,
  taskStep,
  conditionStep,
  approvalStep,
  messageStep,
  escalationStep,
  handoverStep,
  createRecordStep,
]);

export const workflowDefinitionSchema = z.object({
  schemaVersion: z.literal(1),
  name: z.string().min(1).max(120),
  jobType: z.string().min(1),
  steps: z.array(workflowStepSchema).min(1),
});

export type WorkflowStep = z.infer<typeof workflowStepSchema>;
export type WorkflowDefinition = z.infer<typeof workflowDefinitionSchema>;

export interface ValidationIssue {
  stepId?: string;
  message: string;
}

/**
 * Validates a workflow beyond its shape: exactly one trigger, unique ids,
 * references point to existing steps, and no step is unreachable.
 */
export function validateWorkflow(
  input: unknown,
): { ok: true; workflow: WorkflowDefinition } | { ok: false; issues: ValidationIssue[] } {
  const parsed = workflowDefinitionSchema.safeParse(input);
  if (!parsed.success) {
    return {
      ok: false,
      issues: parsed.error.issues.map((i) => ({ message: `${i.path.join('.')}: ${i.message}` })),
    };
  }
  const wf = parsed.data;
  const issues: ValidationIssue[] = [];
  const ids = new Set<string>();
  for (const step of wf.steps) {
    if (ids.has(step.id))
      issues.push({ stepId: step.id, message: `Step id "${step.id}" is used more than once.` });
    ids.add(step.id);
  }
  const triggers = wf.steps.filter((s) => s.type === 'trigger');
  if (triggers.length !== 1)
    issues.push({ message: 'A workflow needs exactly one starting trigger.' });

  const edges = (s: WorkflowStep): string[] =>
    s.type === 'condition' ? [...s.next, s.config.ifTrue, s.config.ifFalse] : s.next;
  for (const step of wf.steps) {
    for (const target of edges(step)) {
      if (!ids.has(target))
        issues.push({
          stepId: step.id,
          message: `"${step.label}" points to a step that doesn't exist.`,
        });
    }
  }
  if (triggers[0]) {
    const byId = new Map(wf.steps.map((s) => [s.id, s]));
    const seen = new Set<string>();
    const queue = [triggers[0].id];
    while (queue.length) {
      const id = queue.shift() as string;
      if (seen.has(id)) continue;
      seen.add(id);
      const step = byId.get(id);
      if (step) queue.push(...edges(step));
    }
    for (const step of wf.steps) {
      if (!seen.has(step.id))
        issues.push({ stepId: step.id, message: `"${step.label}" can never be reached.` });
    }
  }
  return issues.length ? { ok: false, issues } : { ok: true, workflow: wf };
}

/** Plain-English summary of a workflow, shown in the builder before publishing. */
export function summarise(wf: WorkflowDefinition): string {
  const parts = wf.steps
    .filter((s) => s.type !== 'trigger')
    .map((s) => (s.locked ? `${s.label} (group rule)` : s.label));
  const trigger = wf.steps.find((s) => s.type === 'trigger');
  return `When ${trigger?.label.toLowerCase() ?? 'it starts'}: ${parts.join(', then ')}.`;
}

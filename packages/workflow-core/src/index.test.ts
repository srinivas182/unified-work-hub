import { describe, expect, it } from 'vitest';
import { summarise, validateWorkflow, type WorkflowDefinition } from './index';

const quoteWorkflow: WorkflowDefinition = {
  schemaVersion: 1,
  name: 'Enquiry to quote',
  jobType: 'enquiry',
  steps: [
    {
      id: 't',
      type: 'trigger',
      label: 'New enquiry tagged app',
      locked: false,
      next: ['assign'],
      config: { event: 'request.received', filters: {} },
    },
    {
      id: 'assign',
      type: 'task',
      label: 'Thabo sends a quote',
      locked: false,
      next: ['big'],
      config: { assignTo: { kind: 'role', role: 'job_lead' }, timeTargetMinutes: 960 },
    },
    {
      id: 'big',
      type: 'condition',
      label: 'Quote over R50,000?',
      locked: false,
      next: [],
      config: {
        field: 'quote.total',
        operator: 'gt',
        value: 5_000_000,
        ifTrue: 'approve',
        ifFalse: 'send',
      },
    },
    {
      id: 'approve',
      type: 'approval',
      label: 'Muzi approves',
      locked: true,
      next: ['send'],
      config: { approvers: [{ kind: 'role', value: 'group_owner' }], mode: 'sequential' },
    },
    {
      id: 'send',
      type: 'message',
      label: 'Quote sent to client',
      locked: false,
      next: [],
      config: { channel: 'whatsapp', to: 'client', template: 'quote_sent', delayMinutes: 0 },
    },
  ],
};

describe('validateWorkflow', () => {
  it('accepts a valid workflow', () => {
    expect(validateWorkflow(quoteWorkflow).ok).toBe(true);
  });

  it('rejects a workflow without a trigger', () => {
    const result = validateWorkflow({ ...quoteWorkflow, steps: quoteWorkflow.steps.slice(1) });
    expect(result.ok).toBe(false);
  });

  it('reports references to missing steps', () => {
    const steps = quoteWorkflow.steps.map((s) =>
      s.id === 'assign' ? { ...s, next: ['missing'] } : s,
    );
    const result = validateWorkflow({ ...quoteWorkflow, steps });
    expect(result.ok).toBe(false);
    if (!result.ok)
      expect(result.issues.some((i) => i.message.includes("doesn't exist"))).toBe(true);
  });

  it('reports unreachable steps', () => {
    const orphan = {
      id: 'orphan',
      type: 'message',
      label: 'Orphan',
      locked: false,
      next: [],
      config: { channel: 'email', to: 'owner', template: 'x', delayMinutes: 0 },
    };
    const result = validateWorkflow({ ...quoteWorkflow, steps: [...quoteWorkflow.steps, orphan] });
    expect(result.ok).toBe(false);
    if (!result.ok) expect(result.issues.some((i) => i.stepId === 'orphan')).toBe(true);
  });

  it('reports duplicate step ids', () => {
    const result = validateWorkflow({
      ...quoteWorkflow,
      steps: [...quoteWorkflow.steps, quoteWorkflow.steps[4]],
    });
    expect(result.ok).toBe(false);
  });
});

describe('summarise', () => {
  it('describes the workflow in plain English and marks group rules', () => {
    const text = summarise(quoteWorkflow);
    expect(text.startsWith('When new enquiry tagged app')).toBe(true);
    expect(text).toContain('Muzi approves (group rule)');
  });
});

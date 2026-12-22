import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { describe as describeStep, ordered, type Definition } from '../../lib/workflows';
import { WorkflowPage } from './WorkflowPage';

afterEach(() => vi.unstubAllGlobals());

const definition: Definition = {
  steps: [
    {
      id: 'start',
      type: 'trigger',
      event: 'job.created',
      conditions: [{ field: 'job.priority', op: 'is', value: 'urgent' }],
      next: 'big',
    },
    {
      id: 'big',
      type: 'condition',
      conditions: [{ field: 'job.custom.quote_amount', op: 'gte', value: 100000 }],
      then: 'ok',
      else: 'tell',
    },
    {
      id: 'ok',
      type: 'approval',
      subject_type: 'quote',
      title: 'Quote',
      approved: null,
      rejected: null,
    },
    {
      id: 'tell',
      type: 'escalation',
      after_minutes: 60,
      to: [{ kind: 'role', role: 'supervisor' }],
      next: null,
    },
  ],
};

describe('workflow steps in plain words', () => {
  it('reads like a sentence, in the order things happen', () => {
    const list = ordered(definition);
    expect(list.map((x) => x.step.id)).toEqual(['start', 'big', 'ok', 'tell']);
    expect(list[2]!.via).toBe('If yes');
    expect(describeStep(definition.steps[0]!)).toBe('When a job is created and priority is urgent');
    expect(describeStep(definition.steps[1]!)).toBe('Check: quote amount is at least R100 000');
    expect(
      describeStep({ id: 'm', type: 'message', to: 'client', text: 'Logged as {{job.reference}}' }),
    ).toBe('Message the client: “Logged as [job number]”');
    expect(describeStep(definition.steps[3]!)).toBe(
      'If it’s still open after 1 h of working time, escalate to Supervisors',
    );
  });
});

describe('WorkflowPage', () => {
  it('runs a test with a sample job and shows what would happen', async () => {
    const seen = mockApi({
      'GET /workflows/w1': () =>
        json({
          data: {
            id: 'w1',
            company_id: null,
            name: 'Urgent jobs',
            description: null,
            status: 'draft',
            version: null,
            template_key: null,
            active: null,
            draft: { id: 'v1', number: null, definition },
            versions: [],
            can: { manage: true, publish: true },
          },
        }),
      'GET /workflows/w1/runs': () => json({ data: [] }),
      'POST /workflows/w1/test': () =>
        json({
          data: {
            starts: true,
            status: 'done',
            trace: [
              {
                step_id: 'start',
                type: 'trigger',
                outcome: 'done',
                summary: 'Started: TEST-1 was created.',
              },
            ],
          },
        }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/workflows/:id', <WorkflowPage />)], '/workflows/w1');
    // Steps show as sentences with blanks (Sprint 20C).
    expect(await screen.findByRole('article', { name: 'Starts when step' })).toBeInTheDocument();
    expect(screen.getByText(/priority is urgent/)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Run test' }));
    expect(await screen.findByText('Started: TEST-1 was created.')).toBeInTheDocument();
    const body = (await seen
      .find((r) => r.method === 'POST' && r.url.endsWith('/test'))!
      .clone()
      .json()) as { version: string; job: { priority: string } };
    expect(body.version).toBe('draft');
    expect(body.job.priority).toBe('urgent');
    expect(screen.getByRole('button', { name: /Switch on/ })).toBeInTheDocument();
  });
});

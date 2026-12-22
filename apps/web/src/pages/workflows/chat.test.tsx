import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import type { Definition } from '../../lib/workflows';
import { changes, deleteStep, insertStep, moveStep, neighbours } from './simple/flow';
import { WorkflowChat } from './WorkflowChat';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

const first: Definition = {
  steps: [
    {
      id: 'start',
      type: 'trigger',
      event: 'job.created',
      conditions: [{ field: 'job.priority', op: 'is', value: 'urgent' }],
      next: 'tell',
    },
    {
      id: 'tell',
      type: 'message',
      to: [{ kind: 'role', role: 'supervisor' }],
      text: 'Urgent: {{job.reference}}',
      next: null,
    },
  ],
};
const second: Definition = {
  steps: [
    { ...first.steps[0]!, next: 'tell' },
    { ...first.steps[1]!, next: 'client' },
    { id: 'client', type: 'message', to: 'client', text: 'We’re on it', next: null },
  ],
};
const wf = (def: Definition) => ({
  id: 'w1',
  company_id: 'c1',
  name: 'Urgent jobs',
  description: null,
  status: 'draft',
  version: null,
  template_key: null,
  updated_at: null,
  active: null,
  draft: { id: 'v1', number: null, definition: def },
  versions: [],
  can: { manage: true, publish: true },
  draft_summary: 'When a job is created and priority is urgent…',
});
const me = {
  data: {
    user: { id: 'u1', name: 'Muzi' },
    workspace: { companies: [] },
    memberships: [],
    permissions: { owner: true, group: [], companies: {} },
  },
};

describe('editing a flow', () => {
  it('inserts after a step, joins the gap on delete, and lists what changed', () => {
    const { def, id } = insertStep(first, { after: 'start', link: 'next' }, 'task');
    expect(def.steps.find((s) => s.id === 'start')!.next).toBe(id);
    expect(def.steps.find((s) => s.id === id)!.next).toBe('tell');
    const back = deleteStep(def, id);
    expect(back.steps.find((s) => s.id === 'start')!.next).toBe('tell');
    expect(changes(first, second).map((c) => c.kind)).toEqual(['added']);
    expect(changes(second, first).map((c) => c.kind)).toEqual(['removed']);
  });

  it('moves a plain step to another place and keeps the chain joined', () => {
    // start → a → b → tell
    let def = insertStep(first, { after: 'start', link: 'next' }, 'task');
    const a = def.id;
    def = insertStep(def.def, { after: a, link: 'next' }, 'message');
    const b = def.id;
    const order = (d: Definition) => {
      const out: string[] = [];
      let at: string | null | undefined = 'start';
      while (at) {
        out.push(at);
        at = d.steps.find((s) => s.id === at)?.next;
      }
      return out;
    };
    expect(order(def.def)).toEqual(['start', a, b, 'tell']);
    const moved = moveStep(def.def, a, { after: b, link: 'next' });
    expect(order(moved)).toEqual(['start', b, a, 'tell']);
    // Up and down find the same places.
    expect(neighbours(moved, a).up).toEqual({ after: 'start', link: 'next' });
    expect(order(moveStep(moved, a, neighbours(moved, a).up!))).toEqual(['start', a, b, 'tell']);
    // The trigger never moves.
    expect(moveStep(moved, 'start', { after: b, link: 'next' })).toBe(moved);
  });
});

describe('building by chat', () => {
  it('drafts from words, then shows what a change did and marks it', async () => {
    let current = first;
    const seen = mockApi({
      'GET /me': () => json(me),
      'GET /companies': () => json({ data: [], wording_terms: {} }),
      'POST /workflows/drafts/text': async (r) => {
        const body = (await r.clone().json()) as { workflow_id?: string };
        current = body.workflow_id ? second : first;
        return json(
          { data: wf(current), transcript: '', builder_url: '/workflows/w1/builder' },
          body.workflow_id ? 200 : 201,
        );
      },
      'GET /workflows/w1': () => json({ data: wf(current) }),
    });
    const user = userEvent.setup();
    const { router } = renderRoutes(
      [at('/workflows/new', <WorkflowChat />), at('/workflows/:id/chat', <WorkflowChat />)],
      '/workflows/new',
    );
    await user.click(await screen.findByLabelText('What should happen?'));
    await user.paste('When an urgent job comes in, tell the supervisor');
    await user.click(screen.getByRole('button', { name: 'Send' }));
    expect(await screen.findByText(/I drafted “Urgent jobs”/)).toBeTruthy();
    expect(router.state.location.pathname).toBe('/workflows/w1/chat');
    expect(await screen.findByRole('article', { name: 'Message step' })).toBeTruthy();

    await user.click(screen.getByLabelText('What should change?'));
    await user.paste('also tell the client we are on it');
    await user.click(screen.getByRole('button', { name: 'Send' }));
    expect(await screen.findByText('Done. Here’s what changed:')).toBeTruthy();
    expect(screen.getByText('Added')).toBeTruthy();
    const flow = screen.getByRole('region', { name: 'The workflow' });
    expect(within(flow).getAllByText('changed').length).toBeGreaterThan(0);
    const change = (await seen
      .filter((r) => r.url.endsWith('/drafts/text'))[1]!
      .clone()
      .json()) as { workflow_id: string };
    expect(change.workflow_id).toBe('w1');
  });

  it('without AI, starts a blank workflow you build step by step', async () => {
    let saved: Definition | null = null;
    mockApi({
      'GET /me': () => json(me),
      'GET /companies': () => json({ data: [], wording_terms: {} }),
      'POST /workflows/drafts/text': () =>
        json(
          {
            type: 'https://uwh.app/problems/ai-unavailable',
            title: 'AI isn’t switched on yet',
            status: 503,
            detail: 'Drafting with AI isn’t switched on for this workspace yet.',
          },
          503,
        ),
      'POST /workflows': () => json({ data: wf({ steps: [] }) }, 201),
      'PUT /workflows/w1/draft': async (r) => {
        saved = ((await r.clone().json()) as { definition: Definition }).definition;
        return json({ data: wf(saved) });
      },
      'GET /workflows/w1': () => json({ data: wf(saved ?? { steps: [] }) }),
    });
    const user = userEvent.setup();
    renderRoutes(
      [at('/workflows/new', <WorkflowChat />), at('/workflows/:id/chat', <WorkflowChat />)],
      '/workflows/new',
    );
    await user.click(await screen.findByLabelText('What should happen?'));
    await user.paste('Tell the supervisor about urgent jobs');
    await user.click(screen.getByRole('button', { name: 'Send' }));
    expect(await screen.findByText(/Build it step by step on the right/)).toBeTruthy();
    expect(await screen.findByRole('article', { name: 'Starts when step' })).toBeTruthy();
    await user.click(screen.getByRole('button', { name: 'Add a step here' }));
    await user.click(screen.getByRole('menuitem', { name: /Send a message/ }));
    expect((saved as Definition | null)?.steps.map((s) => s.type)).toEqual(['trigger', 'message']);
  });
});

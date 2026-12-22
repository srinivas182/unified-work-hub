import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../../test/render';
import { BuilderPage } from './BuilderPage';

afterEach(() => vi.unstubAllGlobals());

const workflow = (can: Record<string, boolean>) => ({
  data: {
    id: 'w1',
    company_id: 'c1',
    name: 'Quotes',
    description: null,
    status: 'draft',
    version: null,
    template_key: null,
    active: null,
    versions: [],
    can,
    draft: {
      id: 'v1',
      number: null,
      definition: {
        steps: [
          {
            id: 'start',
            type: 'trigger',
            event: 'job.created',
            conditions: [],
            next: null,
            ui: { x: 40, y: 40 },
          },
        ],
      },
    },
  },
});

describe('BuilderPage', () => {
  it('adds steps from the palette, connects them, undoes, saves and switches on', async () => {
    const seen = mockApi({
      'GET /workflows/w1': () =>
        json(workflow({ manage: true, publish: true, suggest: true, lock: false })),
      'GET /companies': () =>
        json({
          data: [
            {
              id: 'c1',
              name: 'Ekasi iT Solutions',
              brand_color: null,
              logo_url: null,
              wording: {},
              legal_name: null,
              archived: false,
              addresses: [],
            },
          ],
          wording_terms: {},
        }),
      'PUT /workflows/w1/draft': () => json(workflow({ manage: true, publish: true })),
      'POST /workflows/w1/publish': () => json(workflow({ manage: true, publish: true })),
    });
    const user = userEvent.setup();
    renderRoutes([at('/workflows/:id/builder', <BuilderPage />)], '/workflows/w1/builder');

    const palette = await screen.findByRole('complementary', { name: 'Steps you can add' });
    await user.click(within(palette).getByRole('button', { name: /Approval/ }));
    expect(screen.getByRole('heading', { name: 'Approval' })).toBeInTheDocument();
    await user.click(within(palette).getByRole('button', { name: /Message/ }));

    // Connect: the trigger leads to the approval (accessible way: the trigger's "Then" setting).
    await user.click(screen.getByRole('button', { name: /Starts when/ }));
    await user.selectOptions(screen.getByLabelText('Then'), 'approval-1');
    expect(
      screen.getByText(/Ask for approval of the quote/, { selector: 'li' }),
    ).toBeInTheDocument();

    // Undo removes the link, redo puts it back.
    await user.click(screen.getByRole('button', { name: 'Undo' }));
    expect(screen.queryByText(/Ask for approval of the quote/, { selector: 'li' })).toBeNull();
    await user.click(screen.getByRole('button', { name: 'Redo' }));

    await user.click(screen.getByRole('button', { name: 'Save draft' }));
    await waitFor(() => expect(seen.some((r) => r.method === 'PUT')).toBe(true));
    const body = (await seen
      .find((r) => r.method === 'PUT')!
      .clone()
      .json()) as { definition: { steps: { id: string; next?: string; ui?: object }[] } };
    expect(body.definition.steps.map((s) => s.id)).toEqual(['start', 'approval-1', 'message-1']);
    expect(body.definition.steps[0]!.next).toBe('approval-1');
    expect(body.definition.steps[1]!.ui).toBeTruthy();

    await user.click(screen.getByRole('button', { name: 'Switch on' }));
    await waitFor(() =>
      expect(seen.some((r) => r.method === 'POST' && r.url.endsWith('/publish'))).toBe(true),
    );
  });

  it('lets staff send their drawing as a suggestion instead of switching on', async () => {
    const seen = mockApi({
      'GET /workflows/w1': () =>
        json(workflow({ manage: false, publish: false, suggest: true, lock: false })),
      'POST /workflows/w1/suggestions': () => json({ data: { id: 's1', status: 'open' } }, 201),
    });
    const user = userEvent.setup();
    renderRoutes([at('/workflows/:id/builder', <BuilderPage />)], '/workflows/w1/builder');
    await user.click(await screen.findByRole('button', { name: /Task/ }));
    expect(screen.queryByRole('button', { name: 'Switch on' })).toBeNull();
    await user.click(screen.getByRole('button', { name: 'Suggest this change' }));
    await user.type(screen.getByLabelText(/What should change/), 'Call urgent clients first');
    await user.click(screen.getByRole('button', { name: 'Send suggestion' }));
    await waitFor(() =>
      expect(seen.some((r) => r.method === 'POST' && r.url.endsWith('/suggestions'))).toBe(true),
    );
  });
});

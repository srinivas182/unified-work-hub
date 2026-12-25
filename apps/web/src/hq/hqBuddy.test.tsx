import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { HqBuddy } from './HqBuddy';

afterEach(() => vi.unstubAllGlobals());

describe('HqBuddy (Sprint 47B-2)', () => {
  it('asks, shows the answer and links into HQ, sending the conversation so far', async () => {
    const calls = mockApi({
      'POST /hq/buddy': () =>
        json({
          data: {
            reply: 'za-1 is 94% full. Build another shared cell.',
            looked_at: ['cells'],
            links: [{ label: 'Open Cells', to: '/cells' }],
          },
        }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/', <HqBuddy />)], '/');
    await user.click(screen.getByRole('button', { name: /Ask HQ/ }));
    await user.type(
      screen.getByLabelText('Ask the HQ assistant'),
      'Which cells are nearly full?{Enter}',
    );
    expect(
      await screen.findByText('za-1 is 94% full. Build another shared cell.'),
    ).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Open Cells' })).toHaveAttribute('href', '/cells');
    expect(await calls[0]?.clone().json()).toEqual({
      text: 'Which cells are nearly full?',
      history: [],
    });
  });
});

import { describe, expect, it } from 'vitest';
import { screen } from '@testing-library/react';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { TestEmailsPage } from './TestEmailsPage';
import { settingsGroups } from '../../app/navigation';
import { usableItem } from '../../app/access';

describe('Test emails (2 Jan 2027)', () => {
  it('lists what would have gone to the sample people, with the code and the link', async () => {
    mockApi({
      'GET /test-emails': () =>
        json({
          data: [
            {
              id: 't1',
              to: ['bongani@example.invalid'],
              subject: 'Reset your password',
              body: 'Use this link (https://x.test/reset-password?token=abc). Your code is 482913.',
              links: ['https://x.test/reset-password?token=abc'],
              codes: ['482913'],
              sent_at: '2027-01-02T08:00:00Z',
            },
          ],
        }),
    });
    renderRoutes([at('/settings/test-emails', <TestEmailsPage />)], '/settings/test-emails');
    expect(await screen.findByText('Reset your password')).toBeInTheDocument();
    expect(screen.getByText('482913')).toBeInTheDocument();
    expect(
      screen.getByRole('link', { name: 'https://x.test/reset-password?token=abc' }),
    ).toBeInTheDocument();
  });

  it('is in the menu only on a test server, for the owner', () => {
    const item = settingsGroups
      .flatMap((g) => g.items)
      .find((i) => i.to === '/settings/test-emails')!;
    const owner = { permissions: { owner: true, group: [], companies: {} } } as never;
    expect(usableItem({ ...(owner as object), test_server: true } as never, item)).toBe(true);
    expect(usableItem(owner, item)).toBe(false);
  });
});

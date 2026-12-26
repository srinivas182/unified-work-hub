import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { SecurityPage } from './SecurityPage';

afterEach(() => vi.unstubAllGlobals());

const rewards = { low: 100000, medium: 500000, high: 1500000, critical: 4000000 };

describe('SecurityPage (Sprint 46B)', () => {
  it('shows what we pay and who we’ve thanked, and takes a report with a reference back', async () => {
    const calls = mockApi({
      'GET /security/thanks': () =>
        json({
          data: { thanks: [{ name: 'Lerato M', month: '2027-02', severity: 'high' }], rewards },
        }),
      'POST /security/reports': () => json({ data: { reference: 'SEC-7K2Q9' } }, 201),
    });
    const user = userEvent.setup();
    renderRoutes([at('/security', <SecurityPage />)], '/security');

    const pay = await screen.findByRole('region', { name: 'What we pay' });
    expect(await within(pay).findByText('R40 000')).toBeInTheDocument();
    expect(screen.getByText('3 working days')).toBeInTheDocument(); // Sprint 54D: response promises
    expect(screen.getByRole('region', { name: 'Thank you' })).toHaveTextContent('Lerato M');

    const send = screen.getByRole('button', { name: 'Send report' });
    expect(send).toBeDisabled();
    await user.type(screen.getByLabelText('Your name'), 'Thabo Researcher');
    await user.type(screen.getByLabelText('Your email'), 'thabo@example.org');
    await user.type(screen.getByLabelText('What you found, in a line'), 'Invoice link leaks');
    await user.type(
      screen.getByLabelText(/Steps to repeat it/),
      'Open the link from another account and you see the invoice.',
    );
    await user.click(send);

    expect(await screen.findByRole('status')).toHaveTextContent('SEC-7K2Q9');
    const post = calls.find((r) => r.method === 'POST');
    expect(await post?.clone().json()).toMatchObject({
      email: 'thabo@example.org',
      credit: true,
      website: '',
    });
  });
});

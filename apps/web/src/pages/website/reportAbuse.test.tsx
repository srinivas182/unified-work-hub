import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { ReportAbusePage } from './ReportAbusePage';

afterEach(() => vi.unstubAllGlobals());

describe('report an email (54B)', () => {
  it('sends the reference from the link, asks for the human check when told, and says what to do next', async () => {
    const bodies: Record<string, unknown>[] = [];
    window.turnstile = {
      render: (_el, o) => {
        (o.callback as (t: string) => void)('person-token');
        return 'w1';
      },
      remove: () => undefined,
    };
    mockApi({
      'POST /security/abuse-reports': async (r) => {
        const body = (await r.json()) as Record<string, unknown>;
        bodies.push(body);
        return body.human_check
          ? json({ status: 'thanks' }, 202)
          : json(
              {
                type: 'https://docs.unifiedworkhub.app/problems/human-check',
                title: 'Quick check first',
                status: 422,
                detail: 'Please tick the box so we know you’re a person, not a bot.',
                site_key: '0x4AAA',
              },
              422,
            );
      },
    });
    renderRoutes([at('/report-abuse', <ReportAbusePage />)], '/report-abuse?r=v1.abc.def');
    await userEvent.click(screen.getByRole('radio', { name: 'It’s a scam or a fake invoice' }));
    await userEvent.type(
      screen.getByLabelText(/Anything else/),
      'Fake invoice with new bank details',
    );
    await userEvent.click(screen.getByRole('button', { name: 'Send report' }));
    expect(
      await screen.findByText('Please tick the box so we know you’re a person, not a bot.'),
    ).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Send report' }));
    expect(await screen.findByText('Thank you, we’ve got it')).toBeInTheDocument();
    expect(screen.getByText(/call your bank now/)).toBeInTheDocument();
    expect(bodies[1]).toMatchObject({
      ref: 'v1.abc.def',
      kind: 'scam',
      details: 'Fake invoice with new bank details',
      human_check: 'person-token',
    });
  });
});

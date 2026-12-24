import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { WebsiteBot } from './WebsiteBot';

afterEach(() => vi.unstubAllGlobals());

const wa = { number: '+27825550199', hours: 'Weekdays 8:00 to 17:00' };

describe('WebsiteBot', () => {
  it('answers from our pages and offers to build a hub', async () => {
    mockApi({
      'POST /website/ask': () =>
        json({
          data: {
            answer: 'Yes. You can try it free without a card.',
            sources: ['trial'],
            covered: true,
            suggest: ['build'],
          },
        }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/', <WebsiteBot whatsapp={wa} />)], '/');
    await user.click(screen.getByRole('button', { name: 'Questions? Ask us' }));
    await user.click(screen.getByRole('button', { name: 'Is there a free trial?' }));
    const panel = screen.getByRole('dialog', { name: 'Ask about Unified Work Hub' });
    expect(
      await within(panel).findByText('Yes. You can try it free without a card.'),
    ).toBeInTheDocument();
    expect(within(panel).getByRole('link', { name: 'Build my hub, free' })).toHaveAttribute(
      'href',
      '/build',
    );
  });

  it('says it doesn’t know, hands the question to a person on WhatsApp, and books a demo', async () => {
    const seen = mockApi({
      'POST /website/ask': () =>
        json({
          data: { answer: null, sources: [], covered: false, suggest: ['whatsapp', 'demo'] },
        }),
      'GET /website/demo-days': () =>
        json({
          data: [
            { day: '2027-03-08', label: 'Mon 8 Mar' },
            { day: '2027-03-09', label: 'Tue 9 Mar' },
          ],
        }),
      'POST /website/demo-request': () =>
        json(
          {
            message:
              'Booked for Tuesday 9 March, in the afternoon. We’ll confirm the exact time within one working day.',
          },
          201,
        ),
    });
    const user = userEvent.setup();
    renderRoutes([at('/', <WebsiteBot whatsapp={wa} />)], '/');
    await user.click(screen.getByRole('button', { name: 'Questions? Ask us' }));
    await user.type(screen.getByLabelText('Your question'), 'Do you work with Sage Pastel?');
    await user.click(screen.getByRole('button', { name: 'Send' }));
    expect(await screen.findByText(/I won’t guess/)).toBeInTheDocument();
    const person = screen.getByRole('link', { name: /Ask a person/ });
    expect(decodeURIComponent(person.getAttribute('href') ?? '')).toContain(
      '“Do you work with Sage Pastel?”',
    );

    await user.click(screen.getAllByRole('button', { name: 'Book a demo' })[0]!);
    const form = await screen.findByRole('form', { name: 'Book a demo' });
    await user.click(await within(form).findByRole('radio', { name: 'Tue 9 Mar' }));
    await user.click(within(form).getByRole('radio', { name: 'Afternoon (13–16)' }));
    await user.type(within(form).getByLabelText('Your name'), 'Thabo');
    await user.type(within(form).getByLabelText('Email or cell number'), '082 555 0199');
    await user.click(within(form).getByRole('button', { name: 'Book it' }));
    expect(await screen.findByText(/Booked for Tuesday 9 March/)).toBeInTheDocument();
    const body = (await seen
      .find((r) => r.url.endsWith('/website/demo-request'))!
      .clone()
      .json()) as Record<string, unknown>;
    expect(body).toMatchObject({
      name: 'Thabo',
      phone: '+27825550199',
      email: null,
      day: '2027-03-09',
      part: 'afternoon',
      website: '',
    });
    await waitFor(() => expect(screen.queryByRole('form', { name: 'Book a demo' })).toBeNull());
  });
});

import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { ClientTicketPage, HelpPage } from './HelpPages';
import { TicketThread } from './TicketThread';
import type { ClientTicket } from '../../lib/desk';

afterEach(() => vi.unstubAllGlobals());

const TOKEN = 'a'.repeat(48);

describe('help page', () => {
  it('sends a request and says to check email for the private link', async () => {
    let body: Record<string, unknown> | undefined;
    mockApi({
      'GET /help/c1': () => json({ data: { company: { id: 'c1', name: 'Ekasi iT Solutions' } } }),
      'POST /help/c1': async (r) => {
        body = (await r.json()) as Record<string, unknown>;
        return json({ data: { sent: true } }, 202);
      },
    });
    renderRoutes([at('/help/:companyId', <HelpPage />)], '/help/c1');
    expect(await screen.findByRole('heading', { name: 'Ekasi iT Solutions' })).toBeInTheDocument();
    const send = screen.getByRole('button', { name: /Send my request/ });
    expect(send).toBeDisabled();
    await userEvent.type(screen.getByLabelText('What’s wrong'), 'Printer keeps jamming');
    await userEvent.type(screen.getByLabelText('Your name'), 'Thandi');
    await userEvent.type(screen.getByLabelText('Your email'), 'thandi@clinic.example');
    await userEvent.click(send);
    await waitFor(() =>
      expect(body).toMatchObject({
        title: 'Printer keeps jamming',
        name: 'Thandi',
        email: 'thandi@clinic.example',
        website: null,
      }),
    );
    expect(await screen.findByText(/Check your email for your private link/)).toBeInTheDocument();
  });

  it('says plainly when the page isn’t available', async () => {
    mockApi({
      'GET /help/c9': () => json({ type: 'x/not_found', title: 'Not found', status: 404 }, 404),
    });
    renderRoutes([at('/help/:companyId', <HelpPage />)], '/help/c9');
    expect(await screen.findByText('This help page isn’t available')).toBeInTheDocument();
  });
});

describe('client’s request page', () => {
  const ticket = (over: Partial<ClientTicket> = {}): ClientTicket => ({
    id: 'j1',
    reference: 'EKA-71',
    title: 'Printer keeps jamming',
    status: 'Fixed',
    open: false,
    created_at: '2027-03-01T06:00:00Z',
    rating: null,
    messages: [
      {
        from: 'staff',
        author: 'Lerato',
        body: 'Replaced the pickup roller.',
        at: '2027-03-01T09:00:00Z',
      },
    ],
    can_rate: true,
    rating_comment: null,
    ...over,
  });

  it('saves the one-tap rating from the email, then takes a comment', async () => {
    const bodies: unknown[] = [];
    mockApi({
      [`GET /client-links/${TOKEN}/tickets/j1`]: () => json({ data: ticket() }),
      [`POST /client-links/${TOKEN}/tickets/j1/rate`]: async (r) => {
        bodies.push(await r.json());
        return json({ data: ticket({ rating: 'bad' }) });
      },
    });
    renderRoutes(
      [at('/help/t/:token/:jobId', <ClientTicketPage />)],
      `/help/t/${TOKEN}/j1?rate=bad`,
    );
    await waitFor(() => expect(bodies[0]).toEqual({ rating: 'bad' }));
    expect(await screen.findByText('Thanks for rating us')).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText(/What went wrong/), 'Took three days');
    await userEvent.click(screen.getByRole('button', { name: 'Send my comment' }));
    await waitFor(() => expect(bodies[1]).toEqual({ rating: 'bad', comment: 'Took three days' }));
  });
});

describe('ticket thread', () => {
  it('answers the client by WhatsApp when the ticket came from WhatsApp', async () => {
    let body: unknown;
    mockApi({
      'POST /desk/tickets/j1/reply': async (r) => {
        body = await r.json();
        return json({ data: { job_id: 'j1', ticket: null } }, 201);
      },
    });
    renderRoutes(
      [
        at(
          '/jobs/:id',
          <TicketThread
            jobId="j1"
            ticket={{
              channel: 'whatsapp',
              requester: { name: 'Kgosi', email: null, phone: '082' },
              work_job: null,
              clocks: [],
              can_make_job: false,
              messages: [],
              replies_via: 'whatsapp',
              rating: { value: 'good', comment: null, at: null },
            }}
          />,
        ),
      ],
      '/jobs/j1',
    );
    expect(screen.getByText(/They rated it good/)).toBeInTheDocument();
    await userEvent.type(
      screen.getByLabelText('Answer the client (by WhatsApp)'),
      'Hold the power button',
    );
    await userEvent.click(screen.getByRole('button', { name: /Send to the client/ }));
    await waitFor(() => expect(body).toEqual({ body: 'Hold the power button' }));
  });
});

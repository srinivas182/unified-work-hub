import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { json, mockApi } from '../test/render';
import { api } from '../lib/api';
import { sendJson } from '../lib/quotes';
import { ConfirmItIsYouDialog } from './ConfirmItIsYou';

afterEach(() => vi.unstubAllGlobals());

const problem = {
  type: 'https://docs.unifiedworkhub.app/problems/confirm-it-is-you',
  title: 'Confirm it’s you',
  status: 403,
  minutes: 10,
};

function mount() {
  render(
    <QueryClientProvider
      client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}
    >
      <ConfirmItIsYouDialog />
    </QueryClientProvider>,
  );
}

describe('confirm it’s you (54A-2)', () => {
  it('asks for the password when a risky change needs it, then sends the change again', async () => {
    let confirmed = false;
    const seen = mockApi({
      'POST /roles': () => (confirmed ? json({ data: { id: 'r1' } }, 201) : json(problem, 403)),
      'GET /me/confirm': () =>
        json({
          data: {
            confirmed: false,
            minutes: 10,
            methods: { password: true, code: true, passkey: false },
          },
        }),
      'POST /me/confirm': async (r) => {
        const body = (await r.json()) as { password?: string };
        if (body.password !== 'right password') {
          return json(
            {
              type: 'x/confirm-failed',
              title: 'That didn’t work',
              status: 422,
              detail: 'Check what you entered and try again.',
            },
            422,
          );
        }
        confirmed = true;
        return json({ status: 'confirmed', minutes: 10 });
      },
    });
    mount();
    const saving = api.POST('/roles', { body: { name: 'Site manager' } as never });

    const dialog = await screen.findByRole('dialog', { name: 'Confirm it’s you' });
    expect(dialog).toHaveTextContent('You won’t be asked again for 10 minutes on this device.');
    await userEvent.type(screen.getByLabelText('Your password'), 'wrong');
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByText('Check what you entered and try again.')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Use a two-step code instead' }));
    expect(screen.getByLabelText('Code from your authenticator app')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Use my password instead' }));
    await userEvent.type(screen.getByLabelText('Your password'), 'right password');
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));

    const { response } = await saving;
    expect(response.status).toBe(201);
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(seen.filter((r) => new URL(r.url).pathname.endsWith('/roles'))).toHaveLength(2);
  });

  it('leaves the change unsaved when the person cancels', async () => {
    mockApi({
      'POST /roles': () => json(problem, 403),
      'GET /me/confirm': () =>
        json({
          data: {
            confirmed: false,
            minutes: 10,
            methods: { password: true, code: false, passkey: false },
          },
        }),
    });
    mount();
    const saving = api.POST('/roles', { body: { name: 'Site manager' } as never });
    await screen.findByRole('dialog', { name: 'Confirm it’s you' });
    expect(
      screen.queryByRole('button', { name: 'Use a two-step code instead' }),
    ).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    const { response } = await saving;
    expect(response.status).toBe(403);
  });

  it('works for changes sent without the typed client too', async () => {
    let confirmed = false;
    mockApi({
      'POST /developers/keys': () =>
        confirmed ? json({ data: { id: 'k1' } }, 201) : json(problem, 403),
      'GET /me/confirm': () =>
        json({
          data: {
            confirmed: false,
            minutes: 10,
            methods: { password: true, code: false, passkey: false },
          },
        }),
      'POST /me/confirm': () => {
        confirmed = true;
        return json({ status: 'confirmed', minutes: 10 });
      },
    });
    mount();
    const saving = sendJson<{ data: { id: string } }>('POST', 'developers/keys', { name: 'Sage' });
    await screen.findByRole('dialog', { name: 'Confirm it’s you' });
    await userEvent.type(screen.getByLabelText('Your password'), 'right password');
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));
    expect((await saving).data.id).toBe('k1');
  });
});

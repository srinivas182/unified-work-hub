import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../../test/render';
import type { Me } from '../../../lib/api';
import type { PrivacyRequest } from '../../../lib/privacy';
import { YourDataCard } from './YourDataCard';
import { DataRequestsCard } from './DataRequestsCard';
import { PrivacyPage } from '../../website/PrivacyPage';

afterEach(() => vi.unstubAllGlobals());

const base: PrivacyRequest = {
  id: 'p1',
  kind: 'export',
  status: 'ready',
  note: null,
  answer: null,
  kept: [],
  download_url: null,
  expires_at: null,
  due_on: null,
  decided_at: null,
  created_at: '2026-12-24T08:00:00Z',
};
const mine = (requests: PrivacyRequest[]) =>
  json({
    data: {
      requests,
      covers: ['Your account', 'Chat messages you wrote'],
      export_days: 7,
      answer_days: 30,
    },
  });

describe('Your data', () => {
  it('makes a copy at once and gives the download link with how long it is kept', async () => {
    let made = false;
    const calls = mockApi({
      'GET /me/privacy': () =>
        mine(
          made
            ? [
                {
                  ...base,
                  download_url: 'https://x.test/copy?signature=s',
                  expires_at: '2026-12-31T08:00:00Z',
                },
              ]
            : [],
        ),
      'POST /me/privacy/export': () => {
        made = true;
        return json({ data: base }, 201);
      },
    });
    renderRoutes([at('/', <YourDataCard />)], '/');
    expect(await screen.findByText(/your account, chat messages you wrote/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Make my copy' }));
    expect(await screen.findByRole('link', { name: 'Download it' })).toHaveAttribute(
      'href',
      'https://x.test/copy?signature=s',
    );
    expect(screen.getByRole('status')).toHaveTextContent('kept for 7 days');
    expect(calls.some((r) => r.method === 'POST' && r.url.endsWith('/me/privacy/export'))).toBe(
      true,
    );
  });

  it('explains what deletion means before asking, then shows when the owners must answer', async () => {
    let asked = false;
    mockApi({
      'GET /me/privacy': () =>
        mine(
          asked
            ? [{ ...base, id: 'd1', kind: 'delete', status: 'waiting', due_on: '2027-01-23' }]
            : [],
        ),
      'POST /me/privacy/delete': async (r) => {
        const body = (await r.json()) as { confirm: boolean };
        if (!body.confirm)
          return json(
            {
              type: 'https://docs.unifiedworkhub.app/problems/validation',
              title: 'Check',
              status: 422,
              errors: { confirm: ['Tick the box to show you understand what will be deleted.'] },
            },
            422,
          );
        asked = true;
        return json({ data: base }, 201);
      },
    });
    renderRoutes([at('/', <YourDataCard />)], '/');
    await userEvent.click(await screen.findByRole('button', { name: 'Ask to delete my data…' }));
    expect(screen.getByText(/staff and leave records for three years/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Ask to delete my data' }));
    expect(
      await screen.findByText('Tick the box to show you understand what will be deleted.'),
    ).toBeInTheDocument();
    await userEvent.click(screen.getByRole('checkbox'));
    await userEvent.click(screen.getByRole('button', { name: 'Ask to delete my data' }));
    expect(await screen.findByText(/The owners will answer by 23 Jan 2027/)).toBeInTheDocument();
  });
});

const owner: Me = {
  user: {
    id: 'u0',
    name: 'Muzi',
    email: 'm@example.com',
    phone: null,
    email_verified: true,
    two_factor_enabled: true,
  },
  workspace: { name: 'Gatsheni Holdings', host: 'gatsheni.uwh.test', companies: [] },
  memberships: [],
  permissions: { owner: true, group: [], companies: {}, guest_company_ids: [] },
};

describe('Requests to delete data', () => {
  it('shows days left, says what approving does, and needs a reason to decline', async () => {
    const calls = mockApi({
      'GET /me': () => json({ data: owner }),
      'GET /privacy-requests': () =>
        json({
          data: [
            {
              ...base,
              id: 'd1',
              kind: 'delete',
              status: 'waiting',
              person: 'Thandi Mokoena',
              note: 'I left',
              due_on: new Date(Date.now() + 5 * 86_400_000).toISOString().slice(0, 10),
            },
          ],
        }),
      'POST /privacy-requests/d1/decline': () => json({ data: base }),
    });
    renderRoutes([at('/', <DataRequestsCard />)], '/');
    expect(await screen.findByText('Thandi Mokoena')).toBeInTheDocument();
    expect(screen.getByText(/days left/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Delete their data…' }));
    expect(screen.getByText(/This can’t be undone/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Back' }));
    await userEvent.click(screen.getByRole('button', { name: 'Not yet…' }));
    await userEvent.type(screen.getByRole('textbox'), 'We are still paying your final salary.');
    await userEvent.click(screen.getByRole('button', { name: 'Send answer' }));
    await waitFor(() =>
      expect(calls.some((r) => r.url.endsWith('/privacy-requests/d1/decline'))).toBe(true),
    );
  });

  it('stays out of the way for people without the permission', async () => {
    mockApi({
      'GET /me': () =>
        json({
          data: {
            ...owner,
            permissions: { owner: false, group: [], companies: {}, guest_company_ids: [] },
          },
        }),
    });
    const { container } = renderRoutes([at('/', <DataRequestsCard />)], '/');
    await waitFor(() => expect(container).toBeEmptyDOMElement());
  });
});

describe('Privacy page', () => {
  it('shows our Information Officer and how to use each right', async () => {
    mockApi({
      'GET /website/privacy': () =>
        json({
          data: {
            officer: 'Muzi Gatsheni',
            email: 'privacy@example.co.za',
            deputy: null,
            registration: 'IR-1',
            address: null,
          },
        }),
    });
    renderRoutes([at('/privacy', <PrivacyPage />)], '/privacy');
    expect(await screen.findByText('Muzi Gatsheni')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'privacy@example.co.za' })).toHaveAttribute(
      'href',
      'mailto:privacy@example.co.za',
    );
    expect(screen.getByText('Get a copy')).toBeInTheDocument();
    expect(screen.getByText(/never used to train AI/)).toBeInTheDocument();
  });
});

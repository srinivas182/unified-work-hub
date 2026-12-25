import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { BuddyChat } from './BuddyChat';

afterEach(() => vi.unstubAllGlobals());

const info = {
  persona: {
    name: 'Ekasi Helper',
    avatar: 'sun',
    tone: 'warm',
    language: 'en',
    nickname: null,
    whatsapp: false,
  },
  recent: [],
  can_manage: false,
  options: {
    avatars: ['sparkles', 'sun'],
    tones: ['friendly', 'warm'],
    languages: { en: 'English', zu: 'isiZulu' },
  },
};
const plan = {
  id: 'p1',
  status: 'waiting',
  summary: 'Tick off Run the cable',
  expires_at: '2027-03-22T10:15:00Z',
  results: [],
  steps: [
    {
      label: 'Change or finish a task',
      summary: 'Tick off Run the cable',
      details: [{ name: 'done', value: 'yes' }],
    },
  ],
};
const convo = (messages: unknown[]) => ({
  id: 'c1',
  company_id: 'e1',
  channel: 'app',
  title: 'x',
  messages,
});

describe('BuddyChat (Sprint 47B)', () => {
  it('shows it’s an AI, drafts a change, and only does it after "Yes, do it"', async () => {
    const calls = mockApi({
      'GET /buddy': () => json({ data: info }),
      'POST /buddy/messages': () =>
        json({
          data: convo([
            {
              id: 'm1',
              role: 'person',
              text: 'I finished running the cable',
              looked_at: [],
              at: '',
              plan: null,
            },
            {
              id: 'm2',
              role: 'buddy',
              text: 'I’ll tick it off. OK?',
              looked_at: ['work.my-tasks'],
              at: '',
              plan,
            },
          ]),
        }),
      'POST /buddy/plans/p1/confirm': () =>
        json({
          data: convo([
            {
              id: 'm2',
              role: 'buddy',
              text: 'I’ll tick it off. OK?',
              looked_at: [],
              at: '',
              plan: { ...plan, status: 'done' },
            },
            {
              id: 'm3',
              role: 'buddy',
              text: 'Done. ✓ Tick off Run the cable.',
              looked_at: [],
              at: '',
              plan: { ...plan, status: 'done' },
            },
          ]),
        }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/', <BuddyChat companyId="e1" />)], '/');

    expect(await screen.findByText('AI')).toBeInTheDocument();
    expect(await screen.findByText(/I’m Ekasi Helper, an AI assistant/)).toBeInTheDocument();
    await user.type(
      screen.getByLabelText('Message Ekasi Helper'),
      'I finished running the cable{Enter}',
    );

    const card = await screen.findByRole('region', { name: 'Waiting for your yes' });
    expect(card).toHaveTextContent('Tick off Run the cable');
    expect(card).toHaveTextContent('Change or finish a task');
    expect(within(card).getByText('done')).toBeInTheDocument();
    expect(screen.getByText('Looked at one thing you can see')).toBeInTheDocument();
    expect(calls.some((r) => r.url.includes('/confirm'))).toBe(false);

    await user.click(within(card).getByRole('button', { name: /Yes, do it/ }));
    expect(await screen.findByText('Done. ✓ Tick off Run the cable.')).toBeInTheDocument();
    expect(screen.queryByRole('region', { name: 'Waiting for your yes' })).not.toBeInTheDocument();
    const sent = calls.find((r) => r.method === 'POST' && r.url.endsWith('/buddy/messages'));
    expect(await sent?.clone().json()).toMatchObject({
      text: 'I finished running the cable',
      company_id: 'e1',
    });
  });

  it('lets a person give it a nickname, without admin settings', async () => {
    const calls = mockApi({
      'GET /buddy': () => json({ data: info }),
      'PUT /buddy/nickname': () => json({ data: { ...info.persona, nickname: 'Bra T' } }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/', <BuddyChat companyId="e1" />)], '/');
    await user.click(await screen.findByRole('button', { name: 'Assistant settings' }));
    expect(screen.queryByLabelText('Name')).not.toBeInTheDocument();
    await user.type(screen.getByLabelText(/What do you call it/), 'Bra T');
    await user.click(screen.getByRole('button', { name: 'Save' }));
    const put = calls.find((r) => r.method === 'PUT');
    expect(await put?.clone().json()).toEqual({ nickname: 'Bra T' });
  });
});

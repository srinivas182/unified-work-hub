import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { ChatPage } from './ChatPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: {
    id: 'u1',
    name: 'Thandi',
    email: 't@example.com',
    phone: null,
    email_verified: true,
    two_factor_enabled: true,
  },
  workspace: { name: 'Gatsheni', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [{ company_id: 'c1', role: 'staff' }],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['chat.message.send'] },
    guest_company_ids: [],
  },
};

const room = {
  id: 'r1',
  kind: 'direct',
  name: 'Sipho',
  members: [
    { id: 'u1', name: 'Thandi' },
    { id: 'u2', name: 'Sipho' },
  ],
  muted: false,
  unread: 2,
  can_change: false,
  last_message_at: new Date().toISOString(),
};

describe('ChatPage', () => {
  it('lists chats with unread counts, opens one and sends a message', async () => {
    let messages = [
      {
        id: 'm1',
        author_id: 'u2',
        mine: false,
        body: 'Are you at the client?',
        deleted: false,
        edited: false,
        created_at: new Date().toISOString(),
      },
    ];
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /realtime': () =>
        json({ enabled: false, key: null, host: 'g', port: 443, scheme: 'https' }),
      'GET /chat/rooms': () => json({ data: [room] }),
      'GET /chat/rooms/r1/messages': () => json({ data: messages }),
      'POST /chat/rooms/r1/read': () => new Response(null, { status: 204 }),
      'POST /chat/rooms/r1/messages': () => {
        messages = [
          ...messages,
          {
            id: 'm2',
            author_id: 'u1',
            mine: true,
            body: 'Yes, 5 minutes',
            deleted: false,
            edited: false,
            created_at: new Date().toISOString(),
          },
        ];
        return json({ data: messages[1] }, 201);
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/chat', <ChatPage />), at('/chat/:roomId', <ChatPage />)], '/chat');

    expect(await screen.findByLabelText('2 unread')).toBeInTheDocument();
    await user.click(screen.getByRole('link', { name: /Sipho/ }));
    expect(await screen.findByText('Are you at the client?')).toBeInTheDocument();
    await waitFor(() => expect(seen.some((r) => r.url.endsWith('/read'))).toBe(true));

    await user.type(screen.getByLabelText('Message'), 'Yes, 5 minutes');
    await user.click(screen.getByRole('button', { name: 'Send' }));
    expect(await screen.findByText('Yes, 5 minutes')).toBeInTheDocument();
  });

  it('starts a group chat when more than one person is picked', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /realtime': () =>
        json({ enabled: false, key: null, host: 'g', port: 443, scheme: 'https' }),
      'GET /chat/rooms': () => json({ data: [] }),
      'GET /chat/people': () =>
        json({
          data: [
            { id: 'u2', name: 'Sipho' },
            { id: 'u3', name: 'Lerato' },
          ],
        }),
      'POST /chat/rooms': () =>
        json({ data: { ...room, id: 'r9', kind: 'group', name: 'Soweto install' } }, 201),
      'GET /chat/rooms/r9/messages': () => json({ data: [] }),
      'POST /chat/rooms/r9/read': () => new Response(null, { status: 204 }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/chat', <ChatPage />), at('/chat/:roomId', <ChatPage />)], '/chat');

    await user.click(await screen.findByRole('button', { name: 'New chat' }));
    await user.click(await screen.findByLabelText('Sipho'));
    await user.click(screen.getByLabelText('Lerato'));
    await user.type(screen.getByLabelText('Group name'), 'Soweto install');
    await user.click(screen.getByRole('button', { name: 'Start group chat' }));
    await waitFor(() =>
      expect(seen.some((r) => r.method === 'POST' && r.url.endsWith('/chat/rooms'))).toBe(true),
    );
    const body = (await seen
      .find((r) => r.method === 'POST' && r.url.endsWith('/chat/rooms'))!
      .clone()
      .json()) as Record<string, unknown>;
    expect(body).toEqual({ kind: 'group', name: 'Soweto install', member_ids: ['u2', 'u3'] });
  });

  it('shows seen ticks, replies to a message and reacts with an emoji', async () => {
    const now = new Date().toISOString();
    const messages = [
      {
        id: 'm1',
        author_id: 'u2',
        mine: false,
        body: 'Is the router in?',
        deleted: false,
        edited: false,
        created_at: now,
        reactions: [],
      },
      {
        id: 'm2',
        author_id: 'u1',
        mine: true,
        body: 'Yes, arrived at 10',
        deleted: false,
        edited: false,
        created_at: now,
        reply_to: { id: 'm1', author_id: 'u2', body: 'Is the router in?' },
        reactions: [{ emoji: '👍', count: 1, mine: false, names: ['Sipho'] }],
      },
    ];
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /realtime': () =>
        json({ enabled: false, key: null, host: 'g', port: 443, scheme: 'https' }),
      'GET /chat/rooms': () =>
        json({
          data: [
            {
              ...room,
              unread: 0,
              last_message: { body: 'Yes, arrived at 10', author: null, mine: true, at: now },
            },
          ],
        }),
      'GET /chat/rooms/r1/messages': () =>
        json({
          data: messages,
          reads: [{ user_id: 'u2', last_read_at: new Date(Date.now() + 1000).toISOString() }],
        }),
      'POST /chat/rooms/r1/read': () => new Response(null, { status: 204 }),
      'POST /chat/rooms/r1/messages': () => json({ data: messages[0] }, 201),
      'POST /chat/messages/m1/reactions': () => json({ on: true }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/chat/:roomId', <ChatPage />)], '/chat/r1');

    expect(await screen.findByLabelText('Seen')).toBeInTheDocument();
    expect(screen.getByLabelText('👍 1')).toBeInTheDocument();
    expect(screen.getAllByText('Is the router in?')).toHaveLength(2); // the message and the quote in the reply

    await user.click(screen.getAllByRole('button', { name: 'Reply' })[0]!);
    expect(screen.getByText('Replying to Sipho')).toBeInTheDocument();
    await user.type(screen.getByLabelText('Message'), 'On my way{Enter}');
    await waitFor(() =>
      expect(seen.some((r) => r.method === 'POST' && r.url.endsWith('/messages'))).toBe(true),
    );
    const body = (await seen
      .find((r) => r.method === 'POST' && r.url.endsWith('/messages'))!
      .clone()
      .json()) as Record<string, unknown>;
    expect(body).toEqual({ body: 'On my way', reply_to_id: 'm1' });

    await user.click(screen.getAllByRole('button', { name: 'React' })[0]!);
    await user.click(screen.getByRole('button', { name: 'React 🎉' }));
    await waitFor(() =>
      expect(seen.some((r) => r.url.endsWith('/chat/messages/m1/reactions'))).toBe(true),
    );
  });
});

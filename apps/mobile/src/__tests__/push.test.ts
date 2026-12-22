import type { ApiClient } from '@uwh/api-client';
import { routeFor } from '@/lib/push';
import { messages, react, seenByAll, send } from '@/lib/chat';

jest.mock('expo-notifications', () => ({}));
jest.mock('expo-constants', () => ({ expoConfig: { extra: {} } }));

describe('push and chat on the phone', () => {
  it('opens the right screen when a notification is tapped', () => {
    expect(routeFor({ type: 'chat', room_id: 'r1' })).toBe('/chat/r1');
    expect(
      routeFor({ type: 'job', url: 'https://g.example/jobs/0190f5a8-0000-7000-8000-000000000001' }),
    ).toBe('/jobs/0190f5a8-0000-7000-8000-000000000001');
    expect(
      routeFor({
        type: 'inbox',
        url: 'https://g.example/inbox/0190f5a8-0000-7000-8000-000000000002',
      }),
    ).toBe('/inbox/0190f5a8-0000-7000-8000-000000000002');
    expect(routeFor({ type: 'job', url: 'https://evil.example/x' })).toBeNull();
  });

  it('loads and sends chat messages', async () => {
    const GET = jest.fn(async () => ({
      data: {
        data: [{ id: 'm1', body: 'hi', mine: false }],
        reads: [{ user_id: 'u2', last_read_at: '2026-12-22T10:00:00Z' }],
      },
    }));
    const page = await messages({ GET } as unknown as ApiClient, 'r1');
    expect(page.items).toHaveLength(1);
    expect(page.reads).toHaveLength(1);
    const POST = jest.fn(async () => ({ error: undefined }));
    expect(await send({ POST } as unknown as ApiClient, 'r1', 'Yes')).toBe(true);
    expect(POST).toHaveBeenCalledWith('/chat/rooms/{room}/messages', {
      params: { path: { room: 'r1' } },
      body: { body: 'Yes' },
    });
    await send({ POST } as unknown as ApiClient, 'r1', 'On my way', 'm1');
    expect(POST).toHaveBeenLastCalledWith('/chat/rooms/{room}/messages', {
      params: { path: { room: 'r1' } },
      body: { body: 'On my way', reply_to_id: 'm1' },
    });
    expect(await react({ POST } as unknown as ApiClient, 'm1', '👍')).toBe(true);
  });

  it('shows two ticks only once everyone else has read the message', () => {
    const m = {
      id: 'm1',
      author_id: 'u1',
      mine: true,
      body: 'x',
      deleted: false,
      created_at: '2026-12-22T09:00:00Z',
    };
    const late = { user_id: 'u2', last_read_at: '2026-12-22T09:05:00Z' };
    const early = { user_id: 'u3', last_read_at: '2026-12-22T08:00:00Z' };
    expect(seenByAll(m, [late], 1)).toBe(true);
    expect(seenByAll(m, [late, early], 2)).toBe(false);
  });
});

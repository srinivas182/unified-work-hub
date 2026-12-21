import type { ApiClient } from '@uwh/api-client';
import { routeFor } from '@/lib/push';
import { messages, send } from '@/lib/chat';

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
    const GET = jest.fn(async () => ({ data: { data: [{ id: 'm1', body: 'hi', mine: false }] } }));
    expect(await messages({ GET } as unknown as ApiClient, 'r1')).toHaveLength(1);
    const POST = jest.fn(async () => ({ error: undefined }));
    expect(await send({ POST } as unknown as ApiClient, 'r1', 'Yes')).toBe(true);
    expect(POST).toHaveBeenCalledWith('/chat/rooms/{room}/messages', {
      params: { path: { room: 'r1' } },
      body: { body: 'Yes' },
    });
  });
});

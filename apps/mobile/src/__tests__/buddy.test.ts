import type { ApiClient } from '@uwh/api-client';
import { decide, persona, say, waitingPlan } from '@/lib/buddy';

const plan = {
  id: 'p1',
  status: 'waiting',
  summary: 'Tick off',
  steps: [{ label: 'Change or finish a task', summary: 'Tick off Run the cable', details: [] }],
};

describe('My Buddy on the phone (Sprint 47B-3)', () => {
  it('sends from the phone, shows the waiting draft, and confirms it', async () => {
    const convo = { id: 'c1', messages: [{ id: 'm1', role: 'buddy', text: 'OK?', plan }] };
    const POST = jest.fn(async () => ({ response: { ok: true }, data: { data: convo } }));
    const GET = jest.fn(async () => ({
      data: { data: { persona: { name: 'Ekasi Helper', nickname: null } } },
    }));
    const api = { GET, POST } as unknown as ApiClient;

    expect((await persona(api))?.name).toBe('Ekasi Helper');
    const r = await say(api, ' I finished the cable ', null);
    expect(POST).toHaveBeenCalledWith('/buddy/messages', {
      body: { text: 'I finished the cable', conversation_id: null, channel: 'phone' },
    });
    expect(waitingPlan(r.conversation)?.id).toBe('p1');
    await decide(api, 'p1', true);
    expect(POST).toHaveBeenLastCalledWith('/buddy/plans/{plan}/confirm', {
      params: { path: { plan: 'p1' } },
    });
  });

  it('explains when there is no signal, and asks for words first', async () => {
    const api = {
      POST: jest.fn(async () => {
        throw new Error('offline');
      }),
    } as unknown as ApiClient;
    expect((await say(api, '  ', null)).error).toContain('Type or say');
    expect((await say(api, 'Hi', null)).error).toContain('signal');
  });
});

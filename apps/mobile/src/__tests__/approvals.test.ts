import type { ApiClient } from '@uwh/api-client';
import { decide, waitingForMe } from '@/lib/approvals';

describe('approvals on the phone', () => {
  it('lists what is waiting and sends the answer', async () => {
    const GET = jest.fn(async () => ({
      data: {
        data: [
          {
            id: 'a1',
            title: 'Quote',
            amount_text: 'R185 000,00',
            subject_type: 'quote',
            requested_by: { name: 'Sipho' },
            step_name: 'Group owner',
          },
        ],
      },
    }));
    const POST = jest.fn(async () => ({ response: { ok: true } }));
    const api = { GET, POST } as unknown as ApiClient;
    expect((await waitingForMe(api))[0]!.amount_text).toBe('R185 000,00');
    expect(await decide(api, 'a1', 'reject', 'Too much')).toBeNull();
    expect(POST).toHaveBeenCalledWith('/approvals/{approval}/decide', {
      params: { path: { approval: 'a1' } },
      body: { decision: 'reject', comment: 'Too much' },
    });
  });

  it('explains when it did not work', async () => {
    const POST = jest.fn(async () => ({
      response: { ok: false },
      error: { detail: 'This was already answered. Nothing more to do.' },
    }));
    expect(await decide({ POST } as unknown as ApiClient, 'a1', 'approve')).toBe(
      'This was already answered. Nothing more to do.',
    );
  });
});

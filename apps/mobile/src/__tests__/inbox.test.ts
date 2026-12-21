import type { ApiClient } from '@uwh/api-client';
import { myEmails, reply, takeIt, who } from '@/lib/inbox';

const email = (id: string, at: string) => ({
  id,
  subject: 'Printer offline',
  status: 'open',
  contact: { email: 'thandi@client.co.za', name: null },
  assignee: null,
  job_id: null,
  last_message_at: at,
});

describe('inbox on the phone', () => {
  it('lists my emails and nobody’s emails, newest first', async () => {
    const GET = jest.fn(async (_path: string, opts: { params: { query: { view: string } } }) => ({
      data: {
        data:
          opts.params.query.view === 'mine'
            ? [email('a', '2026-12-22T08:00:00Z')]
            : [email('b', '2026-12-22T09:00:00Z')],
      },
    }));
    const list = await myEmails({ GET } as unknown as ApiClient);
    expect(list.map((c) => c.id)).toEqual(['b', 'a']);
    expect(who(list[0]!.contact)).toBe('thandi@client.co.za');
  });

  it('takes an email as the signed-in person', async () => {
    const PATCH = jest.fn(async () => ({ error: undefined }));
    const GET = jest.fn(async () => ({ data: { data: { user: { id: 'u1' } } } }));
    expect(await takeIt({ GET, PATCH } as unknown as ApiClient, 'c1')).toBe(true);
    expect(PATCH).toHaveBeenCalledWith('/inbox/conversations/{conversation}', {
      params: { path: { conversation: 'c1' } },
      body: { assignee_id: 'u1' },
    });
  });

  it('says when something new arrived before a reply was sent', async () => {
    const POST = jest.fn(async () => ({ error: { status: 409 }, response: { status: 409 } }));
    expect(await reply({ POST } as unknown as ApiClient, 'c1', 'Hi', 'm1')).toBe('new');
    const ok = jest.fn(async () => ({ error: undefined, response: { status: 201 } }));
    expect(await reply({ POST: ok } as unknown as ApiClient, 'c1', 'Hi', 'm1')).toBe('sent');
  });
});

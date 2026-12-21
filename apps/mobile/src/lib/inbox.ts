import type { ApiClient } from '@uwh/api-client';

/** An email thread as the phone lists it (GET /inbox/conversations). */
export interface Conversation {
  id: string;
  subject: string;
  status: 'open' | 'waiting' | 'closed';
  contact: { email: string | null; name: string | null };
  assignee: { id: string; name: string | null } | null;
  job_id: string | null;
  last_message_at: string | null;
}

export interface ConversationDetail extends Conversation {
  job: { id: string; reference: string; status_name: string } | null;
  can: { reply: boolean; assign: boolean };
  mailbox: { sends_from: string } | null;
  messages: {
    id: string;
    direction: 'in' | 'out';
    from: { email: string; name: string | null };
    text: string | null;
    sent_by: { name: string | null } | null;
    delivery: string;
    sent_at: string;
  }[];
}

export function who(p: { email: string | null; name: string | null }): string {
  return p.name ?? p.email ?? 'Unknown sender';
}

/** Open emails that are mine or nobody's yet, newest first. */
export async function myEmails(api: ApiClient): Promise<Conversation[]> {
  const get = async (view: 'mine' | 'unassigned') => {
    const { data } = await api
      .GET('/inbox/conversations', { params: { query: { view, status: 'open' } as never } })
      .catch(() => ({ data: undefined }));
    return data ? (data as unknown as { data: Conversation[] }).data : [];
  };
  const [mine, nobody] = await Promise.all([get('mine'), get('unassigned')]);
  return [...mine, ...nobody].sort((a, b) =>
    (b.last_message_at ?? '').localeCompare(a.last_message_at ?? ''),
  );
}

export async function conversation(api: ApiClient, id: string): Promise<ConversationDetail | null> {
  const { data } = await api
    .GET('/inbox/conversations/{conversation}', { params: { path: { conversation: id } } })
    .catch(() => ({ data: undefined }));
  return data ? (data as unknown as { data: ConversationDetail }).data : null;
}

/** Gives the email to the signed-in person. */
export async function takeIt(api: ApiClient, id: string): Promise<boolean> {
  const me = await api.GET('/me').catch(() => ({ data: undefined }));
  const userId = (me.data as unknown as { data?: { user?: { id?: string } } } | undefined)?.data
    ?.user?.id;
  if (!userId) return false;
  const { error } = await api.PATCH('/inbox/conversations/{conversation}', {
    params: { path: { conversation: id } },
    body: { assignee_id: userId } as never,
  });
  return error === undefined;
}

/** Sends a reply; 'new' means something arrived since the screen loaded. */
export async function reply(
  api: ApiClient,
  id: string,
  body: string,
  seenMessageId: string | null,
): Promise<'sent' | 'new' | 'failed'> {
  const { error, response } = await api.POST('/inbox/conversations/{conversation}/replies', {
    params: { path: { conversation: id } },
    body: { body, seen_message_id: seenMessageId } as never,
  });
  if (error === undefined) return 'sent';
  return response.status === 409 ? 'new' : 'failed';
}

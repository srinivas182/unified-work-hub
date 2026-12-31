import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { emailDocument, inboxQuery } from '../../lib/inbox';
import { InboxPage } from './InboxPage';
import { InboxSettingsPage } from './InboxSettingsPage';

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
    companies: {
      c1: ['inbox.conversation.view', 'inbox.conversation.reply', 'inbox.mailbox.manage'],
    },
    guest_company_ids: [],
  },
};

const mailbox = {
  id: 'm1',
  company_id: 'c1',
  name: 'Support',
  kind: 'forwarding',
  address: 'gatsheni.k7p2x9q4m1ab@in.uwh.test',
  public_address: 'info@ekasi.co.za',
  status: 'active',
  last_synced_at: null,
  problem: null,
  sends_from: 'hello@uwh.test',
};

const summary = {
  id: 'cv1',
  company_id: 'c1',
  mailbox_id: 'm1',
  subject: 'Printer offline at reception',
  status: 'open',
  contact: { email: 'thandi@client.co.za', name: 'Thandi Mokoena' },
  assignee: null,
  job_id: null,
  message_count: 1,
  last_message_at: new Date().toISOString(),
};

const detail: Record<string, unknown> = {
  ...summary,
  mailbox,
  job: null,
  can: { reply: true, assign: false },
  messages: [
    {
      id: 'msg1',
      direction: 'in',
      from: { email: 'thandi@client.co.za', name: 'Thandi Mokoena' },
      to: [],
      cc: [],
      subject: 'Printer offline at reception',
      text: 'The printer is offline again.',
      html: null,
      sent_by: null,
      delivery: 'received',
      sent_at: new Date().toISOString(),
      attachments: [],
    },
  ],
};

describe('inbox helpers', () => {
  it('builds list queries and a locked-down frame for email HTML', () => {
    expect(inboxQuery({ view: 'mine', status: 'open', q: 'printer' })).toBe(
      'view=mine&status=open&q=printer',
    );
    const doc = emailDocument('<p>Hi</p>');
    expect(doc).toContain("default-src 'none'");
    expect(doc).toContain('<p>Hi</p>');
  });
});

describe('InboxPage', () => {
  it('starts a new email from one of the company addresses (57D)', async () => {
    let body: Record<string, unknown> = {};
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /inbox/mailboxes': () =>
        json({ data: [mailbox], providers: { microsoft: false, google: false } }),
      'GET /inbox/conversations': () => json({ data: [], next_cursor: null }),
      'POST /inbox/conversations': async (req: Request) => {
        body = (await req.json()) as Record<string, unknown>;
        return json({ data: { id: 'cv9' } }, 201);
      },
    });
    const user = userEvent.setup();
    renderRoutes(
      [at('/inbox', <InboxPage />), at('/inbox/:conversationId', <p>Opened</p>)],
      '/inbox',
    );
    await user.click(await screen.findByRole('button', { name: /New email/ }));
    const dialog = screen.getByRole('dialog', { name: 'New email' });
    expect(dialog).toHaveTextContent('Support (info@ekasi.co.za)');
    await user.type(screen.getByLabelText(/^To/), 'sizwe@khumalo.example');
    await user.type(screen.getByLabelText(/^Subject/), 'Your new switch');
    await user.type(screen.getByLabelText(/^Message/), 'It arrives on Monday.');
    await user.click(screen.getByRole('button', { name: 'Send' }));
    expect(await screen.findByText('Opened')).toBeInTheDocument();
    expect(body).toEqual({
      mailbox_id: 'm1',
      to: 'sizwe@khumalo.example',
      subject: 'Your new switch',
      body: 'It arrives on Monday.',
    });
  });

  it('shows faces and the latest words, and takes an email in one click', async () => {
    let row: Record<string, unknown> = {
      ...summary,
      channel: 'whatsapp',
      snippet: 'It still won’t print',
      last_from_us: false,
    };
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /inbox/mailboxes': () =>
        json({ data: [mailbox], providers: { microsoft: false, google: false } }),
      'GET /inbox/conversations': () => json({ data: [row], next_cursor: null }),
      'PATCH /inbox/conversations/cv1': () => {
        row = { ...row, assignee: { id: 'u1', name: 'Thandi' } };
        return json({ data: row });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/inbox', <InboxPage />)], '/inbox');
    expect(await screen.findByText('It still won’t print')).toBeTruthy();
    expect(screen.getByLabelText('WhatsApp')).toBeTruthy();
    expect(screen.getByRole('img', { name: 'Thandi Mokoena' })).toBeTruthy();
    await user.click(
      screen.getByRole('button', { name: 'Give “Printer offline at reception” to me' }),
    );
    await waitFor(() => expect(screen.getByRole('img', { name: 'Thandi' })).toBeTruthy());
    expect(seen.some((r) => r.method === 'PATCH')).toBe(true);
  });

  it('lists emails, opens one, takes it, makes a job and replies', async () => {
    let current: Record<string, unknown> = { ...detail };
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /inbox/mailboxes': () =>
        json({ data: [mailbox], providers: { microsoft: false, google: false } }),
      'GET /inbox/conversations': () => json({ data: [summary], next_cursor: null }),
      'GET /inbox/conversations/cv1': () => json({ data: current }),
      'PATCH /inbox/conversations/cv1': () => {
        current = { ...current, assignee: { id: 'u1', name: 'Thandi' } };
        return json({ data: current });
      },
      'POST /inbox/conversations/cv1/job': () => {
        current = {
          ...current,
          job: {
            id: 'j1',
            reference: 'EKA-1',
            title: 'x',
            status_name: 'To do',
            status_category: 'open',
          },
        };
        return json({ data: current.job }, 201);
      },
      'POST /inbox/conversations/cv1/replies': () =>
        json({ data: { id: 'r1', delivery: 'queued' } }, 201),
    });
    const user = userEvent.setup();
    renderRoutes(
      [at('/inbox', <InboxPage />), at('/inbox/:conversationId', <InboxPage />)],
      '/inbox',
    );

    await user.click(await screen.findByRole('link', { name: /Printer offline at reception/ }));
    expect(await screen.findByText('The printer is offline again.')).toBeInTheDocument();

    await user.click(await screen.findByRole('button', { name: 'I’ll take it' }));
    await waitFor(() => expect(seen.some((r) => r.method === 'PATCH')).toBe(true));

    await user.click(screen.getByRole('button', { name: 'Make a job' }));
    expect(await screen.findByRole('link', { name: 'EKA-1 · To do' })).toHaveAttribute(
      'href',
      '/jobs/j1',
    );

    await user.type(screen.getByLabelText(/Reply to Thandi Mokoena/), 'On our way.');
    await user.click(screen.getByRole('button', { name: 'Send' }));
    await waitFor(() => {
      const reply = seen.find((r) => r.url.endsWith('/replies'));
      expect(reply).toBeDefined();
    });
    const body = (await seen
      .find((r) => r.url.endsWith('/replies'))!
      .clone()
      .json()) as Record<string, unknown>;
    expect(body).toMatchObject({
      body: 'On our way.',
      seen_message_id: 'msg1',
      status: 'waiting',
      send_anyway: false,
    });
  });

  it('teaches what to do when there are no mailboxes', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /inbox/mailboxes': () =>
        json({ data: [], providers: { microsoft: false, google: false } }),
      'GET /inbox/conversations': () => json({ data: [], next_cursor: null }),
    });
    renderRoutes([at('/inbox', <InboxPage />)], '/inbox');
    expect(await screen.findByText('No mailboxes yet')).toBeInTheDocument();
    expect(await screen.findByRole('button', { name: 'Add a mailbox' })).toBeInTheDocument();
  });
});

describe('WhatsApp after 24 hours', () => {
  it('offers approved templates instead of free text, and sends one with its values', async () => {
    const wa = {
      ...detail,
      channel: 'whatsapp',
      contact: { email: null, phone: '+27821234567', name: 'Thandi Mokoena' },
      reply_window_closes_at: new Date(Date.now() - 3600_000).toISOString(),
    };
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /realtime': () =>
        json({ enabled: false, key: null, host: 'g', port: 443, scheme: 'https' }),
      'GET /inbox/mailboxes': () =>
        json({ data: [mailbox], providers: { microsoft: false, google: false } }),
      'GET /inbox/conversations': () => json({ data: [summary], next_cursor: null }),
      'GET /inbox/conversations/cv1': () => json({ data: wa }),
      'GET /inbox/mailboxes/m1/templates': () =>
        json({
          data: [
            {
              name: 'job_update',
              language: 'en',
              category: 'UTILITY',
              body: 'Your job {{1}} is now {{2}}.',
              variables: 2,
            },
          ],
        }),
      'POST /inbox/conversations/cv1/template': () =>
        json({ data: { id: 't1', delivery: 'queued' } }, 201),
    });
    const user = userEvent.setup();
    renderRoutes([at('/inbox/:conversationId', <InboxPage />)], '/inbox/cv1');

    expect(await screen.findByText(/only allows an approved template/)).toBeInTheDocument();
    expect(screen.queryByLabelText(/Reply to/)).not.toBeInTheDocument();
    await user.selectOptions(await screen.findByLabelText('Template'), 'job_update|en');
    await user.type(screen.getByLabelText('Value 1'), 'EKA-1');
    await user.type(screen.getByLabelText('Value 2'), 'Done');
    await user.click(screen.getByRole('button', { name: 'Send template' }));
    await waitFor(() => expect(seen.some((r) => r.url.endsWith('/template'))).toBe(true));
    const body = (await seen
      .find((r) => r.url.endsWith('/template'))!
      .clone()
      .json()) as Record<string, unknown>;
    expect(body).toEqual({ name: 'job_update', language: 'en', parameters: ['EKA-1', 'Done'] });
  });
});

describe('InboxSettingsPage', () => {
  it('adds a forwarding address and shows how to forward to it', async () => {
    let boxes: unknown[] = [];
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /inbox/mailboxes': () =>
        json({ data: boxes, providers: { microsoft: true, google: false } }),
      'POST /inbox/mailboxes': () => {
        boxes = [mailbox];
        return json({ data: mailbox }, 201);
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/settings/inbox', <InboxSettingsPage />)], '/settings/inbox?connect=done');

    expect(await screen.findByText(/Mailbox connected/)).toBeInTheDocument();
    expect(await screen.findByRole('button', { name: 'Connect Google' })).toBeDisabled();
    await user.type(screen.getByLabelText(/Address your customers write to/), 'info@ekasi.co.za');
    await user.click(screen.getByRole('button', { name: 'Get a forwarding address' }));

    expect(await screen.findByText(mailbox.address)).toBeInTheDocument();
    const body = (await seen
      .find((r) => r.method === 'POST' && r.url.endsWith('/inbox/mailboxes'))!
      .clone()
      .json()) as Record<string, unknown>;
    expect(body).toMatchObject({
      company_id: 'c1',
      name: 'Support',
      public_address: 'info@ekasi.co.za',
    });
  });

  it('inserts a saved reply with "/" and fills in the customer’s first name', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /inbox/mailboxes': () =>
        json({ data: [mailbox], providers: { microsoft: false, google: false } }),
      'GET /inbox/conversations': () => json({ data: [summary], next_cursor: null }),
      'GET /inbox/conversations/cv1': () => json({ data: detail }),
      'GET /inbox/saved-replies': () =>
        json({
          data: [
            {
              id: 's1',
              company_id: 'c1',
              shortcut: 'thanks',
              title: 'Thanks, on it',
              body: 'Hi {first_name}, we’re on it.',
              times_used: 4,
            },
            {
              id: 's2',
              company_id: null,
              shortcut: 'hours',
              title: 'Opening hours',
              body: 'We’re open 8–5.',
              times_used: 1,
            },
          ],
          placeholders: [],
        }),
      'POST /inbox/saved-replies/s1/used': () => new Response(null, { status: 204 }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/inbox/:conversationId', <InboxPage />)], '/inbox/cv1');

    const box = await screen.findByLabelText(/Reply to/);
    await user.type(box, '/than');
    expect(await screen.findByRole('listbox', { name: 'Saved replies' })).toBeInTheDocument();
    await user.keyboard('{Enter}');
    expect((box as HTMLTextAreaElement).value).toBe('Hi Thandi, we’re on it.');
    await waitFor(() =>
      expect(seen.some((r) => r.url.endsWith('/saved-replies/s1/used'))).toBe(true),
    );
  });

  it('moves between emails with j and k and shows the shortcuts with ?', async () => {
    const second = { ...summary, id: 'cv2', subject: 'Wi-Fi slow' };
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /inbox/mailboxes': () =>
        json({ data: [mailbox], providers: { microsoft: false, google: false } }),
      'GET /inbox/conversations': () => json({ data: [summary, second], next_cursor: null }),
      'GET /inbox/conversations/cv1': () => json({ data: detail }),
      'GET /inbox/conversations/cv2': () => json({ data: { ...detail, ...second } }),
      'GET /inbox/saved-replies': () => json({ data: [], placeholders: [] }),
    });
    const user = userEvent.setup();
    const { router } = renderRoutes(
      [at('/inbox', <InboxPage />), at('/inbox/:conversationId', <InboxPage />)],
      '/inbox/cv1',
    );
    await screen.findByText('The printer is offline again.');
    await user.keyboard('j');
    await waitFor(() => expect(router.state.location.pathname).toBe('/inbox/cv2'));
    await user.keyboard('k');
    await waitFor(() => expect(router.state.location.pathname).toBe('/inbox/cv1'));
    await user.keyboard('?');
    expect(screen.getByRole('dialog', { name: 'Keyboard shortcuts' })).toBeInTheDocument();
  });

  it('puts a message on the sales board after the person checks the AI suggestion', async () => {
    const seller = {
      ...me,
      permissions: {
        ...me.permissions,
        companies: { c1: [...me.permissions.companies.c1, 'sales.deal.manage'] },
      },
    };
    const seen = mockApi({
      'GET /me': () => json({ data: seller }),
      'GET /realtime': () =>
        json({ enabled: false, key: null, host: 'g', port: 443, scheme: 'https' }),
      'GET /inbox/mailboxes': () =>
        json({ data: [mailbox], providers: { microsoft: false, google: false } }),
      'GET /inbox/conversations': () => json({ data: [summary], next_cursor: null }),
      'GET /inbox/conversations/cv1': () => json({ data: { ...detail, deal_id: null } }),
      'GET /inbox/conversations/cv1/lead-draft': () =>
        json({
          data: {
            title: 'CCTV for the warehouse',
            client_name: 'Bara Logistics',
            value_minor: 3800000,
            from_ai: true,
            company_id: 'c1',
          },
        }),
      'POST /inbox/conversations/cv1/lead': () =>
        json({ data: { id: 'd1', title: 'CCTV for the warehouse', client_id: 'cl1' } }, 201),
    });
    const user = userEvent.setup();
    renderRoutes([at('/inbox/:conversationId', <InboxPage />)], '/inbox/cv1');
    await user.click(await screen.findByRole('button', { name: /Make a lead/ }));
    expect(await screen.findByText(/Suggested by AI from the message/)).toBeInTheDocument();
    const value = screen.getByLabelText(/Value/);
    expect((value as HTMLInputElement).value).toBe('38000');
    await user.clear(value);
    await user.type(value, '42000');
    await user.click(screen.getByRole('button', { name: 'Add lead' }));
    await waitFor(() => expect(seen.some((r) => r.method === 'POST')).toBe(true));
    expect(
      await seen
        .find((r) => r.method === 'POST')!
        .clone()
        .json(),
    ).toEqual({
      company_id: null,
      title: 'CCTV for the warehouse',
      client_name: 'Bara Logistics',
      value_minor: 4200000,
    });
  });

  it('warns about a phishing email in plain words and reports it for everyone (54B)', async () => {
    let reported = false;
    const phishy = () => ({
      ...detail,
      messages: [
        {
          ...(detail.messages as Record<string, unknown>[])[0],
          from: { email: 'alerts@fnb-secure.com', name: 'FNB Fraud Desk' },
          safety: reported
            ? []
            : [
                {
                  kind: 'lookalike_brand',
                  text: 'The address fnb-secure.com looks like FNB, but it isn’t theirs.',
                },
                {
                  kind: 'link_mismatch',
                  text: 'A link shows fnb.co.za but goes to collect-payments.ru.',
                },
              ],
          reported,
        },
      ],
    });
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /inbox/mailboxes': () =>
        json({ data: [mailbox], providers: { microsoft: false, google: false } }),
      'GET /inbox/conversations': () => json({ data: [summary], next_cursor: null }),
      'GET /inbox/conversations/cv1': () => json({ data: phishy() }),
      'POST /inbox/conversations/cv1/messages/msg1/report-phishing': () => {
        reported = true;
        return json({ status: 'reported' });
      },
    });
    renderRoutes([at('/inbox/:conversationId', <InboxPage />)], '/inbox/cv1');
    const alert = await screen.findByRole('alert', { name: '' });
    expect(alert).toHaveTextContent('Be careful with this email');
    expect(alert).toHaveTextContent(
      'The address fnb-secure.com looks like FNB, but it isn’t theirs.',
    );
    expect(alert).toHaveTextContent('A link shows fnb.co.za but goes to collect-payments.ru.');
    await userEvent.click(screen.getByRole('button', { name: 'Report phishing' }));
    expect(await screen.findByText(/Reported as phishing/)).toBeInTheDocument();
    expect(seen.some((r) => r.url.endsWith('/report-phishing'))).toBe(true);
  });

  it('shows Possible spam with Not spam and Block sender (57G)', async () => {
    vi.stubGlobal('confirm', () => true);
    let status = 'spam';
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /inbox/mailboxes': () =>
        json({ data: [mailbox], providers: { microsoft: false, google: false } }),
      'GET /inbox/conversations': () => json({ data: [], next_cursor: null }),
      'GET /inbox/conversations/cv1': () => json({ data: { ...detail, status } }),
      'POST /inbox/conversations/cv1/block-sender': () =>
        json({ data: { id: 'b1', address: 'thandi@client.co.za', company_id: 'c1' } }, 201),
      'PATCH /inbox/conversations/cv1': () => {
        status = 'open';
        return json({ data: { ...summary, status } });
      },
    });
    renderRoutes([at('/inbox/:conversationId', <InboxPage />)], '/inbox/cv1');
    expect(await screen.findByText('This is in Possible spam')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Block sender' }));
    await waitFor(() => expect(seen.some((r) => r.url.endsWith('/block-sender'))).toBe(true));
    await userEvent.click(screen.getByRole('button', { name: 'Not spam' }));
    await waitFor(() =>
      expect(screen.queryByText('This is in Possible spam')).not.toBeInTheDocument(),
    );
    expect(screen.getAllByRole('option', { name: 'Possible spam' }).length).toBeGreaterThan(0);
  });
});

describe('InboxSettingsPage spam protection (57G)', () => {
  it('makes an address hard to guess and lists blocked senders to unblock', async () => {
    vi.stubGlobal('confirm', () => true);
    let address = mailbox.address.replace('.k7p2x9q4m1ab', '');
    let blocked = [
      {
        id: 'b1',
        address: '@cheap-deals.example',
        whole_domain: true,
        company_id: 'c1',
        times_blocked: 3,
      },
    ];
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /inbox/mailboxes': () =>
        json({ data: [{ ...mailbox, address }], providers: { microsoft: false, google: false } }),
      'GET /inbox/saved-replies': () => json({ data: [] }),
      'GET /inbox/blocked-senders': () => json({ data: blocked }),
      'POST /inbox/mailboxes/m1/new-address': () => {
        address = 'gatsheni-k7m2qx@in.uwh.test';
        return json({ data: { ...mailbox, address } });
      },
      'DELETE /inbox/blocked-senders/b1': () => {
        blocked = [];
        return new Response(null, { status: 204 });
      },
    });
    renderRoutes([at('/settings/inbox', <InboxSettingsPage />)], '/settings/inbox');
    expect(await screen.findByText('Everyone at cheap-deals.example')).toBeInTheDocument();
    expect(screen.getByText(/3 emails stopped/)).toBeInTheDocument();
    await userEvent.click(await screen.findByRole('button', { name: 'Make it hard to guess' }));
    expect(await screen.findByText('gatsheni-k7m2qx@in.uwh.test')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Easy-to-read address' })).toBeInTheDocument();
    const post = seen.find((r) => r.url.endsWith('/new-address'));
    expect(await post?.clone().json()).toEqual({ hard_to_guess: true });
    await userEvent.click(screen.getByRole('button', { name: 'Unblock' }));
    expect(await screen.findByText('Nobody is blocked.')).toBeInTheDocument();
  });
});

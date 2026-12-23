import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { blocks, type Article } from '../../lib/articles';
import { ArticleEditor } from './ArticlesPage';
import { HelpArticlePage, HelpPage } from './HelpPages';
import { TicketArticles } from './TicketArticles';

afterEach(() => vi.unstubAllGlobals());

const article = (over: Partial<Article> = {}): Article => ({
  id: 'a1',
  company_id: 'c1',
  status: 'draft',
  title: 'Why won’t older laptops join the new Wi-Fi?',
  summary: 'Update the Wi-Fi driver, then forget and rejoin the network.',
  drafted_by_ai: true,
  published_at: null,
  updated_at: '2027-03-01T08:00:00Z',
  views: 0,
  helpful_yes: 0,
  helpful_no: 0,
  body: '## How to fix it\n1. Restart the laptop\n2. Forget the network\n- Ask us if it still fails',
  tickets: [{ id: 'j1', reference: 'EKA-71', title: 'Laptop won’t join Wi-Fi' }],
  can_publish: true,
  ...over,
});

describe('article text', () => {
  it('reads headings, steps and bullets, and never treats text as HTML', () => {
    expect(blocks('## Fix\n1. One\n2. Two\n\n<b>x</b> here\n- a')).toEqual([
      { kind: 'h', text: 'Fix' },
      { kind: 'ol', items: ['One', 'Two'] },
      { kind: 'p', text: '<b>x</b> here' },
      { kind: 'ul', items: ['a'] },
    ]);
  });
});

describe('checking an AI draft', () => {
  it('says it was drafted by AI, shows the client view, and publishes only when a person presses it', async () => {
    const calls: string[] = [];
    mockApi({
      'GET /clients': () => json({ data: [{ id: 'cl1', name: 'Umlazi Clinic' }] }),
      'GET /desk/articles/a1': () => json({ data: article() }),
      'PUT /desk/articles/a1': async (r) => {
        const b = (await r.json()) as { title: string };
        calls.push(`save:${b.title}`);
        return json({ data: article({ title: b.title }) });
      },
      'POST /desk/articles/a1/publish': () => {
        calls.push('publish');
        return json({
          data: article({ title: 'Older laptops and the new Wi-Fi', status: 'published' }),
        });
      },
    });
    renderRoutes([at('/desk/articles/:articleId', <ArticleEditor />)], '/desk/articles/a1');
    expect(await screen.findByText(/Drafted by AI from EKA-71/)).toBeInTheDocument();
    expect(screen.getByText('Restart the laptop')).toBeInTheDocument();
    const title = screen.getByLabelText(/Title/);
    await userEvent.clear(title);
    await userEvent.type(title, 'Older laptops and the new Wi-Fi');
    await userEvent.click(screen.getByRole('button', { name: /I’ve checked it: publish/ }));
    await waitFor(() => expect(calls).toEqual(['save:Older laptops and the new Wi-Fi', 'publish']));
    expect(await screen.findByText(/it’s on your help page now/)).toBeInTheDocument();
  });

  it('tells someone who can’t publish who does', async () => {
    mockApi({ 'GET /desk/articles/a1': () => json({ data: article({ can_publish: false }) }) });
    renderRoutes([at('/desk/articles/:articleId', <ArticleEditor />)], '/desk/articles/a1');
    expect(await screen.findByText('A supervisor or owner publishes it.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /publish/ })).toBeNull();
  });
});

describe('articles on a ticket', () => {
  it('suggests an article on an open ticket and sends its link to the client', async () => {
    let reply = '';
    mockApi({
      'GET /clients': () => json({ data: [{ id: 'cl1', name: 'Umlazi Clinic' }] }),
      'GET /desk/tickets/j2/articles': () =>
        json({
          data: {
            company_id: 'c1',
            fixed: false,
            drafted_id: null,
            articles: [{ id: 'a1', title: 'Older laptops and the new Wi-Fi', summary: null }],
          },
        }),
      'POST /desk/tickets/j2/reply': async (r) => {
        reply = ((await r.json()) as { body: string }).body;
        return json({ data: { job_id: 'j2', ticket: null } });
      },
    });
    renderRoutes([at('/t', <TicketArticles jobId="j2" canReply />)], '/t');
    await userEvent.click(await screen.findByRole('button', { name: 'Send it to the client' }));
    await waitFor(() =>
      expect(reply).toMatch(
        /This guide should help: Older laptops and the new Wi-Fi\n.*\/help\/c1\/a\/a1$/,
      ),
    );
  });

  it('offers to turn a fixed ticket into an article', async () => {
    mockApi({
      'GET /clients': () => json({ data: [{ id: 'cl1', name: 'Umlazi Clinic' }] }),
      'GET /desk/tickets/j1/articles': () =>
        json({ data: { company_id: 'c1', fixed: true, drafted_id: null, articles: [] } }),
    });
    renderRoutes([at('/t', <TicketArticles jobId="j1" canReply />)], '/t');
    expect(
      await screen.findByRole('button', { name: /Turn this fix into a help article/ }),
    ).toBeInTheDocument();
  });
});

describe('help page answers', () => {
  it('shows popular answers first and suggests matches as the client types their problem', async () => {
    mockApi({
      'GET /clients': () => json({ data: [{ id: 'cl1', name: 'Umlazi Clinic' }] }),
      'GET /help/c1': () =>
        json({
          data: {
            company: { id: 'c1', name: 'Ekasi iT Solutions' },
            articles: [{ id: 'a2', title: 'Reset your email password', summary: null }],
          },
        }),
      'GET /help/c1/articles': () =>
        json({
          data: {
            articles: [
              { id: 'a1', title: 'Older laptops and the new Wi-Fi', summary: 'Update the driver.' },
            ],
          },
        }),
    });
    renderRoutes([at('/help/:companyId', <HelpPage />)], '/help/c1');
    expect(await screen.findByText('Popular answers')).toBeInTheDocument();
    expect(screen.getByText('Reset your email password')).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText('What’s wrong'), 'laptop wifi');
    expect(
      await screen.findByText('Older laptops and the new Wi-Fi', {}, { timeout: 2000 }),
    ).toBeInTheDocument();
    expect(screen.getByText('These may answer your problem')).toBeInTheDocument();
  });

  it('asks whether it helped, and points to help when it didn’t', async () => {
    const votes: boolean[] = [];
    mockApi({
      'GET /clients': () => json({ data: [{ id: 'cl1', name: 'Umlazi Clinic' }] }),
      'GET /help/c1/articles/a1': () =>
        json({
          data: {
            company: { id: 'c1', name: 'Ekasi iT Solutions' },
            article: {
              title: 'Older laptops and the new Wi-Fi',
              summary: null,
              body: '1. Restart',
              updated_at: '2027-03-01T08:00:00Z',
            },
          },
        }),
      'POST /help/c1/articles/a1/vote': async (r) => {
        votes.push(((await r.json()) as { helpful: boolean }).helpful);
        return new Response(null, { status: 204 });
      },
    });
    renderRoutes([at('/help/:companyId/a/:articleId', <HelpArticlePage />)], '/help/c1/a/a1');
    await userEvent.click(await screen.findByRole('button', { name: /No, I still need help/ }));
    expect(await screen.findByRole('link', { name: /Ask for help/ })).toHaveAttribute(
      'href',
      '/help/c1',
    );
    await waitFor(() => expect(votes).toEqual([false]));
  });
});

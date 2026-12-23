import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { checkPhotos } from '../../lib/photos';
import { ArticlesPage } from './ArticlesPage';
import { ClientTicketPage } from './HelpPages';

// jsdom can't read File bytes inside a Request, so the photo form is checked at the sendForm call.
const formCalls = vi.hoisted(() => [] as { path: string; photos: number; body: string | null }[]);
vi.mock('../../lib/quotes', async (importOriginal) => {
  const real = await importOriginal<typeof import('../../lib/quotes')>();
  return {
    ...real,
    sendForm: vi.fn(async (path: string, body: FormData) => {
      formCalls.push({
        path,
        photos: body.getAll('photos[]').length,
        body: (body.get('body') as string | null) ?? null,
      });
      return {
        data: {
          id: 'j1',
          reference: 'EKA-9',
          title: 'Screen cracked',
          open: true,
          status: 'Open',
          can_rate: false,
          rating: null,
          rating_comment: null,
          messages: [
            {
              from: 'client',
              author: 'Kgosi',
              body: '',
              at: '2026-12-23T09:00:00Z',
              photos: [{ id: 'f2', name: 'back.png', url: 'https://files/back.png', image: true }],
            },
          ],
        },
      };
    }),
  };
});

afterEach(() => vi.unstubAllGlobals());

const photo = (name = 'screen.jpg', type = 'image/jpeg', size = 1000) =>
  new File([new Uint8Array(size)], name, { type });

describe('client photos', () => {
  it('accepts photos only, up to 5 and 8 MB each, and says why when not', () => {
    expect(checkPhotos([photo()])).toBeNull();
    expect(checkPhotos([photo('x.pdf', 'application/pdf')])).toMatch(/“x.pdf” can’t be added/);
    expect(checkPhotos(Array.from({ length: 6 }, () => photo()))).toBe('Add up to 5 photos.');
  });

  it('shows photos in the thread and sends a reply with only a photo', async () => {
    let sent = false;
    const ticket = (extra: object[] = []) => ({
      data: {
        id: 'j1',
        reference: 'EKA-9',
        title: 'Screen cracked',
        open: true,
        status: 'Open',
        can_rate: false,
        rating: null,
        rating_comment: null,
        messages: [
          {
            from: 'client',
            author: 'Kgosi',
            body: 'Screen cracked',
            at: '2026-12-23T08:00:00Z',
            photos: [
              { id: 'f1', name: 'screen.jpg', url: 'https://files/screen.jpg', image: true },
            ],
          },
          ...extra,
        ],
      },
    });
    mockApi({
      'GET /client-links/tok/tickets/j1': () => json(ticket()),
      'POST /client-links/tok/tickets/j1/reply': () => {
        sent = true;
        return json(
          ticket([
            {
              from: 'client',
              author: 'Kgosi',
              body: '',
              at: '2026-12-23T09:00:00Z',
              photos: [{ id: 'f2', name: 'back.png', url: 'https://files/back.png', image: true }],
            },
          ]),
        );
      },
    });
    renderRoutes([at('/help/t/:token/:jobId', <ClientTicketPage />)], '/help/t/tok/j1');
    expect(await screen.findByRole('link', { name: 'Open screen.jpg' })).toHaveAttribute(
      'href',
      'https://files/screen.jpg',
    );
    const send = screen.getByRole('button', { name: /Send/ });
    expect(send).toBeDisabled();
    await userEvent.upload(screen.getByLabelText('Photos'), photo('back.png', 'image/png'));
    expect(screen.getByRole('button', { name: 'Remove back.png' })).toBeInTheDocument();
    await userEvent.click(send);
    await waitFor(() =>
      expect(formCalls).toEqual([
        { path: 'client-links/tok/tickets/j1/reply', photos: 1, body: null },
      ]),
    );
    expect(sent).toBe(false);
    expect(await screen.findByRole('link', { name: 'Open back.png' })).toBeInTheDocument();
  });
});

describe('questions that keep coming back', () => {
  it('shows groups and drafts one article from all of them', async () => {
    let jobIds: string[] = [];
    mockApi({
      'GET /me': () =>
        json({
          data: {
            user: { id: 'u1', name: 'Muzi' },
            workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi' }] },
            permissions: {
              owner: false,
              group: [],
              companies: { c1: ['work.job.create', 'desk.article.publish'] },
              guest_company_ids: [],
            },
            memberships: [],
          },
        }),
      'GET /desk/articles': () => json({ data: { can_publish: true, articles: [] } }),
      'GET /desk/articles/repeats': () =>
        json({
          data: [
            {
              title: 'Laptop won’t connect to Wi-Fi',
              count: 3,
              tickets: [
                { id: 'j1', reference: 'EKA-1', title: 'a' },
                { id: 'j2', reference: 'EKA-4', title: 'b' },
                { id: 'j3', reference: 'EKA-7', title: 'c' },
              ],
            },
          ],
        }),
      'POST /desk/articles/from-tickets': async (r) => {
        jobIds = ((await r.json()) as { job_ids: string[] }).job_ids;
        return json({ data: { article: { id: 'a9' }, created: true } }, 201);
      },
    });
    renderRoutes(
      [at('/desk/articles', <ArticlesPage />), at('/desk/articles/:id', <p>editor</p>)],
      '/desk/articles',
    );
    expect(await screen.findByText('Asked 3 times: EKA-1, EKA-4, EKA-7')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Draft one article from these' }));
    await waitFor(() => expect(jobIds).toEqual(['j1', 'j2', 'j3']));
    expect(await screen.findByText('editor')).toBeInTheDocument();
  });
});

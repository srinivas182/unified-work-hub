import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { whatsAppLink, type Variation } from '../../lib/site';
import { JobSite } from './JobSite';
import { PublicSnagsPage, PublicVariationPage } from './PublicSitePages';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Sbu' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Zulu Builders' }] },
  memberships: [],
  permissions: { owner: true, group: [], companies: {}, guest_company_ids: [] },
};
const variation = (extra: Partial<Variation> = {}): Variation => ({
  id: 'v1',
  number: 1,
  title: 'Move the sink to the window wall',
  description: null,
  amount_minor: 1_250_000,
  extra_days: 2,
  status: 'draft',
  photos: [],
  sent_at: null,
  decided_at: null,
  decided_by: null,
  note: null,
  invoiced: false,
  invoice_id: null,
  ...extra,
});

describe('variations', () => {
  it('opens WhatsApp with the message ready, no template needed', () => {
    expect(whatsAppLink('Approve here: https://x/v/abc')).toBe(
      'https://wa.me/?text=Approve%20here%3A%20https%3A%2F%2Fx%2Fv%2Fabc',
    );
  });

  it('sends a variation and shows the WhatsApp link; approved ones go on an invoice', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /jobs/j1/variations': () =>
        json({
          data: {
            can_manage: true,
            can_invoice: true,
            approved_minor: 500_000,
            unbilled: 1,
            variations: [
              variation(),
              variation({
                id: 'v2',
                number: 2,
                title: 'Extra plug points',
                status: 'approved',
                decided_by: 'Priya Naidoo',
                amount_minor: 500_000,
              }),
            ],
          },
        }),
      'POST /variations/v1/send': () =>
        json({
          data: { url: 'https://x/v/abc', message: 'Zulu Builders: variation 1 … https://x/v/abc' },
        }),
    });
    renderRoutes([at('/jobs/j1', <JobSite job={{ id: 'j1', company_id: 'c1' }} />)], '/jobs/j1');
    expect(await screen.findByText(/1 not invoiced yet/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Put on an invoice/ })).toBeInTheDocument();
    expect(screen.getByText(/approved by Priya Naidoo/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /Send to the client/ }));
    expect(
      await screen.findByRole('link', { name: /Open WhatsApp with the message/ }),
    ).toHaveAttribute('href', expect.stringContaining('https://wa.me/?text=Zulu'));
  });
});

describe('safety inspections', () => {
  it('asks what is wrong for each failed item, which becomes a job', async () => {
    let sent: unknown = null;
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /jobs/j1/variations': () =>
        json({
          data: {
            can_manage: true,
            can_invoice: true,
            approved_minor: 0,
            unbilled: 0,
            variations: [],
          },
        }),
      'GET /jobs/j1/inspections': () =>
        json({
          data: {
            can_write: true,
            checklists: [
              { id: 'c1', name: 'Daily toolbox talk', items: ['PPE worn', 'Tools checked'] },
            ],
            inspections: [],
          },
        }),
      'POST /jobs/j1/inspections': async (r) => {
        sent = await r.json();
        return json({ data: {} }, 201);
      },
    });
    renderRoutes([at('/jobs/j1', <JobSite job={{ id: 'j1', company_id: 'c1' }} />)], '/jobs/j1');
    await userEvent.click(await screen.findByRole('tab', { name: /Safety/ }));
    await userEvent.click(await screen.findByRole('button', { name: /Daily toolbox talk/ }));
    await userEvent.click(screen.getByRole('button', { name: 'Tools checked: not okay' }));
    await userEvent.type(
      screen.getByLabelText('What’s wrong: Tools checked'),
      'Grinder guard missing',
    );
    await userEvent.click(screen.getByRole('button', { name: 'Save inspection' }));
    await waitFor(() =>
      expect(sent).toEqual({
        checklist_id: 'c1',
        results: [
          { item: 'PPE worn', result: 'pass' },
          { item: 'Tools checked', result: 'fail', note: 'Grinder guard missing' },
        ],
      }),
    );
  });
});

describe("the client's pages", () => {
  it('approves a variation with their name', async () => {
    let decided: unknown = null;
    let status = 'sent';
    mockApi({
      'GET /variation-links/abc': () =>
        json({
          data: {
            company: { name: 'Zulu Builders', color: '#b45309' },
            job: 'Naidoo kitchen extension',
            number: 1,
            title: 'Move the sink',
            description: null,
            amount_minor: 1_250_000,
            extra_days: 2,
            status,
            photos: [],
            decided_by: status === 'approved' ? 'Priya Naidoo' : null,
            note: null,
            approved_so_far_minor: 0,
          },
        }),
      'POST /variation-links/abc/decide': async (r) => {
        decided = await r.json();
        status = 'approved';
        return json({ data: { status } });
      },
    });
    renderRoutes([at('/v/:token', <PublicVariationPage />)], '/v/abc');
    const approve = await screen.findByRole('button', { name: /^Approve R/ });
    expect(approve).toBeDisabled();
    expect(screen.getByText(/adds 2 days to the work/)).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText('Your name'), 'Priya Naidoo');
    await userEvent.click(approve);
    expect(await screen.findByText(/Approved by Priya Naidoo/)).toBeInTheDocument();
    expect(decided).toEqual({ decision: 'approve', name: 'Priya Naidoo', note: null });
  });

  it('only lets the client sign off once every snag is fixed', async () => {
    mockApi({
      'GET /snag-links/s1': () =>
        json({
          data: {
            company: { name: 'Zulu Builders', color: '#b45309' },
            job: 'Naidoo kitchen extension',
            signed: null,
            snags: [
              {
                number: 1,
                title: 'Chipped tile',
                location: 'Kitchen',
                status: 'open',
                before: null,
                after: null,
              },
            ],
          },
        }),
    });
    renderRoutes([at('/snags/:token', <PublicSnagsPage />)], '/snags/s1');
    expect(await screen.findByText('1 still being fixed.')).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText('Your name'), 'Priya');
    expect(
      within(screen.getByRole('main')).getByRole('button', { name: 'Sign off the list' }),
    ).toBeDisabled();
  });
});

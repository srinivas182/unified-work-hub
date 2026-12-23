import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { JobCost } from './JobCost';
import { RatesPage } from './RatesPage';
import type { JobCost as Cost } from '../../lib/costing';

afterEach(() => vi.unstubAllGlobals());

const me = (perms: string[]) => ({
  user: { id: 'u1', name: 'Muzi' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: { owner: false, group: [], companies: { c1: perms }, guest_company_ids: [] },
});

const cost = (over: Partial<Cost> = {}): Cost => ({
  job_id: 'p1',
  jobs: 3,
  budget: { minor: 2000000, minutes: 6000, alert_percent: 80 },
  state: 'amber',
  used_percent: 90,
  hours_percent: 40,
  labour: { minutes: 2400, minor: 800000, missing_rates: false },
  purchases: { spent_minor: 600000, committed_minor: 400000 },
  total_minor: 1400000,
  forecast_minor: 1800000,
  billable: { minutes: 330, minor: 247500, missing_rates: false },
  invoiced_minutes: 0,
  people: [],
  client: true,
  can: { rates: true, invoice: true },
  ...over,
});

const page = <JobCost job={{ id: 'p1', company_id: 'c1' }} />;

describe('job cost', () => {
  it('shows cost against budget in plain words and saves a budget in rand and hours', async () => {
    let body: unknown;
    mockApi({
      'GET /me': () => json({ data: me(['time.cost.view']) }),
      'GET /time/jobs/p1/cost': () => json({ data: cost() }),
      'PUT /time/jobs/p1/budget': async (r) => {
        body = await r.json();
        return json({
          data: cost({
            budget: { minor: 2500000, minutes: 6000, alert_percent: 85 },
            state: 'ok',
            used_percent: 72,
          }),
        });
      },
    });
    renderRoutes([at('/jobs/p1', page)], '/jobs/p1');
    expect(await screen.findByText('Close to budget · 90%')).toBeInTheDocument();
    expect(screen.getByText('R 14 000')).toBeInTheDocument();
    expect(screen.getByText(/R 4 000 more on order/)).toBeInTheDocument();
    expect(screen.getByText(/this project and its 2 jobs/)).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Change budget' }));
    const money = screen.getByLabelText('Budget in rand');
    await userEvent.clear(money);
    await userEvent.type(money, '25 000');
    await userEvent.selectOptions(screen.getByLabelText('Warn me at'), '85');
    await userEvent.click(screen.getByRole('button', { name: 'Save' }));
    await waitFor(() =>
      expect(body).toEqual({ budget_minor: 2500000, budget_minutes: 6000, alert_percent: 85 }),
    );
    expect(await screen.findByText('On budget · 72%')).toBeInTheDocument();
  });

  it('puts billable hours on a draft invoice and opens it', async () => {
    mockApi({
      'GET /me': () => json({ data: me(['time.cost.view']) }),
      'GET /time/jobs/p1/cost': () => json({ data: cost() }),
      'POST /time/jobs/p1/invoice': () =>
        json({ data: { invoice_id: 'inv1', minutes: 330, total_minor: 247500 } }, 201),
    });
    renderRoutes([at('/jobs/p1', page), at('/invoices/:id', <p>Invoice editor</p>)], '/jobs/p1');
    expect(await screen.findByText(/billable, not invoiced yet · R 2 475/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /Put on a draft invoice/ }));
    expect(await screen.findByText('Invoice editor')).toBeInTheDocument();
  });

  it('stays hidden for people who can’t see costs', async () => {
    mockApi({ 'GET /me': () => json({ data: me(['time.entry.log']) }) });
    renderRoutes(
      [
        at(
          '/jobs/p1',
          <div>
            {page}
            <p>Job</p>
          </div>,
        ),
      ],
      '/jobs/p1',
    );
    expect(await screen.findByText('Job')).toBeInTheDocument();
    expect(screen.queryByRole('region', { name: 'Cost and budget' })).not.toBeInTheDocument();
  });
});

describe('rates', () => {
  it('saves a person’s bill rate and says old hours keep theirs', async () => {
    let body: unknown;
    const rates = {
      company_id: 'c1',
      default: { cost_rate_minor: 25000, bill_rate_minor: 45000 },
      people: [
        { user: { id: 'u2', name: 'Thabo' }, cost_rate_minor: 20000, bill_rate_minor: null },
      ],
    };
    mockApi({
      'GET /me': () => json({ data: me(['time.rates.manage']) }),
      'GET /time/rates': () => json({ data: rates }),
      'PUT /time/rates': async (r) => {
        body = await r.json();
        return json({
          data: { ...rates, people: [{ ...rates.people[0], bill_rate_minor: 50000 }] },
        });
      },
    });
    renderRoutes([at('/time/rates', <RatesPage />)], '/time/rates');
    const bill = await screen.findByLabelText('Bill rate per hour for Thabo');
    expect(bill).toHaveAttribute('placeholder', '450 (default)');
    await userEvent.type(bill, '500{Enter}');
    await waitFor(() =>
      expect(body).toEqual({
        company_id: 'c1',
        user_id: 'u2',
        cost_rate_minor: 20000,
        bill_rate_minor: 50000,
      }),
    );
    expect(await screen.findByText(/hours already logged keep their rate/)).toBeInTheDocument();
  });
});

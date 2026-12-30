import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { niceDate, STARTERS, stateLine, type ContractDetail } from '../../lib/contracts';
import { ContractDialog } from './ContractDialog';
import { ContractPage } from './ContractPage';
import { ContractsPage } from './ContractsPage';

afterEach(() => vi.unstubAllGlobals());

const lease: ContractDetail = {
  id: 'k1',
  company_id: 'c1',
  title: 'Office lease, Braamfontein',
  party_kind: 'supplier',
  client_id: null,
  party_name: 'Growthpoint',
  reference: null,
  starts_on: '2024-06-01',
  ends_on: '2027-05-31',
  notice_days: 60,
  alert_days: 30,
  decide_by: '2027-04-01',
  decide_left: 12,
  renewal: 'manual',
  renew_months: 12,
  value_minor: 3_600_000,
  value_period: 'month',
  yearly_minor: 43_200_000,
  owner_id: 'u1',
  owner: 'Muzi',
  status: 'active',
  job_id: 'j1',
  has_file: false,
  state: 'decide',
  notes: null,
  file: null,
  events: [
    {
      kind: 'alert',
      note: 'Ends on 31 May 2027: decide by 1 Apr 2027',
      at: '2027-03-02T04:40:00+00:00',
      by: 'Automatically',
    },
  ],
  can_manage: true,
};

describe('contract words', () => {
  it('says what needs doing in plain words', () => {
    expect(niceDate('2027-05-31')).toBe('31 May 2027');
    expect(stateLine(lease)).toEqual({ text: 'Decide by 1 Apr 2027 (in 12 days)', tone: 'warn' });
    expect(stateLine({ ...lease, state: 'overdue', decide_left: -2 }).text).toBe(
      'Decide now: notice date was 1 Apr 2027',
    );
    expect(stateLine({ ...lease, renewal: 'auto', notice_days: 0, state: 'ok' }).text).toBe(
      'Renews on its own on 31 May 2027',
    );
  });
});

describe('adding a contract', () => {
  it('works out the notice date as you type and lets you hear earlier', async () => {
    let sent: Record<string, unknown> | undefined;
    mockApi({
      'GET /companies/c1/assignable': () => json({ data: [{ id: 'u1', name: 'Muzi' }] }),
      'GET /leave/away': () => json({ data: {} }),
      'POST /contracts': async (r) => {
        sent = (await r.json()) as Record<string, unknown>;
        return json({ data: { ...lease, id: 'k2' } }, 201);
      },
    });
    const saved = vi.fn();
    renderRoutes(
      [
        at(
          '/',
          <ContractDialog
            companyId="c1"
            starter={STARTERS[0]}
            onClose={() => {}}
            onSaved={saved}
          />,
        ),
      ],
      '/',
    );
    await userEvent.type(screen.getByLabelText('Name'), 'Growthpoint');
    await userEvent.type(screen.getByLabelText('Starts'), '2024-06-01');
    await userEvent.type(screen.getByLabelText('Ends'), '2027-05-31');
    expect(screen.getByRole('status')).toHaveTextContent('Decide by 1 Apr 2027.');
    await userEvent.selectOptions(screen.getByLabelText('How early to tell the owner'), '90');
    await userEvent.click(screen.getByRole('button', { name: 'Add contract' }));
    expect(saved).toHaveBeenCalled();
    expect(sent).toMatchObject({
      title: 'Office lease',
      notice_days: 60,
      alert_days: 90,
      renewal: 'manual',
      company_id: 'c1',
    });
  });
});

describe('a contract up for renewal', () => {
  it('shows the decision with the job, and renews in one tap', async () => {
    let renewed = false;
    mockApi({
      'GET /contracts/k1': () => json({ data: lease }),
      'POST /contracts/k1/renew': () => {
        renewed = true;
        return json({
          data: {
            ...lease,
            ends_on: '2028-05-31',
            decide_by: '2028-04-01',
            decide_left: 378,
            state: 'ok',
            job_id: null,
          },
        });
      },
    });
    renderRoutes([at('/contracts/:id', <ContractPage />)], '/contracts/k1');
    expect(await screen.findByText('Decide by 1 Apr 2027 (in 12 days)')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Open the renewal job' })).toHaveAttribute(
      'href',
      '/jobs/j1',
    );
    expect(screen.getByText('R 36 000 a month (R 432 000 a year)')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /Renew/ }));
    await userEvent.click(screen.getByRole('button', { name: 'Renew' }));
    expect(await screen.findByText('Decide by 1 Apr 2028')).toBeInTheDocument();
    expect(renewed).toBe(true);
  });
});

describe('the contracts list', () => {
  it('lists the company’s contracts as the API sends them', async () => {
    mockApi({
      'GET /me': () =>
        json({
          data: {
            user: { id: 'u1', name: 'Lerato' },
            workspace: {
              name: 'G',
              host: 'g',
              companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }],
            },
            memberships: [],
            permissions: {
              owner: false,
              group: [],
              companies: { c1: ['contracts.contract.manage'] },
              guest_company_ids: [],
            },
          },
        }),
      'GET /contracts': () =>
        json({ data: [lease], summary: { active: 1, decide_90: 1, overdue: 0, yearly_minor: 0 } }),
    });
    renderRoutes([at('/contracts', <ContractsPage />)], '/contracts');
    expect(await screen.findByText(lease.title)).toBeInTheDocument();
    expect(screen.queryByText('Never miss a renewal again')).not.toBeInTheDocument();
  });
});

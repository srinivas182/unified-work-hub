import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import type { Device, SupportContract } from '../../lib/clientIt';
import { ClientIt } from './ClientIt';
import { JobDevices } from './JobDevices';

afterEach(() => vi.unstubAllGlobals());

const contract = (extra: Partial<SupportContract> = {}): SupportContract => ({
  id: 'k1',
  company_id: 'c1',
  client_id: 'cl1',
  plan: 'Gold',
  monthly_minutes: 600,
  used_minutes: 660,
  respond_minutes: 60,
  resolve_minutes: 480,
  after_hours: true,
  monthly_fee_minor: 450_000,
  starts_on: '2027-01-01',
  ends_on: null,
  visit_every_months: 3,
  next_visit_on: '2027-06-15',
  visit_owner_id: null,
  active: true,
  over: true,
  ...extra,
});
const device = (extra: Partial<Device> = {}): Device => ({
  id: 'd1',
  company_id: 'c1',
  client_id: 'cl1',
  name: 'Reception PC',
  kind: 'desktop',
  make_model: 'Dell OptiPlex 3080',
  serial: 'CN-0X1',
  site: 'Front desk',
  used_by: 'Nomsa',
  purchased_on: null,
  warranty_ends_on: '2027-04-10',
  warranty: 'ending',
  notes: null,
  tickets: 2,
  ...extra,
});

describe('client IT', () => {
  it('shows the contract with its hours this month and the devices with their warranty', async () => {
    mockApi({
      'GET /clients/cl1/it': () =>
        json({
          data: {
            can_devices: ['c1'],
            can_contracts: ['c1'],
            devices: [device()],
            contracts: [contract()],
          },
        }),
    });
    renderRoutes([at('/clients/cl1', <ClientIt clientId="cl1" />)], '/clients/cl1');
    expect(await screen.findByText('Gold contract')).toBeInTheDocument();
    expect(screen.getByText(/11 h of 10 h used this month: over/)).toBeInTheDocument();
    expect(screen.getByText(/Next maintenance visit/)).toBeInTheDocument();
    expect(screen.getByText('Reception PC')).toBeInTheDocument();
    expect(screen.getByText(/Warranty to/)).toBeInTheDocument();
  });
});

describe('devices on a ticket', () => {
  it('links one of the client’s devices and shows what happened to it before', async () => {
    const seen = mockApi({
      'GET /jobs/j1/devices': () =>
        json({
          data: {
            can_link: true,
            has_client: true,
            linked: [],
            others: [{ id: 'd1', name: 'Reception PC', kind: 'desktop' }],
            contract: contract({ over: false, used_minutes: 120 }),
          },
        }),
      'POST /jobs/j1/devices': () =>
        json({
          data: {
            can_link: true,
            has_client: true,
            linked: [
              device({ history: [{ id: 'j0', reference: 'EKA-90', title: 'PC won’t boot' }] }),
            ],
            others: [],
            contract: null,
          },
        }),
    });
    renderRoutes([at('/jobs/j1', <JobDevices job={{ id: 'j1' }} />)], '/jobs/j1');
    expect(await screen.findByText('2 h of 10 h used this month')).toBeInTheDocument();
    await userEvent.selectOptions(screen.getByLabelText('Add a device to this ticket'), 'd1');
    expect(await screen.findByText('EKA-90 PC won’t boot')).toBeInTheDocument();
    await waitFor(() => expect(seen.some((r) => r.method === 'POST')).toBe(true));
  });
});

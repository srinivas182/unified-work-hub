import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import type { Board, Stop } from '../../lib/delivery';
import { DispatchPage } from './DispatchPage';
import { JobStops } from './JobStops';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Thabo' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Gatsheni Logistics' }] },
  memberships: [],
  permissions: { owner: true, group: [], companies: {}, guest_company_ids: [] },
  modules_off: {},
};
const stop = (extra: Partial<Stop> = {}): Stop => ({
  id: 's1',
  job_id: 'j1',
  reference: 'GAT-7',
  title: 'Pallets to Umhlanga',
  kind: 'deliver',
  address: '1 Lighthouse Road, Umhlanga',
  place: null,
  contact_name: 'Zodwa',
  contact_phone: null,
  window_from: '2027-03-03T08:00:00Z',
  window_to: '2027-03-03T10:00:00Z',
  run_date: '2027-03-03',
  driver_id: null,
  driver: null,
  sequence: 1,
  status: 'pending',
  code: '4821',
  proof: null,
  ...extra,
});
const board = (extra: Partial<Board> = {}): Board => ({
  date: '2027-03-03',
  rules: { photo: true, signature: true, code: false },
  unassigned: [stop()],
  drivers: [
    {
      id: 'd1',
      name: 'Sipho Mthembu',
      done: 1,
      stops: [
        stop({
          id: 's2',
          kind: 'collect',
          address: '8 Old Main Road, Pinetown',
          driver_id: 'd1',
          status: 'done',
          code: null,
          proof: {
            photos: [],
            signature: 'data:image/svg+xml;base64,PHN2Zy8+',
            signed_by: 'Gate guard',
            code_ok: null,
            note: null,
            failed_reason: null,
            at: '2027-03-03T06:30:00Z',
            where: null,
          },
        }),
        stop({ id: 's3', driver_id: 'd1', code: null }),
      ],
    },
    { id: 'd2', name: 'Lwazi Ndlovu', done: 0, stops: [] },
  ],
  ...extra,
});

describe('dispatch board', () => {
  it('shows a column per driver and gives a stop to a driver without dragging', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /delivery/board': () => json({ data: board() }),
      'POST /stops/s1/move': () => json({ data: board({ unassigned: [] }) }),
    });
    renderRoutes([at('/dispatch', <DispatchPage />)], '/dispatch');
    const none = await screen.findByRole('region', { name: 'Not given to anyone' });
    expect(within(none).getByText('1 Lighthouse Road, Umhlanga')).toBeInTheDocument();
    const sipho = screen.getByRole('region', { name: 'Sipho Mthembu' });
    expect(within(sipho).getByRole('button', { name: /Route order/ })).toBeInTheDocument();
    expect(within(sipho).getByAltText('Signed by Gate guard')).toBeInTheDocument();
    expect(screen.getByText('1 of 3 stops done')).toBeInTheDocument();
    await userEvent.selectOptions(within(none).getByRole('combobox'), 'd2');
    await waitFor(() => expect(seen.some((r) => r.url.endsWith('/stops/s1/move'))).toBe(true));
    const body = (await seen
      .find((r) => r.url.endsWith('/stops/s1/move'))!
      .clone()
      .json()) as { driver_id: string };
    expect(body.driver_id).toBe('d2');
  });
});

describe('job stops', () => {
  it('starts the delivery address from the load and shows the receiver’s code', async () => {
    mockApi({
      'GET /jobs/j1/stops': () =>
        json({
          data: {
            can_dispatch: true,
            rules: { photo: true, signature: true, code: true },
            drivers: [{ id: 'd1', name: 'Sipho' }],
            suggested: {
              collect: '8 Old Main Road, Pinetown',
              deliver: '1 Lighthouse Road, Umhlanga',
            },
            stops: [stop({ driver: 'Sipho' })],
          },
        }),
    });
    renderRoutes([at('/jobs/j1', <JobStops job={{ id: 'j1' }} />)], '/jobs/j1');
    expect(await screen.findByText('4821')).toBeInTheDocument();
    expect(screen.getByText('Driver: Sipho')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Collection' }));
    expect(screen.getByLabelText('Collect from')).toHaveValue('8 Old Main Road, Pinetown');
  });
});

import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { FleetPage } from './FleetPage';
import { PublicTrackingPage } from './PublicTrackingPage';

afterEach(() => vi.unstubAllGlobals());

const base = {
  company: { name: 'Gatsheni Logistics', color: '#0f766e' },
  what: 'Fridge',
  reference: 'GAT-45',
  address: '22 Ridge Road, Berea',
  date: '2027-03-03',
  window: '10:00–12:00',
  driver: 'Lwazi',
  code: '0193',
  delivered: null,
  failed_reason: null,
};

describe('tracking page', () => {
  it('shows stops ahead, the estimate and the code while on the way', async () => {
    mockApi({
      'GET /track-links/tok': () =>
        json({ data: { ...base, status: 'pending', ahead: 2, eta: '2027-03-03T08:40:00Z' } }),
    });
    renderRoutes([at('/t/:token', <PublicTrackingPage />)], '/t/tok');
    expect(await screen.findByText('About 10:40')).toBeInTheDocument();
    expect(screen.getByText(/Lwazi is on the way: 2 stops before yours./)).toBeInTheDocument();
    expect(screen.getByText('0193')).toBeInTheDocument();
  });

  it('shows the proof once delivered', async () => {
    mockApi({
      'GET /track-links/tok': () =>
        json({
          data: {
            ...base,
            status: 'done',
            code: null,
            ahead: null,
            eta: null,
            delivered: {
              at: '2027-03-03T09:12:00Z',
              signed_by: 'Priya Naidoo',
              photo: 'https://x/p.jpg',
            },
          },
        }),
    });
    renderRoutes([at('/t/:token', <PublicTrackingPage />)], '/t/tok');
    expect(await screen.findByText('Delivered at 11:12')).toBeInTheDocument();
    expect(screen.getByText('Signed for by Priya Naidoo.')).toBeInTheDocument();
    expect(screen.getByAltText('Where your delivery was left')).toBeInTheDocument();
  });
});

describe('fleet', () => {
  it('flags papers that run out soon or have run out', async () => {
    mockApi({
      'GET /me': () =>
        json({
          data: {
            user: { id: 'u1', name: 'T' },
            workspace: {
              name: 'G',
              host: 'g',
              companies: [{ id: 'c1', name: 'Gatsheni Logistics' }],
            },
            memberships: [],
            permissions: { owner: true, group: [], companies: {}, guest_company_ids: [] },
            modules_off: {},
          },
        }),
      'GET /companies/c1/fleet': () =>
        json({
          data: {
            vehicles: [
              {
                id: 'v1',
                registration: 'ND 123-456',
                description: 'Isuzu NPR 400',
                driver_id: null,
                driver: null,
                dates: [
                  {
                    field: 'disc_expires_on',
                    label: 'Licence disc',
                    on: '2027-04-02',
                    days: 30,
                    state: 'soon',
                  },
                  {
                    field: 'service_due_on',
                    label: 'Service',
                    on: '2027-03-01',
                    days: -2,
                    state: 'overdue',
                  },
                  {
                    field: 'roadworthy_expires_on',
                    label: 'Roadworthy',
                    on: null,
                    days: null,
                    state: 'missing',
                  },
                ],
              },
            ],
            drivers: [
              {
                id: 'd1',
                name: 'Lwazi Ndlovu',
                licence_code: 'C1',
                dates: [
                  {
                    field: 'prdp_expires_on',
                    label: 'PrDP',
                    on: '2027-04-14',
                    days: 42,
                    state: 'soon',
                  },
                ],
              },
            ],
          },
        }),
    });
    renderRoutes([at('/fleet', <FleetPage />)], '/fleet');
    expect(await screen.findByText('ND 123-456')).toBeInTheDocument();
    expect(screen.getByText('3 need attention')).toBeInTheDocument();
    expect(screen.getByText(/Roadworthy: not added/)).toBeInTheDocument();
    expect(screen.getByText(/Service: ran out/)).toBeInTheDocument();
  });
});

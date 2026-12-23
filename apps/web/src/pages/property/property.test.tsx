import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import type { InspectionReport, Repair, UnitCard } from '../../lib/property';
import { InspectionPage } from './InspectionPage';
import { JobRepair } from './JobRepair';
import { PropertiesPage } from './PropertiesPage';
import { PublicOwnerPage, PublicRepairPage } from './PublicPropertyPages';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Lindiwe' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekhaya Rentals' }] },
  memberships: [],
  permissions: { owner: true, group: [], companies: {}, guest_company_ids: [] },
};
const unit = (extra: Partial<UnitCard> = {}): UnitCard => ({
  id: 'u4',
  company_id: 'c1',
  building: 'Sunset Court',
  label: 'Unit 4',
  name: 'Unit 4, Sunset Court',
  address: null,
  owner_name: 'Mr Pillay',
  owner_phone: null,
  owner_email: null,
  approval_limit_minor: 250_000,
  lease: {
    id: 'l1',
    tenant_name: 'Zanele Dube',
    ends_on: '2027-03-31',
    rent_minor: 850_000,
    days_left: 60,
  },
  open_repairs: 1,
  ending_soon: true,
  ...extra,
});

describe('properties', () => {
  it('groups units by building and points out leases ending soon and repairs in progress', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /property/units': () =>
        json({
          data: {
            can_manage: ['c1'],
            units: [
              unit(),
              unit({
                id: 'u5',
                label: 'Unit 5',
                name: 'Unit 5, Sunset Court',
                lease: null,
                open_repairs: 0,
                ending_soon: false,
              }),
              unit({
                id: 's2',
                building: null,
                label: 'Shop 2',
                name: 'Shop 2',
                open_repairs: 0,
                ending_soon: false,
              }),
            ],
          },
        }),
    });
    renderRoutes([at('/properties', <PropertiesPage />)], '/properties');
    const sunset = await screen.findByRole('region', { name: 'Sunset Court' });
    expect(within(sunset).getAllByRole('link')).toHaveLength(2);
    expect(within(sunset).getByText('Vacant')).toBeInTheDocument();
    expect(screen.getByRole('region', { name: 'Other units' })).toBeInTheDocument();
    expect(screen.getByText('1 lease ends in the next 90 days')).toBeInTheDocument();
    expect(screen.getByText('1 repair in progress')).toBeInTheDocument();
    expect(within(sunset).getByText('Zanele Dube · R 8 500 a month')).toBeInTheDocument();
  });
});

const report = (extra: Partial<InspectionReport> = {}): InspectionReport => ({
  id: 'i1',
  lease_id: 'l1',
  unit_id: 'u4',
  can_inspect: true,
  tenant_phone: '+27721112233',
  kind: 'outgoing',
  status: 'draft',
  unit: 'Unit 4, Sunset Court',
  tenant_name: 'Zanele Dube',
  compared_with: 'i0',
  ingoing_signed: true,
  rooms: [
    {
      name: 'Lounge',
      items: [
        {
          name: 'Walls',
          condition: null,
          note: null,
          photos: [],
          was: { condition: 'fair', note: 'Small mark by the door', photos: [] },
        },
        {
          name: 'Floor',
          condition: null,
          note: null,
          photos: [],
          was: { condition: 'good', note: null, photos: [] },
        },
      ],
    },
    {
      name: 'Kitchen',
      items: [{ name: 'Sink and taps', condition: null, note: null, photos: [], was: null }],
    },
  ],
  changes: [],
  done: 0,
  total: 3,
  agent_name: null,
  agent_signed_at: null,
  tenant_signed_name: null,
  tenant_signed_how: null,
  tenant_comment: null,
  tenant_signed_at: null,
  ...extra,
});

describe('inspections', () => {
  it('shows the move-in finding beside each item, asks for a note when it isn’t good, and saves as you go', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /property/inspections/i1': () => json({ data: report() }),
      'POST /property/inspections/i1/save': () => json({ data: report() }),
    });
    renderRoutes([at('/inspections/:id', <InspectionPage />)], '/inspections/i1');
    expect(await screen.findByText('At move-in: Fair')).toBeInTheDocument();
    expect(screen.getByText('Small mark by the door')).toBeInTheDocument();
    const walls = screen.getByRole('radiogroup', { name: 'Walls condition' });
    await userEvent.click(within(walls).getByRole('radio', { name: 'Broken' }));
    expect(screen.getByRole('textbox', { name: 'Walls note' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Add a photo' })).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Mark the rest good' }));
    expect(
      within(screen.getByRole('radiogroup', { name: 'Floor condition' })).getByRole('radio', {
        name: 'Good',
      }),
    ).toHaveAttribute('aria-checked', 'true');
    expect(screen.getByText('2 of 3 checked')).toBeInTheDocument();
    await waitFor(
      () => expect(seen.some((r) => r.url.endsWith('/property/inspections/i1/save'))).toBe(true),
      { timeout: 2000 },
    );
    await userEvent.click(screen.getByRole('button', { name: /Next: Kitchen/ }));
    expect(screen.getByRole('region', { name: 'Kitchen' })).toBeInTheDocument();
  });

  it('after the agent signs, the tenant signs on the phone or gets a WhatsApp link', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /property/inspections/i1': () =>
        json({
          data: report({
            status: 'agent_signed',
            agent_name: 'Lindiwe',
            agent_signed_at: '2027-05-29T08:00:00Z',
            changes: [
              {
                room: 'Lounge',
                item: 'Walls',
                was: 'fair',
                now: 'broken',
                note: 'Hole behind the door',
              },
            ],
          }),
        }),
    });
    renderRoutes([at('/inspections/:id', <InspectionPage />)], '/inspections/i1');
    const changed = await screen.findByRole('region', { name: 'What changed' });
    expect(within(changed).getByText('Lounge: Walls')).toBeInTheDocument();
    expect(within(changed).getByText('Broken')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Tenant signs' })).toBeDisabled();
    await userEvent.click(screen.getByRole('checkbox'));
    expect(screen.getByRole('button', { name: 'Tenant signs' })).toBeEnabled();
  });
});

const repair = (extra: Partial<Repair> = {}): Repair => ({
  id: 'r1',
  job_id: 'j1',
  unit: {
    id: 'u4',
    name: 'Unit 4, Sunset Court',
    limit_minor: 250_000,
    owner_name: 'Mr Pillay',
    owner_phone: '+27834441212',
    owner_email: 'pillay@example.invalid',
  },
  contractor_name: 'Ndlovu Plumbing',
  contractor_phone: '+27821234567',
  status: 'waiting_owner',
  quote_minor: 480_000,
  quote_note: 'New geyser element',
  quote_photos: [],
  quoted_at: '2027-02-01T09:00:00Z',
  approved_by: null,
  decided_by: null,
  decision_note: null,
  decided_at: null,
  fixed_note: null,
  fixed_photos: [],
  fixed_at: null,
  asked_at: null,
  ...extra,
});

describe('repairs', () => {
  it('suggests the unit from the tenant’s cell and sends the contractor a WhatsApp link', async () => {
    mockApi({
      'GET /jobs/j1/repair': () =>
        json({
          data: {
            can_manage: true,
            repair: null,
            suggested_unit: {
              id: 'u4',
              name: 'Unit 4, Sunset Court',
              why: 'Zanele Dube’s cell number',
            },
          },
        }),
      'GET /property/units': () => json({ data: { can_manage: ['c1'], units: [unit()] } }),
      'POST /jobs/j1/repair': () =>
        json({
          data: {
            url: 'https://x/r/abc',
            message: 'please quote',
            whatsapp: 'https://wa.me/27821234567?text=please%20quote',
            repair: repair({ status: 'asked' }),
          },
        }),
    });
    renderRoutes([at('/jobs/j1', <JobRepair job={{ id: 'j1' }} />)], '/jobs/j1');
    expect(await screen.findByText('Found from Zanele Dube’s cell number.')).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText('Contractor'), 'Ndlovu Plumbing');
    await userEvent.click(screen.getByRole('button', { name: 'Ask for a quote' }));
    expect(await screen.findByRole('link', { name: 'Send on WhatsApp' })).toHaveAttribute(
      'href',
      'https://wa.me/27821234567?text=please%20quote',
    );
  });

  it('shows a quote over the limit waiting for the owner, with one tap to send it on WhatsApp', async () => {
    mockApi({
      'GET /jobs/j1/repair': () =>
        json({ data: { can_manage: true, repair: repair(), suggested_unit: null } }),
    });
    renderRoutes([at('/jobs/j1', <JobRepair job={{ id: 'j1' }} />)], '/jobs/j1');
    expect(await screen.findByText('Quoted R 4 800')).toBeInTheDocument();
    expect(screen.getByText('Waiting for Mr Pillay: over your R 2 500 limit')).toBeInTheDocument();
    expect(screen.getByText('Emailed to pillay@example.invalid')).toBeInTheDocument();
    expect(
      screen.getByRole('button', { name: /Send to the owner on WhatsApp/ }),
    ).toBeInTheDocument();
  });
});

describe('public pages', () => {
  it('lets the contractor quote and the owner approve with one tap', async () => {
    const seen = mockApi({
      'GET /repair-links/tok': () =>
        json({
          data: {
            company: { name: 'Ekhaya Rentals', color: '#0f766e' },
            job: 'Geyser leaking',
            reference: 'EKH-12',
            unit: 'Unit 4, Sunset Court',
            address: '12 Florida Road',
            status: 'asked',
            contractor: 'Ndlovu Plumbing',
            quote_minor: null,
            quote_note: null,
            decision_note: null,
            tenant: null,
            fixed_at: null,
            fixed_photos: [],
          },
        }),
      'POST /repair-links/tok/quote': () => json({ data: { status: 'waiting_owner' } }),
    });
    renderRoutes([at('/r/:token', <PublicRepairPage />)], '/r/tok');
    await userEvent.type(await screen.findByLabelText(/Your price/), '4800');
    await userEvent.click(screen.getByRole('button', { name: 'Send my quote' }));
    await waitFor(() =>
      expect(seen.some((r) => r.url.endsWith('/repair-links/tok/quote'))).toBe(true),
    );

    vi.unstubAllGlobals();
    mockApi({
      'GET /owner-links/own': () =>
        json({
          data: {
            company: { name: 'Ekhaya Rentals', color: null },
            job: 'Geyser leaking',
            unit: 'Unit 4, Sunset Court',
            owner: 'Mr Pillay',
            limit_minor: 250_000,
            contractor: 'Ndlovu Plumbing',
            quote_minor: 480_000,
            quote_note: null,
            status: 'waiting_owner',
            decided_by: null,
            photos: [],
          },
        }),
    });
    renderRoutes([at('/o/:token', <PublicOwnerPage />)], '/o/own');
    const approve = await screen.findByRole('button', { name: 'Approve R 4 800' });
    expect(approve).toBeDisabled();
    await userEvent.type(screen.getByLabelText('Your name'), 'Raj Pillay');
    expect(approve).toBeEnabled();
  });
});

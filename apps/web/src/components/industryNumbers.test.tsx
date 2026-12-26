import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { IndustryNumbers, RoleNumbers } from './IndustryNumbers';

afterEach(() => vi.unstubAllGlobals());

const all = [
  'property',
  'delivery',
  'field',
  'bookings',
  'devices',
  'compliance',
  'assets',
  'documents',
];
const me = (off: string[]) => ({
  user: { id: 'u1', name: 'Naledi' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Khumalo Properties' }] },
  memberships: [],
  modules_off: { c1: off },
});
const insight = (label: string) =>
  json({
    data: {
      kpis: [
        { key: 'a', label, value: 9, format: 'count', tone: 'neutral', hint: null, link: null },
      ],
      series: null,
      breakdown: null,
    },
  });

describe('industry numbers on Home', () => {
  it('shows the first two industry modules the company has on', async () => {
    const seen = mockApi({
      'GET /me': () =>
        json({ data: me(all.filter((k) => !['property', 'compliance', 'assets'].includes(k))) }),
      'GET /insights/property': () => insight('Units let'),
      'GET /insights/compliance': () => insight('Checks due this week'),
    });
    renderRoutes([at('/', <IndustryNumbers companyId="c1" />)], '/');
    expect(await screen.findByText('Units let')).toBeInTheDocument();
    expect(await screen.findByText('Checks due this week')).toBeInTheDocument();
    expect(screen.getByText('Properties at a glance')).toBeInTheDocument();
    expect(seen.some((r) => r.url.includes('insights/assets'))).toBe(false);
  });

  it('shows nothing when no industry module is on', async () => {
    const seen = mockApi({ 'GET /me': () => json({ data: me(all) }) });
    const { container } = renderRoutes([at('/', <IndustryNumbers />)], '/');
    await new Promise((r) => setTimeout(r, 50));
    expect(seen.some((r) => r.url.includes('insights'))).toBe(false);
    expect(container.textContent).toBe('');
  });
});

describe('numbers for what the person looks after (53G)', () => {
  const withPerms = (perms: string[]) => ({
    ...me([]),
    permissions: { owner: false, group: [], companies: { c1: perms }, guest_company_ids: [] },
  });

  it('shows finance the money owed, not claims twice', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: withPerms(['accounting.books.view', 'expenses.claim.pay']) }),
      'GET /insights/invoices': () => insight('Owed to you'),
    });
    renderRoutes([at('/', <RoleNumbers companyId="c1" />)], '/');
    expect(await screen.findByText('Owed to you')).toBeInTheDocument();
    expect(screen.getByText('Money at a glance')).toBeInTheDocument();
    expect(seen.some((r) => r.url.includes('insights/expenses'))).toBe(false);
  });

  it('shows HR who is away and leave waiting', async () => {
    mockApi({
      'GET /me': () => json({ data: withPerms(['staff.record.manage']) }),
      'GET /insights/leave': () => insight('Away today'),
    });
    renderRoutes([at('/', <RoleNumbers companyId="c1" />)], '/');
    expect(await screen.findByText('Away today')).toBeInTheDocument();
    expect(screen.getByText('People at a glance')).toBeInTheDocument();
  });

  it('shows a technician nothing extra', async () => {
    const seen = mockApi({ 'GET /me': () => json({ data: withPerms(['work.job.view']) }) });
    const { container } = renderRoutes([at('/', <RoleNumbers companyId="c1" />)], '/');
    await new Promise((r) => setTimeout(r, 50));
    expect(seen.some((r) => r.url.includes('insights'))).toBe(false);
    expect(container.textContent).toBe('');
  });

  it('skips industry numbers the person has no part in (HR and assets)', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: withPerms(['staff.record.manage']) }),
      'GET /insights/leave': () => insight('Away today'),
    });
    renderRoutes([at('/', <IndustryNumbers companyId="c1" />)], '/');
    await new Promise((r) => setTimeout(r, 50));
    expect(seen.some((r) => r.url.includes('insights/'))).toBe(false);
  });
});

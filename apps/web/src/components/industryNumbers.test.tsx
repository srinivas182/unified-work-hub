import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { IndustryNumbers } from './IndustryNumbers';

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

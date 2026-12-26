import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { ModuleKpis } from './ModuleKpis';
import { formatKpi } from '../lib/insights';

afterEach(() => {
  vi.unstubAllGlobals();
  localStorage.clear();
});

const points = Array.from({ length: 8 }, (_, i) => ({
  key: `2027-01-${String(4 + i).padStart(2, '0')}`,
  value: i,
}));

describe('module numbers', () => {
  it('shows tiles with tone in words, a weekly trend and a split, for one company', async () => {
    const seen = mockApi({
      'GET /insights/work': () =>
        json({
          data: {
            kpis: [
              {
                key: 'open',
                label: 'Open jobs',
                value: 12,
                format: 'count',
                tone: 'neutral',
                hint: null,
                link: '/jobs',
              },
              {
                key: 'overdue',
                label: 'Overdue',
                value: 3,
                format: 'count',
                tone: 'bad',
                hint: null,
                link: null,
              },
            ],
            series: { title: 'Jobs finished each week', unit: 'jobs', points },
            breakdown: { title: 'Open jobs by priority', items: [{ label: 'Urgent', value: 2 }] },
          },
        }),
    });
    renderRoutes([at('/', <ModuleKpis module="work" companyId="c1" />)], '/');

    expect(await screen.findByText('12')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Open jobs/ })).toHaveAttribute('href', '/jobs');
    expect(screen.getByText(/needs attention/)).toBeInTheDocument();
    expect(screen.getByText('Jobs finished each week')).toBeInTheDocument();
    expect(screen.getByText('Open jobs by priority')).toBeInTheDocument();
    expect(seen[0]?.url).toContain('insights/work?company_id=c1');
  });

  it('hides and remembers, and shows nothing when the person has no access', async () => {
    mockApi({
      'GET /insights/time': () =>
        json({
          data: {
            kpis: [
              {
                key: 'week',
                label: 'Hours this week',
                value: 6.5,
                format: 'hours',
                tone: 'neutral',
                hint: null,
                link: null,
              },
            ],
            series: null,
            breakdown: null,
          },
        }),
      'GET /insights/desk': () => json({ title: 'Forbidden' }, 403),
    });
    renderRoutes(
      [
        at(
          '/',
          <>
            <ModuleKpis module="time" />
            <ModuleKpis module="desk" title="Desk" />
          </>,
        ),
      ],
      '/',
    );
    expect(await screen.findByText(/6[.,]5 h/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Hide numbers' }));
    expect(screen.queryByText(/6[.,]5 h/)).not.toBeInTheDocument();
    expect(localStorage.getItem('uwh.kpis.time.open')).toBe('0');
    await waitFor(() =>
      expect(screen.queryByRole('region', { name: 'Desk' })).not.toBeInTheDocument(),
    );
  });

  it('shows only the trend and split, in rands, where a page has its own number cards', async () => {
    mockApi({
      'GET /insights/stock': () =>
        json({
          data: {
            kpis: [
              {
                key: 'items',
                label: 'Items',
                value: 286,
                format: 'count',
                tone: 'neutral',
                hint: null,
                link: null,
              },
            ],
            series: null,
            breakdown: {
              title: 'Value by category',
              format: 'rands',
              items: [{ label: 'Cabling', value: 121900 }],
            },
          },
        }),
    });
    renderRoutes([at('/', <ModuleKpis module="stock" tiles={false} title="Trends" />)], '/');
    expect(await screen.findByText('Value by category')).toBeInTheDocument();
    expect(screen.getByText(/R 121.900/)).toBeInTheDocument();
    expect(screen.queryByText('286')).not.toBeInTheDocument();
  });

  it('formats money from cents, percentages, days and empty values', () => {
    expect(formatKpi(1234500, 'rands')).toMatch(/12\s?345/);
    expect(formatKpi(87, 'percent')).toBe('87%');
    expect(formatKpi(1, 'days')).toBe('1 day');
    expect(formatKpi(null, 'count')).toBe('—');
  });
});

import type { ApiClient } from '@uwh/api-client';
import { render, screen } from '@testing-library/react-native';
import { defaultTheme } from '@uwh/design-tokens';
import { formatKpi, loadInsights, loadSummary, weekLabel, type Insights } from '@/lib/insights';
import { greeting } from '@/lib/greeting';
import { KpiTile, SplitBars, TrendBars } from '@/components/Glance';

jest.mock('expo-router', () => ({ router: { push: jest.fn() } }));

function apiAnswering(
  path: string,
  body: unknown,
  status = 200,
): { api: ApiClient; seen: string[] } {
  const seen: string[] = [];
  const api = {
    GET: jest.fn(async (p: string) => {
      seen.push(p);
      return p.startsWith(path) && status === 200
        ? { data: { data: body } }
        : { error: { status }, data: undefined };
    }),
  } as unknown as ApiClient;
  return { api, seen };
}

const sample: Insights = {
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
  ],
  series: {
    title: 'Jobs finished each week',
    unit: 'jobs',
    points: [
      { key: '2026-12-14', value: 4 },
      { key: '2026-12-21', value: 7 },
    ],
  },
  breakdown: {
    title: 'Owed, by how late',
    format: 'rands',
    items: [{ label: 'Not due yet', value: 295270 }],
  },
};

describe('numbers on the phone', () => {
  it('reads numbers the South African way, money from cents', () => {
    expect(formatKpi(48215000, 'rands')).toBe('R 482 150');
    expect(formatKpi(162.5, 'hours')).toBe('162,5 h');
    expect(formatKpi(1, 'days')).toBe('1 day');
    expect(formatKpi(94, 'percent')).toBe('94%');
    expect(formatKpi(null, 'count')).toBe('—');
    expect(weekLabel('2026-12-14')).toBe('14 Dec');
  });

  it('asks for one company’s numbers, and gives none without access', async () => {
    const { api, seen } = apiAnswering('/insights/work', sample);
    expect((await loadInsights(api, 'work', 'c1'))?.kpis[0]?.label).toBe('Open jobs');
    expect(seen[0]).toBe('/insights/work?company_id=c1');
    const denied = apiAnswering('/insights/payroll', null, 403);
    expect(await loadInsights(denied.api, 'payroll')).toBeNull();
    const summary = apiAnswering('/summary/job/j1', { figures: sample.kpis });
    expect(await loadSummary(summary.api, 'job', 'j1')).toHaveLength(1);
  });

  it('shows tiles, a trend and a split with words for screen readers', async () => {
    await render(
      <>
        <KpiTile
          kpi={{ ...sample.kpis[0]!, tone: 'bad', label: 'Overdue', value: 3 }}
          theme={defaultTheme}
        />
        <TrendBars series={sample.series!} theme={defaultTheme} />
        <SplitBars breakdown={sample.breakdown!} theme={defaultTheme} />
      </>,
    );
    expect(screen.getByLabelText('Overdue: 3, needs attention')).toBeTruthy();
    expect(screen.getByText('Total 11')).toBeTruthy();
    expect(screen.getByText('R 295 270')).toBeTruthy();
  });

  it('greets by the time of day with the first name', () => {
    expect(greeting('Muzi Gatsheni', new Date(2026, 11, 26, 8))).toBe('Good morning, Muzi');
    expect(greeting('Muzi', new Date(2026, 11, 26, 19))).toBe('Good evening, Muzi');
    expect(greeting('', new Date(2026, 11, 26, 14))).toBe('Good afternoon');
  });
});

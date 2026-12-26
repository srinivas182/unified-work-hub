import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { Delta, Dumbbell, Funnel, Heatmap, Meter, SegmentedBar, TimelineStrip } from './viz';

describe('visuals for each kind of number', () => {
  it('reads a meter with its target and tone in words', () => {
    render(<Meter value={74} target={75} tone="warn" label="Billable" />);
    expect(screen.getByRole('meter', { name: 'Billable' })).toHaveAttribute(
      'aria-valuetext',
      '74%, target 75%, worth a look',
    );
  });

  it('shows the change against last week, coloured by whether up is good', () => {
    const { rerender } = render(<Delta delta={12} />);
    expect(screen.getByText(/12%/).className).toContain('text-success');
    rerender(<Delta delta={-8} />);
    expect(screen.getByText(/8%/).className).toContain('text-danger');
  });

  it('splits one whole with every part’s figure and share in the legend', () => {
    render(
      <SegmentedBar
        title="Owed"
        parts={[
          { label: 'Not due yet', value: 300, tone: 'good' },
          { label: '1–30 days late', value: 100, tone: 'warn' },
        ]}
      />,
    );
    expect(screen.getByText('Not due yet')).toBeInTheDocument();
    expect(screen.getAllByText('75%').length).toBeGreaterThan(0);
    expect(screen.getAllByText('25%').length).toBeGreaterThan(0);
  });

  it('says how many carried on at each step of a funnel', () => {
    render(
      <Funnel
        title="Referrals"
        steps={[
          { label: 'Referred', value: 40 },
          { label: 'Signed up', value: 20 },
          { label: 'Paying', value: 10 },
        ]}
      />,
    );
    expect(screen.getAllByText(/50% of the step before/)).toHaveLength(2);
    expect(screen.getByText('25% from the first step to the last')).toBeInTheDocument();
  });

  it('labels the busiest hour on a heatmap, and dates by how far away they are', () => {
    render(
      <>
        <Heatmap
          title="Bookings"
          rows={['Mon', 'Tue']}
          cols={['09', '10']}
          values={[
            [1, 6],
            [0, 2],
          ]}
        />
        <TimelineStrip
          title="Leases"
          items={[{ date: '2000-01-01', label: 'Unit 4', tone: 'bad' }]}
        />
      </>,
    );
    expect(screen.getByText('Busiest: Mon 10:00')).toBeInTheDocument();
    expect(screen.getByText(/days ago/)).toBeInTheDocument();
  });

  it('says whether each measure got better', () => {
    render(
      <Dumbbell
        title="Before and now"
        rows={[{ label: 'Late jobs (%)', before: 30, after: 12, lowerIsBetter: true }]}
      />,
    );
    expect(screen.getByText('better')).toBeInTheDocument();
  });
});

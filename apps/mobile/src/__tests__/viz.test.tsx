import { render, screen } from '@testing-library/react-native';
import { defaultTheme } from '@uwh/design-tokens';
import { Funnel, Meter, SegmentedBar, Timeline } from '@/components/Viz';

describe('visuals on the phone', () => {
  it('reads a meter with its target', async () => {
    await render(<Meter value={74} target={75} tone="warn" theme={defaultTheme} />);
    expect(screen.getByRole('progressbar').props.accessibilityValue).toMatchObject({
      now: 74,
      text: '74%, target 75%',
    });
  });

  it('gives each part of a whole its figure and share, and each funnel step its carry-on', async () => {
    await render(
      <>
        <SegmentedBar
          split={{
            title: 'Owed',
            format: 'rands',
            items: [
              { label: 'Not due yet', value: 300, tone: 'good' },
              { label: 'Late', value: 100, tone: 'bad' },
            ],
          }}
          theme={defaultTheme}
        />
        <Funnel
          split={{
            title: 'Referrals',
            items: [
              { label: 'Referred', value: 40 },
              { label: 'Paying', value: 10 },
            ],
          }}
          theme={defaultTheme}
        />
      </>,
    );
    expect(screen.getByLabelText('Not due yet: R 300, 75%')).toBeTruthy();
    expect(screen.getByLabelText('Paying: 10, 25% of the step before')).toBeTruthy();
  });

  it('says how far away each date is', async () => {
    await render(
      <Timeline
        data={{ title: 'Leases', items: [{ date: '2000-01-01', label: 'Unit 4', tone: 'bad' }] }}
        theme={defaultTheme}
      />,
    );
    expect(screen.getByText(/days ago/)).toBeTruthy();
  });
});

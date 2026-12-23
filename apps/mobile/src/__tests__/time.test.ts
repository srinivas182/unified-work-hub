import { clock, companiesThatLog, elapsed, hours, parseDuration, stoppedAt } from '../lib/time';

describe('time on the phone', () => {
  it('reads typed hours', () => {
    expect(parseDuration('1:30')).toBe(90);
    expect(parseDuration('1.5')).toBe(90);
    expect(parseDuration('2h 15m')).toBe(135);
    expect(parseDuration('45')).toBe(45);
    expect(parseDuration('later')).toBeNull();
  });

  it('shows the timer and works out a forgotten timer’s stop time in SA time', () => {
    expect(clock(95)).toBe('1:35');
    expect(hours(480)).toBe('8h');
    expect(
      elapsed(
        { started_at: '2027-01-13T06:00:00Z', elapsed_minutes: 0 },
        Date.parse('2027-01-13T07:35:00Z'),
      ),
    ).toBe(95);
    expect(stoppedAt('2027-01-12T05:00:00Z', '17:00')).toBe('2027-01-12T15:00:00.000Z');
    expect(stoppedAt('2027-01-12T05:00:00Z', '5pm')).toBeNull();
  });

  it('lists only companies where you can log time', () => {
    const me = {
      workspace: {
        companies: [
          { id: 'c1', name: 'Ekasi' },
          { id: 'c2', name: 'Julocode' },
        ],
      },
      permissions: { companies: { c1: ['time.entry.log'], c2: ['work.job.view'] } },
    };
    expect(companiesThatLog(me).map((c) => c.id)).toEqual(['c1']);
  });
});

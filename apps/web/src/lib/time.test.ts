import { describe, expect, it } from 'vitest';
import { clock, hours, parseDuration, shiftWeek, weekDays } from './time';

describe('reading hours people type', () => {
  it.each([
    ['1:30', 90],
    ['1.5', 90],
    ['1,5', 90],
    ['2h', 120],
    ['2h 15m', 135],
    ['90m', 90],
    ['45', 45],
    ['8', 480],
    ['', 0],
  ])('%s is %i minutes', (text, minutes) => expect(parseDuration(text)).toBe(minutes));

  it('refuses what it can’t read', () => {
    expect(parseDuration('lunch')).toBeNull();
    expect(parseDuration('1:75')).toBeNull();
  });

  it('shows minutes as a clock and in words, and walks weeks', () => {
    expect(clock(95)).toBe('1:35');
    expect(clock(0)).toBe('');
    expect(hours(480)).toBe('8h');
    expect(hours(95)).toBe('1h 35m');
    expect(weekDays('2027-01-11')[6]).toBe('2027-01-17');
    expect(shiftWeek('2027-01-11', -1)).toBe('2027-01-04');
  });
});

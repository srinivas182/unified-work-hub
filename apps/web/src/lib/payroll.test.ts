import { describe, expect, it } from 'vitest';
import { emp201Due, nextPayDay, payslipFileName, sortIssues, toMinor } from './payroll';

describe('payroll helpers', () => {
  it('moves pay day before weekends and public holidays', () => {
    expect(nextPayDay(25, new Date(2026, 11, 20))).toBe('2026-12-24'); // 25 Dec is Christmas
    expect(nextPayDay(25, new Date(2027, 0, 4))).toBe('2027-01-25'); // a Monday
    expect(nextPayDay(25, new Date(2027, 8, 1))).toBe('2027-09-23'); // 25 Sep 2027 is a Saturday, the 24th Heritage Day
    expect(nextPayDay(31, new Date(2027, 1, 1))).toBe('2027-02-26'); // 28 Feb 2027 is a Sunday
    expect(nextPayDay(25, new Date(2027, 0, 26))).toBe('2027-02-25');
  });
  it('reads rands as typed', () => {
    expect(toMinor('25 000')).toBe(2500000);
    expect(toMinor('3500,50')).toBe(350050);
    expect(toMinor('abc')).toBeNull();
  });
  it('knows when the EMP201 is due: the 7th, or the working day before', () => {
    expect(emp201Due('2027-01-25')).toBe('2027-02-05'); // 7 Feb 2027 is a Sunday
    expect(emp201Due('2027-02-25')).toBe('2027-03-05'); // 7 Mar is a Sunday too
    expect(emp201Due('2027-03-25')).toBe('2027-04-07');
  });
  it('puts blocking issues first and keeps file names safe', () => {
    const i = (blocking: boolean) => ({ line_id: 'x', name: 'A', blocking, message: 'm' });
    expect(sortIssues([i(false), i(true)])[0]!.blocking).toBe(true);
    expect(payslipFileName('January 2027', 'Thabo "T" O’Neil/Nkosi')).toBe(
      'Payslip January 2027 Thabo T ONeilNkosi.pdf',
    );
  });
});

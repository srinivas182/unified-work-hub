import { daysUntil, dueMessage } from '@/lib/twoFactor';

describe('two-step grace period reminder', () => {
  const now = Date.parse('2026-12-22T08:00:00Z');

  it('counts whole days left, never below zero', () => {
    expect(daysUntil('2026-12-29T08:00:00Z', now)).toBe(7);
    expect(daysUntil('2026-12-22T09:00:00Z', now)).toBe(1);
    expect(daysUntil('2026-12-20T08:00:00Z', now)).toBe(0);
  });

  it('says it in plain words', () => {
    expect(dueMessage('2026-12-23T08:00:00Z', now)).toContain('within 1 day');
    expect(dueMessage('2026-12-20T08:00:00Z', now)).toContain('today');
  });
});

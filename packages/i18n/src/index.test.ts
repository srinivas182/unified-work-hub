import { describe, expect, it } from 'vitest';
import { formatMoney, t } from './index';

describe('t', () => {
  it('returns the base translation', () => {
    expect(t('nav.myWork')).toBe('My work');
  });

  it('applies company wording overrides', () => {
    expect(t('empty.myWork', { wording: { 'job.plural': 'matters' } })).toContain('New matters');
  });

  it('falls back to en-ZA for unknown locales', () => {
    expect(t('nav.inbox', { locale: 'xx-XX' })).toBe('Inbox');
  });
});

describe('formatMoney', () => {
  it('formats rand from minor units', () => {
    const formatted = formatMoney(18_500_000);
    expect(formatted).toMatch(/185/);
    expect(formatted).toMatch(/R/);
  });
});

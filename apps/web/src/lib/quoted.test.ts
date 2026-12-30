import { describe, expect, it } from 'vitest';
import { quoted } from '../lib/quoted';

describe('quoted', () => {
  it('drops the owner’s own full stop so the banner doesn’t show two', () => {
    expect(quoted('Julocode builds apps.')).toBe('Julocode builds apps');
  });
  it('shortens long descriptions', () => {
    expect(quoted('a'.repeat(200))).toBe(`${'a'.repeat(110)}…`);
  });
});

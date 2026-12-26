import { describe, expect, it } from 'vitest';
import {
  contrastRatio,
  darkTheme,
  createCompanyTheme,
  defaultTheme,
  isHexColor,
  toCssVariables,
} from './index';

describe('contrastRatio', () => {
  it('returns 21 for black on white', () => {
    expect(contrastRatio('#000000', '#FFFFFF')).toBeCloseTo(21, 0);
  });

  it('is symmetric', () => {
    expect(contrastRatio('#2563EB', '#FFFFFF')).toBeCloseTo(contrastRatio('#FFFFFF', '#2563EB'));
  });

  it('rejects invalid colours', () => {
    expect(() => contrastRatio('blue', '#FFFFFF')).toThrow();
  });
});

describe('createCompanyTheme', () => {
  it('uses white text on a dark brand colour', () => {
    const theme = createCompanyTheme({ primaryColor: '#7C3AED' });
    expect(theme.colors.brand).toBe('#7C3AED');
    expect(theme.colors.brandContrast).toBe('#FFFFFF');
  });

  it('uses dark text on a light brand colour', () => {
    const theme = createCompanyTheme({ primaryColor: '#FDE047' });
    expect(theme.colors.brandContrast).not.toBe('#FFFFFF');
    expect(contrastRatio(theme.colors.brand, theme.colors.brandContrast)).toBeGreaterThanOrEqual(
      4.5,
    );
  });

  it('falls back to the default brand for invalid input', () => {
    expect(createCompanyTheme({ primaryColor: 'not-a-colour' }).colors.brand).toBe(
      defaultTheme.colors.brand,
    );
  });

  it('keeps non-brand tokens unchanged', () => {
    const theme = createCompanyTheme({ primaryColor: '#2563EB' });
    expect(theme.colors.danger).toBe(defaultTheme.colors.danger);
    expect(theme.spacing).toBe(defaultTheme.spacing);
  });
});

describe('toCssVariables', () => {
  it('produces kebab-case custom properties', () => {
    const vars = toCssVariables(defaultTheme);
    expect(vars['--uwh-color-brand-contrast']).toBe('#FFFFFF');
    expect(vars['--uwh-radius-md']).toBe('10px');
  });
});

describe('isHexColor', () => {
  it('accepts 6-digit hex only', () => {
    expect(isHexColor('#0E9F8E')).toBe(true);
    expect(isHexColor('#FFF')).toBe(false);
  });
});

describe('dark theme', () => {
  it('keeps text readable on dark surfaces and keeps the company colour', () => {
    expect(contrastRatio(darkTheme.colors.text, darkTheme.colors.surface)).toBeGreaterThanOrEqual(
      7,
    );
    expect(
      contrastRatio(darkTheme.colors.textMuted, darkTheme.colors.surface),
    ).toBeGreaterThanOrEqual(4.5);
    expect(createCompanyTheme({ primaryColor: '#7C3AED' }, darkTheme).colors.brand).toBe('#7C3AED');
  });
});

describe('default brand (Sprint 53G)', () => {
  it('passes AA contrast with its button text', () => {
    expect(
      contrastRatio(defaultTheme.colors.brand, defaultTheme.colors.brandContrast),
    ).toBeGreaterThanOrEqual(4.5);
  });
});

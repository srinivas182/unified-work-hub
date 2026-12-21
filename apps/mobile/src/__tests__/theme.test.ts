import { resolveTheme } from '@/lib/theme';

describe('resolveTheme', () => {
  it('uses the company brand colour when branding is given', () => {
    expect(resolveTheme({ primaryColor: '#2563EB' }).colors.brand).toBe('#2563EB');
  });

  it('falls back to the default theme', () => {
    expect(resolveTheme().colors.brand).toBe('#0E9F8E');
  });
});

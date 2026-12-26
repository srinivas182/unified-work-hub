/**
 * Design tokens for Unified Work Hub.
 *
 * Tokens are the single source of truth for colour, typography, spacing and
 * shape on web and mobile. Each company's branding is applied by overriding the
 * `brand` colours only; everything else stays consistent so the product remains
 * accessible (WCAG 2.2 AA) whatever colours a company chooses.
 */

export const palette = {
  navy: { 900: '#0A1424', 800: '#13243B', 700: '#1E3A5F' },
  teal: { 700: '#0F766E', 600: '#0E9F8E', 500: '#14B8A6', 100: '#CCFBF1', 50: '#EAFBF6' },
  slate: {
    900: '#1B2638',
    700: '#334155',
    500: '#5A6A80',
    300: '#CBD5E1',
    200: '#E4E9F0',
    100: '#F1F5F9',
    50: '#F5F7FA',
  },
  amber: { 700: '#B45309', 500: '#F59E0B', 100: '#FEF3C7' },
  red: { 700: '#B91C1C', 600: '#DC2626', 100: '#FEE2E2' },
  green: { 700: '#15803D', 500: '#22C55E', 100: '#DCFCE7' },
  white: '#FFFFFF',
} as const;

export const spacing = {
  0: 0,
  1: 4,
  2: 8,
  3: 12,
  4: 16,
  5: 20,
  6: 24,
  8: 32,
  10: 40,
  12: 48,
  16: 64,
} as const;

export const radius = { sm: 6, md: 10, lg: 14, xl: 20, full: 999 } as const;

export const typography = {
  fontFamily: {
    sans: 'Inter, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
    display: '"Inter Display", Inter, system-ui, sans-serif',
  },
  size: { xs: 12, sm: 14, md: 16, lg: 18, xl: 21, '2xl': 26, '3xl': 34 },
  weight: { regular: 400, medium: 500, semibold: 600, bold: 700 },
  lineHeight: { tight: 1.15, normal: 1.5 },
} as const;

/** Semantic colours used by components. Status always pairs colour with a label and icon. */
export interface ThemeColors {
  brand: string;
  brandContrast: string;
  background: string;
  surface: string;
  text: string;
  textMuted: string;
  border: string;
  success: string;
  warning: string;
  danger: string;
  info: string;
}

export interface Theme {
  colors: ThemeColors;
  spacing: typeof spacing;
  radius: typeof radius;
  typography: typeof typography;
}

/** Company branding as stored per company (see domain model: Company.branding). */
export interface CompanyBranding {
  /** Primary brand colour as a 6-digit hex string, e.g. `#2563EB`. */
  primaryColor: string;
  logoUrl?: string;
}

export const defaultTheme: Theme = {
  colors: {
    brand: palette.teal[700], // 5.4:1 with white text; teal 600 was 3.2:1 (Sprint 53G)
    brandContrast: palette.white,
    background: palette.slate[50],
    surface: palette.white,
    text: palette.slate[900],
    textMuted: palette.slate[500],
    border: palette.slate[200],
    success: palette.green[700],
    warning: palette.amber[700],
    danger: palette.red[600],
    info: '#2563EB',
  },
  spacing,
  radius,
  typography,
};

/** Dark colours (personal preference, ADR-0032). Brand colours stay the company's own. */
export const darkTheme: Theme = {
  ...defaultTheme,
  colors: {
    ...defaultTheme.colors,
    background: palette.navy[900],
    surface: palette.navy[800],
    text: palette.slate[100],
    textMuted: palette.slate[300],
    border: palette.navy[700],
    success: palette.green[500],
    warning: palette.amber[500],
    danger: '#F87171',
    info: '#60A5FA',
  },
};

const HEX = /^#([0-9a-fA-F]{6})$/;

/** Returns true when `value` is a 6-digit hex colour. */
export function isHexColor(value: string): boolean {
  return HEX.test(value);
}

/** WCAG relative luminance of a 6-digit hex colour. */
export function relativeLuminance(hex: string): number {
  if (!isHexColor(hex)) throw new Error(`Invalid hex colour: ${hex}`);
  const channels = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255);
  const [r, g, b] = channels.map((c) =>
    c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4,
  ) as [number, number, number];
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/** WCAG contrast ratio between two hex colours (1 to 21). */
export function contrastRatio(a: string, b: string): number {
  const [hi, lo] = [relativeLuminance(a), relativeLuminance(b)].sort((x, y) => y - x) as [
    number,
    number,
  ];
  return (hi + 0.05) / (lo + 0.05);
}

/**
 * Builds a theme from a company's branding.
 *
 * The text colour on brand surfaces is chosen automatically (white or near-black)
 * to keep at least the WCAG AA ratio for large text and UI components (3:1),
 * preferring 4.5:1 where possible. Invalid colours fall back to the default brand.
 */
export function createCompanyTheme(branding: CompanyBranding, base: Theme = defaultTheme): Theme {
  const brand = isHexColor(branding.primaryColor) ? branding.primaryColor : base.colors.brand;
  const onWhite = contrastRatio(brand, palette.white);
  const onDark = contrastRatio(brand, palette.slate[900]);
  const brandContrast = onWhite >= 4.5 || onWhite >= onDark ? palette.white : palette.slate[900];
  return { ...base, colors: { ...base.colors, brand, brandContrast } };
}

/** CSS custom properties for a theme, used by the web app (`:root` or a company scope). */
export function toCssVariables(theme: Theme): Record<string, string> {
  const vars: Record<string, string> = {};
  for (const [key, value] of Object.entries(theme.colors)) {
    vars[`--uwh-color-${key.replace(/[A-Z]/g, (m) => `-${m.toLowerCase()}`)}`] = value;
  }
  for (const [key, value] of Object.entries(theme.radius))
    vars[`--uwh-radius-${key}`] = `${value}px`;
  for (const [key, value] of Object.entries(theme.spacing))
    vars[`--uwh-space-${key}`] = `${value}px`;
  vars['--uwh-font-sans'] = theme.typography.fontFamily.sans;
  vars['--uwh-font-display'] = theme.typography.fontFamily.display;
  return vars;
}

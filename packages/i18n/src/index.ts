/**
 * Translations and formatting.
 *
 * English (South Africa) is the base locale. Other locales are added per country
 * during African expansion. Company wording overrides (e.g. "matter" instead of
 * "job") are applied on top of translations at runtime.
 */

export const enZA = {
  'app.name': 'Unified Work Hub',
  'nav.myWork': 'My work',
  'nav.inbox': 'Inbox',
  'nav.approvals': 'Approvals',
  'nav.dashboard': 'Dashboard',
  'job.singular': 'job',
  'job.plural': 'jobs',
  'timeTarget.label': 'Time target',
  'status.onTrack': 'On track',
  'status.atRisk': 'At risk',
  'status.escalated': 'Escalated',
  'empty.myWork': 'Nothing assigned to you yet. New {jobs} will appear here.',
  'error.generic': 'Something went wrong on our side. Please try again, or ask the guide for help.',
} as const;

export type MessageKey = keyof typeof enZA;
export type Messages = Record<MessageKey, string>;

const catalogues: Record<string, Messages> = { 'en-ZA': enZA };

/** Registers a locale catalogue (used when adding countries). */
export function registerLocale(locale: string, messages: Messages): void {
  catalogues[locale] = messages;
}

/**
 * Translates a key, replacing `{placeholders}` with params, then wording overrides.
 * Falls back to en-ZA when a locale or key is missing.
 */
export function t(
  key: MessageKey,
  options: {
    locale?: string;
    params?: Record<string, string | number>;
    wording?: Record<string, string>;
  } = {},
): string {
  const { locale = 'en-ZA', params = {}, wording = {} } = options;
  const template = catalogues[locale]?.[key] ?? enZA[key];
  const withWording: Record<string, string | number> = {
    jobs: wording['job.plural'] ?? enZA['job.plural'],
    job: wording['job.singular'] ?? enZA['job.singular'],
    ...params,
  };
  return template.replace(/\{(\w+)\}/g, (_, name: string) =>
    String(withWording[name] ?? `{${name}}`),
  );
}

/** Formats integer minor units as currency, e.g. 18500000 → "R 185 000,00" for en-ZA. */
export function formatMoney(amountMinor: number, currency = 'ZAR', locale = 'en-ZA'): string {
  return new Intl.NumberFormat(locale, { style: 'currency', currency }).format(amountMinor / 100);
}

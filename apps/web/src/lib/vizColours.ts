/**
 * Colour by meaning for charts (Sprint 53H, ADR-0147): status colours against a target,
 * validated categorical slots in fixed order for named parts.
 */
export type Tone = 'good' | 'warn' | 'bad' | 'neutral';

/** Categorical slots in fixed order: a part keeps its colour on every page. */
export const SLOTS = [
  'var(--series-1)',
  'var(--series-2)',
  'var(--series-3)',
  'var(--series-4)',
  'var(--series-5)',
  'var(--series-6)',
];

export const toneFill: Record<Tone, string> = {
  good: 'var(--uwh-color-success)',
  warn: 'var(--uwh-color-warning)',
  bad: 'var(--uwh-color-danger)',
  neutral: 'var(--series-1)',
};

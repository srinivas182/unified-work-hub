/** Shared look and dates for the quote, invoice and credit note pages. */

export const paperInput =
  'min-h-9 w-full rounded border border-transparent bg-transparent px-1 hover:border-slate-200 focus:border-[var(--brand)] focus:outline-none disabled:hover:border-transparent print:border-none print:placeholder:text-transparent';

/** 23 Dec 2026, for the printed page. */
export function longDate(iso: string | null): string {
  if (!iso) return '';
  return new Date(`${iso}T12:00:00`).toLocaleDateString('en-ZA', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  });
}

export function whenWords(iso: string): string {
  return new Date(iso).toLocaleString('en-ZA', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  });
}

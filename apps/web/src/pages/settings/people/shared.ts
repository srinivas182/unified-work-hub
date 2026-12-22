export const selectClass = 'min-h-11 rounded-md border border-border bg-surface px-3 font-normal';

export function companyNameOf(
  companies: { id: string; name: string }[],
  id: string | null,
): string {
  if (id === null) return 'Every company';
  return companies.find((c) => c.id === id)?.name ?? '';
}

/**
 * Email addresses and cell numbers from a spreadsheet saved as CSV (staff
 * import, Sprint 18): every cell that looks like one, in order, once.
 */
export function contactsFromCsv(csv: string): string[] {
  const found: string[] = [];
  for (const line of csv.split(/\r\n|\r|\n/)) {
    for (const raw of line.split(/[,;\t]/)) {
      const cell = raw.trim().replace(/^"|"$/g, '');
      const isEmail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(cell);
      const isPhone = /^\+?[\d\s()-]{9,20}$/.test(cell) && cell.replace(/\D/g, '').length >= 9;
      if ((isEmail || isPhone) && !found.includes(cell)) found.push(cell);
    }
  }
  return found.slice(0, 100);
}

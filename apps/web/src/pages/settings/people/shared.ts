export const selectClass = 'min-h-11 rounded-md border border-border bg-surface px-3 font-normal';

export function companyNameOf(
  companies: { id: string; name: string }[],
  id: string | null,
): string {
  if (id === null) return 'Every company';
  return companies.find((c) => c.id === id)?.name ?? '';
}

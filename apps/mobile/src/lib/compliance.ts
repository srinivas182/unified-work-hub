/* Compliance checks on the phone (Sprint 44A, ADR-0124). */

export interface CheckItem {
  type: 'yes_no' | 'number' | 'text';
  min?: number | null;
  max?: number | null;
}

/** Whether an answer passes, the way the server decides it; null while it's not answered. */
export function checkPasses(item: CheckItem, answer: string | number | null): boolean | null {
  if (answer === null || answer === '') return null;
  if (item.type === 'yes_no') return answer !== 'no';
  if (item.type === 'number') {
    const n = Number(answer);
    if (Number.isNaN(n)) return null;
    return (item.min == null || n >= item.min) && (item.max == null || n <= item.max);
  }
  return true;
}

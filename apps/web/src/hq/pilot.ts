/** Pilot check-in health (Sprint 49B): the words and colours used on the board and the customer page. */
export type Health = 'green' | 'amber' | 'red';

export const healthDot: Record<Health, string> = {
  green: 'bg-emerald-500',
  amber: 'bg-amber-400',
  red: 'bg-red-500',
};

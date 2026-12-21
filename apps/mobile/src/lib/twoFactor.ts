/** Days left in the grace period before two-step sign-in becomes compulsory. */
export function daysUntil(iso: string, now: number = Date.now()): number {
  return Math.max(0, Math.ceil((new Date(iso).getTime() - now) / 86_400_000));
}

export function dueMessage(iso: string, now: number = Date.now()): string {
  const days = daysUntil(iso, now);
  const when = days === 0 ? 'today' : `within ${days} ${days === 1 ? 'day' : 'days'}`;
  return `Your workspace requires two-step sign-in. Set it up ${when} to keep access.`;
}

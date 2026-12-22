/**
 * How fast the app is for this person (Sprint 20G): how long the server took
 * to answer the last calls, and how long the page took to open. Kept in this
 * tab only; nothing is sent anywhere.
 */
export interface Timing {
  path: string;
  ms: number;
  at: number;
}

const MAX = 50;
const timings: Timing[] = [];
const started = new WeakMap<Request, number>();

export function startTiming(request: Request) {
  started.set(request, performance.now());
}

export function endTiming(request: Request) {
  const begin = started.get(request);
  if (begin === undefined) return;
  const path = new URL(request.url).pathname
    .replace(/^\/api\/v1/, '')
    .replace(/[0-9a-f-]{36}/g, ':id');
  timings.push({ path, ms: Math.round(performance.now() - begin), at: Date.now() });
  if (timings.length > MAX) timings.shift();
}

export function recentTimings(): Timing[] {
  return [...timings];
}

export function median(values: number[]): number {
  if (values.length === 0) return 0;
  const sorted = [...values].sort((a, b) => a - b);
  const mid = Math.floor(sorted.length / 2);
  return sorted.length % 2 ? sorted[mid]! : Math.round((sorted[mid - 1]! + sorted[mid]!) / 2);
}

/** Plain words for a time: under 300 ms feels instant. */
export function speedWord(ms: number): { word: 'Fast' | 'OK' | 'Slow'; tone: string } {
  if (ms < 300) return { word: 'Fast', tone: 'text-emerald-700 bg-emerald-50' };
  if (ms < 1000) return { word: 'OK', tone: 'text-amber-800 bg-amber-50' };
  return { word: 'Slow', tone: 'text-red-700 bg-red-50' };
}

/** How long this page took to open, from the browser's own measurement. */
export function pageOpenMs(): number | null {
  const nav = performance.getEntriesByType?.('navigation')[0] as
    PerformanceNavigationTiming | undefined;
  return nav && nav.domContentLoadedEventEnd > 0 ? Math.round(nav.domContentLoadedEventEnd) : null;
}

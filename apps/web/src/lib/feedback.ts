/** Ideas and issues (ADR-0033). */
export interface FeedbackItem {
  id: string;
  kind: 'idea' | 'issue';
  title: string;
  details: string | null;
  page: string | null;
  by: string | null;
  status: 'new' | 'planned' | 'working' | 'done' | 'declined';
  reply: string | null;
  votes: number;
  voted: boolean;
  created_at: string | null;
  /** Sprint 30D: what HQ gave the workspace for it, in cents before VAT. */
  reward?: number | null;
}

export const statusName: Record<FeedbackItem['status'], string> = {
  new: 'New',
  planned: 'Planned',
  working: 'Being worked on',
  done: 'Done',
  declined: 'Not planned',
};

/** An idea or issue like the one being typed (Sprint 30C). */
export interface SimilarItem {
  id: string;
  title: string;
  status: FeedbackItem['status'];
  votes: number;
  source: 'here' | 'everyone';
  score: number;
}

/** A "what's new" entry, published by the Unified Work Hub team (Sprint 30C). */
export interface ChangelogEntry {
  id: string;
  title: string;
  body: string;
  published_on: string;
  /** People who chose to be thanked by name for the ideas and issues this shipped (Sprint 46B). */
  thanks?: string[];
}

/** Your ideas and issues, rewards and badges (Sprint 46B). */
export interface Contributions {
  counts: { shared: number; taken_on: number; shipped: number };
  rewards_minor: number;
  credited: number;
  badges: { key: string; name: string; why: string; earned: boolean }[];
}

const SEEN_KEY = 'uwh.whats-new.seen';

/** The newest entry this person has opened, kept in this browser only. */
export function lastSeen(): string {
  try {
    return globalThis.localStorage?.getItem(SEEN_KEY) ?? '';
  } catch {
    return '';
  }
}

export function markSeen(id: string): void {
  try {
    globalThis.localStorage?.setItem(SEEN_KEY, id);
  } catch {
    // Private mode or blocked storage: the dot just shows again next time.
  }
}

/** How many entries are newer than the one last opened. */
export function unseenCount(entries: ChangelogEntry[], seen: string): number {
  const at = entries.findIndex((e) => e.id === seen);
  return at === -1 ? entries.length : at;
}

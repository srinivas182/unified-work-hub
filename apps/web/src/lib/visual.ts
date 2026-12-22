import { ArrowDown, ArrowUp, ChevronsUp, Minus, type LucideIcon } from 'lucide-react';

/** Shared look (Sprint 20A): faces and priority colours, the same on every screen. */
const avatarColours = [
  '#0F766E',
  '#7C3AED',
  '#B45309',
  '#2563EB',
  '#BE185D',
  '#15803D',
  '#9333EA',
  '#C2410C',
];

/** Up to two initials: "Lerato Nkosi" → "LN". */
export function initials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return '?';
  return (
    (parts[0]![0] ?? '') + (parts.length > 1 ? (parts[parts.length - 1]![0] ?? '') : '')
  ).toUpperCase();
}

/** The same person always gets the same colour. */
export function avatarColour(name: string): string {
  let h = 0;
  for (const c of name) h = (h * 31 + c.charCodeAt(0)) >>> 0;
  return avatarColours[h % avatarColours.length]!;
}

export type Priority = 'urgent' | 'high' | 'normal' | 'low';

export const priorityStyles: Record<
  Priority,
  { label: string; icon: LucideIcon; className: string; bar: string }
> = {
  urgent: {
    label: 'Urgent',
    icon: ChevronsUp,
    className: 'bg-red-100 text-red-700',
    bar: 'bg-red-500',
  },
  high: {
    label: 'High',
    icon: ArrowUp,
    className: 'bg-amber-100 text-amber-800',
    bar: 'bg-amber-500',
  },
  normal: {
    label: 'Normal',
    icon: Minus,
    className: 'bg-slate-100 text-slate-600',
    bar: 'bg-slate-300',
  },
  low: { label: 'Low', icon: ArrowDown, className: 'bg-sky-50 text-sky-700', bar: 'bg-sky-300' },
};

/** Any priority string, or "normal" when it isn't one we know. */
export function asPriority(priority: string): Priority {
  return priority in priorityStyles ? (priority as Priority) : 'normal';
}

/** The thin coloured edge on a card, by priority. */
export function priorityBar(priority: string): string {
  return priorityStyles[
    (priority as Priority) in priorityStyles ? (priority as Priority) : 'normal'
  ].bar;
}

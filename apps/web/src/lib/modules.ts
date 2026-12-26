import { useQuery } from '@tanstack/react-query';
import {
  Activity,
  Box,
  Briefcase,
  Building,
  Building2,
  CalendarDays,
  Clock,
  FileSignature,
  HardHat,
  Headset,
  House,
  IdCard,
  Inbox,
  KeyRound,
  Lightbulb,
  type LucideIcon,
  Megaphone,
  MessageCircle,
  Palmtree,
  Plug,
  Receipt,
  ScrollText,
  Server,
  Shield,
  ShoppingCart,
  Shuffle,
  Stamp,
  Timer,
  Truck,
  TrendingUp,
  WandSparkles,
  Workflow,
} from 'lucide-react';
import type { Me } from './api';
import { can, memberCompanies } from './permissions';
import { getJson } from './jobs';

/** One setting a module declares; Settings → Modules draws the form from these (ADR-0065). */
export interface ModuleSetting {
  key: string;
  label: string;
  type: 'boolean' | 'number' | 'text' | 'choice';
  default: boolean | number | string | null;
  help: string | null;
  options: { value: string; label: string }[];
  min: number | null;
  max: number | null;
}

export interface CompanyModule {
  key: string;
  name: string;
  summary: string;
  icon: string;
  core: boolean;
  can_switch_off: boolean;
  on: boolean;
  needs: { key: string; name: string; on: boolean }[];
  needed_by: string[];
  can_do: { label: string; sensitive: boolean }[];
  stores: { what: string; personal: boolean }[];
  uses: string[];
  settings: ModuleSetting[];
  values: Record<string, boolean | number | string | null>;
  /** Not in the package (Sprint 29A): which package has it, and whether it can be tried free. */
  locked?: { package: string | null; trial_days: number; can_try: boolean } | null;
}

export function useCompanyModules(companyId: string | undefined) {
  return useQuery({
    queryKey: ['company-modules', companyId],
    enabled: Boolean(companyId),
    queryFn: async () =>
      (await getJson<{ data: CompanyModule[] }>(`companies/${companyId}/modules`)).data,
  });
}

const icons: Record<string, LucideIcon> = {
  activity: Activity,
  box: Box,
  briefcase: Briefcase,
  building: Building,
  truck: Truck,
  'building-2': Building2,
  'calendar-days': CalendarDays,
  clock: Clock,
  'file-signature': FileSignature,
  'hard-hat': HardHat,
  headset: Headset,
  house: House,
  'id-card': IdCard,
  inbox: Inbox,
  'key-round': KeyRound,
  lightbulb: Lightbulb,
  megaphone: Megaphone,
  'message-circle': MessageCircle,
  palmtree: Palmtree,
  plug: Plug,
  receipt: Receipt,
  'scroll-text': ScrollText,
  server: Server,
  shield: Shield,
  'shopping-cart': ShoppingCart,
  shuffle: Shuffle,
  stamp: Stamp,
  timer: Timer,
  'trending-up': TrendingUp,
  'wand-sparkles': WandSparkles,
  workflow: Workflow,
};

export function moduleIcon(name: string): LucideIcon {
  return icons[name] ?? Box;
}

/**
 * Whether a module is on: in this company, or (without one) in at least one
 * company the person works in. Unknown means on, so nothing hides by mistake.
 */
/** Which package has a module this workspace's package doesn't include (Sprint 29A), or null. */
export function moduleLock(me: Me | undefined, key: string) {
  return me?.modules_locked?.[key] ?? null;
}

export function moduleOn(me: Me | undefined, key: string, companyId?: string): boolean {
  const off = me?.modules_off;
  if (!off) return true;
  if (companyId) return !(off[companyId] ?? []).includes(key);
  const companies = me?.workspace ? memberCompanies(me).map((c) => c.id) : Object.keys(off);
  if (companies.length === 0) return true;
  return companies.some((id) => !(off[id] ?? []).includes(key));
}

/**
 * Whether a menu item can be used anywhere (Sprint 53G): one company the person
 * works in has the module on and gives them the permission. Checking the two
 * separately showed Bookings to an IT technician because another company in
 * the group takes bookings.
 */
export function usableSomewhere(me: Me | undefined, permission?: string, module?: string): boolean {
  const companies = memberCompanies(me);
  if (!me?.permissions || companies.length === 0) {
    return (!permission || can(me, permission)) && (!module || moduleOn(me, module));
  }
  if (permission && me.permissions.group.includes(permission) && !module) return true;
  return companies.some(
    (c) => (!permission || can(me, permission, c.id)) && (!module || moduleOn(me, module, c.id)),
  );
}

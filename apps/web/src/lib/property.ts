import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/** Property (Sprint 28A, ADR-0070): units, leases, repairs and inspections. */
export interface LeaseSummary {
  id: string;
  tenant_name: string;
  ends_on: string;
  rent_minor: number;
  days_left: number;
}

export interface UnitCard {
  id: string;
  company_id: string;
  building: string | null;
  label: string;
  name: string;
  address: string | null;
  owner_name: string | null;
  owner_phone: string | null;
  owner_email: string | null;
  approval_limit_minor: number;
  lease: LeaseSummary | null;
  open_repairs: number;
  ending_soon: boolean;
}

export interface Lease {
  id: string;
  unit_id: string;
  tenant_name: string;
  tenant_phone: string | null;
  tenant_email: string | null;
  starts_on: string;
  ends_on: string;
  rent_minor: number;
  rent_now_minor: number;
  deposit_minor: number;
  escalation_bp: number;
  status: 'active' | 'ended';
  days_left: number;
  next_reminder: { kind: ReminderKind; on: string } | null;
}

export type ReminderKind = 'renewal' | 'escalation' | 'ingoing_copy' | 'outgoing';

export interface UnitDetail extends Omit<UnitCard, 'lease' | 'open_repairs' | 'ending_soon'> {
  can_manage: boolean;
  can_inspect: boolean;
  leases: Lease[];
  repairs: {
    id: string;
    job_id: string;
    status: RepairStatus;
    reference: string | null;
    title: string | null;
    quote_minor: number | null;
    contractor: string | null;
    fixed_at: string | null;
    created_at: string | null;
  }[];
  inspections: {
    id: string;
    lease_id: string;
    kind: 'ingoing' | 'outgoing';
    status: InspectionStatus;
    agent_signed_at: string | null;
    tenant_signed_at: string | null;
    created_at: string | null;
  }[];
}

export type RepairStatus =
  'new' | 'asked' | 'quoted' | 'waiting_owner' | 'approved' | 'declined' | 'fixed';

export interface Repair {
  id: string;
  job_id: string;
  unit: {
    id: string;
    name: string;
    limit_minor: number;
    owner_name: string | null;
    owner_phone: string | null;
    owner_email: string | null;
  } | null;
  contractor_name: string | null;
  contractor_phone: string | null;
  status: RepairStatus;
  quote_minor: number | null;
  quote_note: string | null;
  quote_photos: string[];
  quoted_at: string | null;
  approved_by: 'limit' | 'manager' | 'owner' | null;
  decided_by: string | null;
  decision_note: string | null;
  decided_at: string | null;
  fixed_note: string | null;
  fixed_photos: string[];
  fixed_at: string | null;
  asked_at: string | null;
}

export type Condition = 'good' | 'fair' | 'poor' | 'broken';
export type InspectionStatus = 'draft' | 'agent_signed' | 'signed';

export interface InspectionItem {
  name: string;
  condition: Condition | null;
  note: string | null;
  photos: { path: string; url: string }[];
  was: { condition: Condition | null; note: string | null; photos: string[] } | null;
}

export interface InspectionRoom {
  name: string;
  items: InspectionItem[];
}

export interface InspectionReport {
  id?: string;
  lease_id?: string;
  unit_id?: string;
  can_inspect?: boolean;
  tenant_phone?: string | null;
  kind: 'ingoing' | 'outgoing';
  status: InspectionStatus;
  unit: string | null;
  tenant_name: string | null;
  compared_with: string | null;
  ingoing_signed: boolean;
  rooms: InspectionRoom[];
  changes: {
    room: string;
    item: string;
    was: Condition | null;
    now: Condition;
    note: string | null;
  }[];
  done: number;
  total: number;
  agent_name: string | null;
  agent_signed_at: string | null;
  tenant_signed_name: string | null;
  tenant_signed_how: 'phone' | 'link' | null;
  tenant_comment: string | null;
  tenant_signed_at: string | null;
}

/** What a link hands back: the page address, the message and a WhatsApp link with it ready. */
export interface ShareLink {
  url: string;
  message: string;
  whatsapp: string;
}

export const conditions: { key: Condition; label: string; tone: string; on: string }[] = [
  { key: 'good', label: 'Good', tone: 'text-emerald-800', on: 'bg-emerald-600 text-white' },
  { key: 'fair', label: 'Fair', tone: 'text-sky-800', on: 'bg-sky-600 text-white' },
  { key: 'poor', label: 'Poor', tone: 'text-amber-900', on: 'bg-amber-500 text-white' },
  { key: 'broken', label: 'Broken', tone: 'text-red-800', on: 'bg-red-600 text-white' },
];

export function conditionLabel(c: Condition | null): string {
  return conditions.find((x) => x.key === c)?.label ?? 'Not checked';
}

export const repairStatus: Record<RepairStatus, { label: string; tone: string }> = {
  new: { label: 'No contractor yet', tone: 'bg-slate-100 text-slate-700' },
  asked: { label: 'Waiting for a quote', tone: 'bg-amber-100 text-amber-900' },
  quoted: { label: 'Quote in', tone: 'bg-sky-100 text-sky-900' },
  waiting_owner: { label: 'Waiting for the owner', tone: 'bg-amber-100 text-amber-900' },
  approved: { label: 'Approved: being fixed', tone: 'bg-sky-100 text-sky-900' },
  declined: { label: 'Owner declined', tone: 'bg-red-100 text-red-900' },
  fixed: { label: 'Fixed', tone: 'bg-emerald-100 text-emerald-900' },
};

export const reminderWords: Record<ReminderKind, string> = {
  renewal: 'Renewal reminder',
  escalation: 'Rent increase reminder',
  ingoing_copy: 'Send the ingoing report',
  outgoing: 'Book the outgoing inspection',
};

export function useUnits(q: string) {
  return useQuery({
    queryKey: ['property', 'units', q],
    queryFn: async () =>
      (
        await getJson<{ data: { can_manage: string[]; units: UnitCard[] } }>(
          `property/units${q ? `?q=${encodeURIComponent(q)}` : ''}`,
        )
      ).data,
  });
}

export function useUnit(id: string) {
  return useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['property', 'unit', id],
    queryFn: async () => (await getJson<{ data: UnitDetail }>(`property/units/${id}`)).data,
  });
}

export function useRepair(jobId: string) {
  return useQuery({
    throwOnError: false, // a small extra: it stays hidden if this fails
    queryKey: ['property', 'repair', jobId],
    queryFn: async () =>
      (
        await getJson<{
          data: {
            can_manage: boolean;
            repair: Repair | null;
            suggested_unit: { id: string; name: string; why: string } | null;
          };
        }>(`jobs/${jobId}/repair`)
      ).data,
  });
}

/** "R 8 500" from minor units; rand() rounds, this keeps the input friendly. */
export function toMinor(value: string): number {
  const n = Number(value.replace(/[^\d.,]/g, '').replace(',', '.'));
  return Number.isFinite(n) ? Math.round(n * 100) : 0;
}

export function percent(bp: number): string {
  return `${(bp / 100).toFixed(bp % 100 === 0 ? 0 : 1)}%`;
}

/** "+27834441212" → "083 444 1212" (other numbers as they are). */
export function phoneWords(phone: string | null | undefined): string {
  if (!phone) return '';
  const m = /^\+27(\d{2})(\d{3})(\d{4})$/.exec(phone);
  return m ? `0${m[1]} ${m[2]} ${m[3]}` : phone;
}

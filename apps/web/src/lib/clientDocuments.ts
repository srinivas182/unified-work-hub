import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/** A document asked of a client (FICA), Sprint 27A. */
export interface ClientDoc {
  id: string;
  kind: string;
  label: string;
  status: 'requested' | 'received' | 'accepted' | 'rejected' | 'expired';
  company_id: string;
  file_name: string | null;
  received_at: string | null;
  expires_on: string | null;
  reason: string | null;
  requested_on: string;
}

export interface ClientDocs {
  companies: string[];
  kinds: { key: string; label: string; valid_months: number | null }[];
  email: string | null;
  complete: boolean;
  documents: ClientDoc[];
}

export interface ClientDocsPage {
  company: { name: string | null; color: string | null };
  client: string;
  documents: {
    id: string;
    label: string;
    kind: string;
    status: ClientDoc['status'];
    reason: string | null;
    file_name: string | null;
  }[];
  matters: {
    reference: string;
    title: string;
    status: string;
    next_date: { label: string; due_on: string } | null;
  }[];
}

export const docStatus: Record<ClientDoc['status'], { label: string; tone: string }> = {
  requested: { label: 'Asked for', tone: 'bg-slate-100 text-slate-700' },
  received: { label: 'Sent: check it', tone: 'bg-amber-100 text-amber-900' },
  accepted: { label: 'On file', tone: 'bg-emerald-100 text-emerald-900' },
  rejected: { label: 'Sent back', tone: 'bg-red-100 text-red-900' },
  expired: { label: 'Ran out', tone: 'bg-slate-100 text-slate-500' },
};

/** null when the person can't handle client documents (the panel hides). */
export function useClientDocs(clientId: string) {
  return useQuery({
    throwOnError: false, // a small extra: it stays hidden if this fails
    queryKey: ['client-docs', clientId],
    retry: false,
    queryFn: async () => {
      try {
        return (await getJson<{ data: ClientDocs }>(`clients/${clientId}/documents`)).data;
      } catch {
        return null;
      }
    },
  });
}

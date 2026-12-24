/** "Your data" requests (Sprint 31D, ADR-0085). */
export interface PrivacyRequest {
  id: string;
  kind: 'export' | 'delete';
  status: 'preparing' | 'ready' | 'expired' | 'waiting' | 'done' | 'declined';
  note: string | null;
  answer: string | null;
  kept: string[];
  download_url: string | null;
  expires_at: string | null;
  due_on: string | null;
  decided_at: string | null;
  created_at: string;
  person?: string;
}

export interface MyPrivacy {
  requests: PrivacyRequest[];
  covers: string[];
  export_days: number;
  answer_days: number;
}

export function shortDate(iso: string | null): string {
  if (!iso) return '';
  return new Date(iso).toLocaleDateString('en-ZA', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  });
}

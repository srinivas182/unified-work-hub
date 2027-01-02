export interface DocumentSummary {
  id: string;
  company_id: string;
  job_id: string | null;
  title: string;
  source: 'template' | 'upload';
  status: 'draft' | 'out_for_signature' | 'completing' | 'signed' | 'declined' | 'voided';
  sha256: string;
  signed_sha256: string | null;
  sent_at: string | null;
  completed_at: string | null;
  signers: {
    id: string;
    name: string;
    email: string;
    status: 'pending' | 'viewed' | 'signed' | 'declined';
    signed_at: string | null;
    decline_reason: string | null;
  }[];
  can: { manage: boolean };
}

export interface DocumentTemplate {
  id: string;
  company_id: string | null;
  name: string;
  body: string;
  fields: string[];
  can_manage: boolean;
}

export const statusLabel: Record<DocumentSummary['status'], string> = {
  draft: 'Draft',
  out_for_signature: 'Waiting for signatures',
  completing: 'Signed: making the signed copy',
  signed: 'Signed',
  declined: 'Declined',
  voided: 'Cancelled',
};

/** Fields filled in for you when a document is made. */
export const automaticFields = ['company.name', 'date', 'job.reference', 'job.title'];

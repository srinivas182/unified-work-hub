import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';
import { sendJson } from './quotes';

/* OneDrive and Google Drive (Sprint 45C, ADR-0129). */

export type DriveProvider = 'microsoft' | 'google';

export interface DriveStatus {
  connection: {
    provider: DriveProvider;
    label: string;
    address: string;
    status: 'active' | 'needs_reconnect';
    last_error: string | null;
  } | null;
  available: { provider: DriveProvider; label: string; ready: boolean }[];
}

export interface DriveItem {
  id: string;
  name: string;
  folder: boolean;
  mime: string | null;
  size: number | null;
  modified_at: string | null;
  web_url: string;
}

export interface DriveLinkRow {
  id: string;
  job_id: string;
  provider: DriveProvider;
  name: string;
  mime: string | null;
  size: number | null;
  web_url: string;
  added_by: string | null;
  mine: boolean;
  added_at: string;
}

export interface DriveCopies {
  setting: {
    provider: DriveProvider;
    label: string;
    folder_id: string;
    folder_name: string;
    invoices: boolean;
    month_folders: boolean;
    by: string | null;
    mine: boolean;
  } | null;
  copies: {
    id: string;
    invoice_id: string;
    name: string;
    status: 'pending' | 'saved' | 'failed';
    web_url: string | null;
    last_error: string | null;
    attempts: number;
    at: string;
  }[];
  counts: { saved: number; failed: number };
}

export function useDriveStatus() {
  return useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['drives'],
    queryFn: async () => (await getJson<{ data: DriveStatus }>('drives')).data,
  });
}

export function useDriveBrowse(folder: string | null, q: string, enabled: boolean) {
  return useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['drives', 'browse', folder, q],
    enabled,
    retry: false,
    queryFn: async () =>
      (
        await getJson<{ data: DriveItem[] }>(
          `drives/browse?${new URLSearchParams({ ...(folder ? { folder } : {}), ...(q ? { q } : {}) })}`,
        )
      ).data,
  });
}

export function useJobDriveFiles(jobId: string) {
  return useQuery({
    queryKey: ['drives', 'job', jobId],
    queryFn: async () =>
      (await getJson<{ data: DriveLinkRow[] }>(`jobs/${jobId}/drive-files`)).data,
  });
}

export function useDriveCopies(companyId: string | null) {
  return useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['drives', 'copies', companyId],
    enabled: companyId !== null,
    queryFn: async () =>
      (await getJson<{ data: DriveCopies }>(`drives/copies?company_id=${companyId}`)).data,
  });
}

/** "1.2 MB", "820 KB". */
export function fileSize(bytes: number | null): string {
  if (bytes === null) return '';
  if (bytes >= 1048576) return `${(bytes / 1048576).toFixed(1)} MB`;
  return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/** A short plain word for a file type. */
export function fileKind(mime: string | null, name: string): string {
  const ext = name.split('.').pop()?.toLowerCase() ?? '';
  if (mime?.includes('pdf') || ext === 'pdf') return 'PDF';
  if (
    mime?.includes('spreadsheet') ||
    mime?.includes('excel') ||
    ['xlsx', 'xls', 'csv'].includes(ext)
  )
    return 'Sheet';
  if (mime?.includes('document') || mime?.includes('word') || ['docx', 'doc'].includes(ext))
    return 'Doc';
  if (mime?.includes('presentation') || ['pptx', 'ppt'].includes(ext)) return 'Slides';
  if (mime?.startsWith('image/') || ['jpg', 'jpeg', 'png', 'heic'].includes(ext)) return 'Photo';
  if (mime?.includes('drawing') || ['dwg', 'dxf'].includes(ext)) return 'Drawing';
  return 'File';
}

/** Connect OneDrive or Google Drive, coming back to this page. */
export async function connectDrive(provider: DriveProvider) {
  const r = await sendJson<{ data: { url: string } }>('POST', 'drives/connect', {
    provider,
    back: window.location.pathname,
  });
  window.location.assign(r.data.url);
}

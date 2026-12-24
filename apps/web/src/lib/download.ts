import { apiOrigin } from './api';

/** Fetch a file from the API with the session cookie and save it (Sprint 37C). */
export async function downloadFrom(path: string, fileName: string): Promise<boolean> {
  const response = await fetch(`${apiOrigin}/api/v1/${path}`, { credentials: 'include' });
  if (!response.ok) return false;
  const url = URL.createObjectURL(await response.blob());
  const a = document.createElement('a');
  a.href = url;
  a.download = fileName;
  a.click();
  URL.revokeObjectURL(url);
  return true;
}

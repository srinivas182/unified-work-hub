import { ShieldAlert } from 'lucide-react';
import { useQuery } from '@tanstack/react-query';
import { api, isSharedHost, unwrap } from '../lib/api';

/**
 * Shown while HQ has the workspace quarantined (Sprint 31C): you can still
 * see and download everything, but nothing can be changed or sent.
 */
export function ReadOnlyBar() {
  const workspace = useQuery({
    throwOnError: false, // a small extra: it stays hidden if this fails
    queryKey: ['workspace'],
    queryFn: async () =>
      (unwrap(await api.GET('/workspace')) as unknown as { data: { read_only?: boolean } }).data,
    enabled: !isSharedHost(),
    retry: false,
    staleTime: 60_000,
  });
  if (!workspace.data?.read_only) return null;
  return (
    <div
      role="status"
      className="flex items-start gap-3 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900 dark:border-red-800 dark:bg-red-950/40 dark:text-red-100"
    >
      <ShieldAlert aria-hidden className="mt-0.5 h-5 w-5 shrink-0" />
      <p>
        <b>Read-only for now.</b> Our team is checking something on this workspace, so nothing can
        be changed or sent at the moment. You can still see and download your work, and messages
        from customers keep arriving. The owner has an email with the details.
      </p>
    </div>
  );
}

import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Cloud, ExternalLink, RefreshCw } from 'lucide-react';
import { Button } from '../../components/ui';
import { DrivePicker } from '../../components/drive/DrivePicker';
import { useDriveCopies, useDriveStatus } from '../../lib/drives';
import { sendJson } from '../../lib/quotes';

/** Integrations: keep a PDF of every issued invoice in a company folder in OneDrive or Google Drive (Sprint 45C). */
export function DriveCopiesCard({ companyId }: { companyId: string }) {
  const qc = useQueryClient();
  const copies = useDriveCopies(companyId);
  const status = useDriveStatus();
  const [picking, setPicking] = useState(false);
  const s = copies.data?.setting ?? null;
  const refresh = () => qc.invalidateQueries({ queryKey: ['drives', 'copies', companyId] });
  if (copies.isError || !copies.data) return null;

  return (
    <section
      aria-labelledby="drive-copies"
      className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
    >
      <div className="flex flex-wrap items-center gap-2">
        <Cloud aria-hidden className="h-5 w-5 text-brand" />
        <h2 id="drive-copies" className="flex-1 font-semibold">
          Save invoices to Drive
        </h2>
        {s ? (
          <span className="rounded-full bg-emerald-50 px-2 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">
            On
          </span>
        ) : null}
      </div>
      {s ? (
        <>
          <p className="text-sm">
            Every invoice and credit note is saved as a PDF to{' '}
            <strong>
              {s.label} › {s.folder_name}
            </strong>
            {s.month_folders ? ', in a folder for each month' : ''}, using{' '}
            {s.mine ? 'your' : `${s.by ?? 'someone'}’s`} Drive. {copies.data.counts.saved} saved
            {copies.data.counts.failed > 0 ? `, ${copies.data.counts.failed} need attention` : ''}.
          </p>
          <div className="flex flex-wrap gap-2">
            <Button variant="secondary" onClick={() => setPicking(true)}>
              Change folder
            </Button>
            <Button
              variant="ghost"
              onClick={() =>
                void sendJson('PUT', 'drives/copies', {
                  company_id: companyId,
                  folder_id: null,
                }).then(refresh)
              }
            >
              Stop saving
            </Button>
          </div>
          {copies.data.copies.length > 0 ? (
            <ul className="divide-y divide-border rounded-lg border border-border text-sm">
              {copies.data.copies.slice(0, 6).map((c) => (
                <li key={c.id} className="flex min-h-11 items-center gap-3 px-3 py-2">
                  <span className="flex-1">{c.name}</span>
                  {c.status === 'saved' && c.web_url ? (
                    <a
                      href={c.web_url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="inline-flex items-center gap-1 text-emerald-800 hover:underline"
                    >
                      Saved <ExternalLink aria-hidden className="h-3 w-3" />
                    </a>
                  ) : c.status === 'failed' ? (
                    <>
                      <span className="text-red-800">{c.last_error}</span>
                      <Button
                        variant="ghost"
                        onClick={() =>
                          void sendJson('POST', `drives/copies/${c.id}/retry`).then(refresh)
                        }
                      >
                        <RefreshCw aria-hidden className="h-4 w-4" /> Try again
                      </Button>
                    </>
                  ) : (
                    <span className="text-text-muted">Saving…</span>
                  )}
                </li>
              ))}
            </ul>
          ) : null}
        </>
      ) : (
        <>
          <p className="text-sm text-text-muted">
            Keep a copy of every invoice and credit note in your accountant’s folder, automatically.
            Choose a folder in your OneDrive or Google Drive.
          </p>
          <div>
            <Button onClick={() => setPicking(true)}>
              {status.data?.connection ? 'Choose a folder' : 'Connect Drive and choose a folder'}
            </Button>
          </div>
        </>
      )}
      {picking ? (
        <DrivePicker
          title="Where should invoices go?"
          mode="folder"
          onClose={() => setPicking(false)}
          onPick={async ({ folder }) => {
            await sendJson('PUT', 'drives/copies', {
              company_id: companyId,
              folder_id: folder.id,
              folder_name: folder.name,
              invoices: true,
              month_folders: true,
            });
            setPicking(false);
            await refresh();
          }}
        />
      ) : null}
    </section>
  );
}

import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Cloud, ExternalLink, X } from 'lucide-react';
import { Button } from '../../components/ui';
import { DrivePicker } from '../../components/drive/DrivePicker';
import { fileKind, fileSize, useJobDriveFiles } from '../../lib/drives';
import { sendJson } from '../../lib/quotes';
import { confirmAction } from '../../lib/confirm';

/** Files from OneDrive or Google Drive on a job: links that open in Drive (Sprint 45C). */
export function JobDriveFiles({ jobId, canManage }: { jobId: string; canManage: boolean }) {
  const qc = useQueryClient();
  const files = useJobDriveFiles(jobId);
  const [picking, setPicking] = useState(false);
  const rows = files.data ?? [];
  const refresh = () => qc.invalidateQueries({ queryKey: ['drives', 'job', jobId] });

  return (
    <section
      aria-labelledby="drive-files"
      className="rounded-lg border border-border bg-surface p-4"
    >
      <div className="mb-2 flex items-center gap-2">
        <h2 id="drive-files" className="flex-1 font-semibold">
          From Drive
        </h2>
        <Button variant="secondary" onClick={() => setPicking(true)}>
          <Cloud aria-hidden className="h-4 w-4" />
          Add from Drive
        </Button>
      </div>
      {rows.length === 0 ? (
        <p className="text-sm text-text-muted">
          Attach plans, quotes or photos from OneDrive or Google Drive. They stay in Drive, so
          everyone sees the latest version.
        </p>
      ) : (
        <ul className="divide-y divide-border">
          {rows.map((f) => (
            <li key={f.id} className="flex min-h-11 items-center gap-3 py-2 text-sm">
              <span className="w-14 shrink-0 rounded bg-surface-muted px-1.5 py-0.5 text-center text-xs font-semibold">
                {fileKind(f.mime, f.name)}
              </span>
              <a
                href={f.web_url}
                target="_blank"
                rel="noopener noreferrer"
                className="flex flex-1 items-center gap-1 font-semibold text-brand hover:underline"
              >
                {f.name}
                <ExternalLink aria-hidden className="h-3 w-3" />
              </a>
              <span className="hidden text-xs text-text-muted sm:inline">
                {fileSize(f.size)} · {f.provider === 'google' ? 'Google Drive' : 'OneDrive'} ·{' '}
                {f.mine ? 'you' : (f.added_by ?? 'someone')}
              </span>
              {f.mine || canManage ? (
                <button
                  type="button"
                  aria-label={`Remove ${f.name}`}
                  className="rounded p-1 text-text-muted hover:bg-surface-muted"
                  onClick={() =>
                    void confirmAction(
                      `Remove ${f.name} from this job? The file stays in your drive.`,
                    ).then(async (ok) => {
                      if (ok) await sendJson('DELETE', `drive-files/${f.id}`).then(refresh);
                    })
                  }
                >
                  <X aria-hidden className="h-4 w-4" />
                </button>
              ) : null}
            </li>
          ))}
        </ul>
      )}
      {picking ? (
        <DrivePicker
          title="Add from Drive"
          mode="files"
          onClose={() => setPicking(false)}
          onPick={async ({ items }) => {
            await sendJson('POST', `jobs/${jobId}/drive-files`, {
              file_ids: items.map((i) => i.id),
            });
            setPicking(false);
            await refresh();
          }}
        />
      ) : null}
    </section>
  );
}

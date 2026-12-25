import { useState } from 'react';
import { ChevronRight, Cloud, FileText, Folder, Search } from 'lucide-react';
import { Button } from '../ui';
import {
  fileKind,
  fileSize,
  useDriveBrowse,
  useDriveStatus,
  type DriveItem,
  connectDrive,
} from '../../lib/drives';
import { Dialog } from '../../pages/stock/StockDialogs';

/** The Drive buttons when nothing is connected (or it needs connecting again). */
export function ConnectDrive({ intro }: { intro: string }) {
  const status = useDriveStatus();
  const c = status.data?.connection;
  return (
    <div className="flex flex-col items-start gap-3 rounded-lg border border-dashed border-border p-4 text-sm">
      <p>
        {c?.status === 'needs_reconnect'
          ? `${c.label} stopped accepting our access. Connect it again.`
          : intro}
      </p>
      <div className="flex flex-wrap gap-2">
        {(status.data?.available ?? []).map((p) => (
          <Button
            key={p.provider}
            variant="secondary"
            disabled={!p.ready}
            onClick={() => void connectDrive(p.provider)}
          >
            <Cloud aria-hidden className="h-4 w-4" />
            Connect {p.label}
            {!p.ready ? ' (not set up yet)' : ''}
          </Button>
        ))}
      </div>
    </div>
  );
}

/**
 * Browse your Drive: folders, a search, and ticking files (or choosing a folder).
 * The file stays in Drive; we keep a link.
 */
export function DrivePicker({
  title,
  mode,
  onClose,
  onPick,
}: {
  title: string;
  mode: 'files' | 'folder';
  onClose: () => void;
  onPick: (picked: {
    items: DriveItem[];
    folder: { id: string; name: string };
  }) => Promise<void> | void;
}) {
  const status = useDriveStatus();
  const connected = status.data?.connection?.status === 'active';
  const [trail, setTrail] = useState<{ id: string; name: string }[]>([
    { id: 'root', name: 'My Drive' },
  ]);
  const [q, setQ] = useState('');
  const [typed, setTyped] = useState('');
  const [picked, setPicked] = useState<Record<string, DriveItem>>({});
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const here = trail[trail.length - 1]!;
  const list = useDriveBrowse(here.id === 'root' ? null : here.id, q, connected);
  const items = (list.data ?? []).filter((i) => mode === 'files' || i.folder);
  const count = Object.keys(picked).length;

  async function done() {
    setBusy(true);
    setError(null);
    try {
      await onPick({ items: Object.values(picked), folder: here });
    } catch (e) {
      setError((e as { detail?: string }).detail ?? 'That didn’t work. Try again.');
      setBusy(false);
    }
  }

  return (
    <Dialog
      title={title}
      subtitle={
        status.data?.connection
          ? `${status.data.connection.label} · ${status.data.connection.address}`
          : undefined
      }
      onClose={onClose}
      wide
    >
      {!connected ? (
        <ConnectDrive intro="Connect your OneDrive or Google Drive to choose files. Only you can use your connection." />
      ) : (
        <div className="flex flex-col gap-3">
          <form
            className="flex gap-2"
            onSubmit={(e) => {
              e.preventDefault();
              setQ(typed.trim());
            }}
          >
            <label className="flex flex-1 items-center gap-2 rounded-md border border-border bg-surface px-3">
              <Search aria-hidden className="h-4 w-4 text-text-muted" />
              <span className="sr-only">Search your Drive</span>
              <input
                value={typed}
                onChange={(e) => setTyped(e.target.value)}
                placeholder="Search your Drive"
                className="min-h-11 flex-1 bg-transparent outline-none"
              />
            </label>
            <Button type="submit" variant="secondary">
              Search
            </Button>
          </form>
          <nav aria-label="Folder" className="flex flex-wrap items-center gap-1 text-sm">
            {q ? (
              <>
                <span className="font-semibold">Results for “{q}”</span>
                <button
                  type="button"
                  className="ml-2 text-brand underline"
                  onClick={() => {
                    setQ('');
                    setTyped('');
                  }}
                >
                  Back to folders
                </button>
              </>
            ) : (
              trail.map((t, i) => (
                <span key={t.id} className="flex items-center gap-1">
                  {i > 0 ? <ChevronRight aria-hidden className="h-3 w-3 text-text-muted" /> : null}
                  <button
                    type="button"
                    className={i === trail.length - 1 ? 'font-semibold' : 'text-brand underline'}
                    onClick={() => setTrail(trail.slice(0, i + 1))}
                  >
                    {t.name}
                  </button>
                </span>
              ))
            )}
          </nav>
          <ul className="max-h-80 divide-y divide-border overflow-y-auto rounded-lg border border-border">
            {list.isLoading ? <li className="p-3 text-sm text-text-muted">Loading…</li> : null}
            {list.isError ? (
              <li className="p-3 text-sm text-danger">
                {(list.error as { detail?: string }).detail ?? 'We couldn’t open your Drive.'}
              </li>
            ) : null}
            {!list.isLoading && items.length === 0 && !list.isError ? (
              <li className="p-3 text-sm text-text-muted">
                {mode === 'folder' ? 'No folders here.' : 'Nothing here.'}
              </li>
            ) : null}
            {items.map((i) =>
              i.folder ? (
                <li key={i.id}>
                  <button
                    type="button"
                    className="flex min-h-11 w-full items-center gap-3 px-3 text-left text-sm hover:bg-surface-muted"
                    onClick={() => {
                      setQ('');
                      setTyped('');
                      setTrail([...trail, { id: i.id, name: i.name }]);
                    }}
                  >
                    <Folder aria-hidden className="h-4 w-4 text-amber-600" />
                    <span className="flex-1 font-semibold">{i.name}</span>
                    <ChevronRight aria-hidden className="h-4 w-4 text-text-muted" />
                  </button>
                </li>
              ) : (
                <li key={i.id}>
                  <label className="flex min-h-11 cursor-pointer items-center gap-3 px-3 text-sm hover:bg-surface-muted">
                    <input
                      type="checkbox"
                      className="h-4 w-4"
                      checked={Boolean(picked[i.id])}
                      onChange={() =>
                        setPicked((p) => {
                          const n = { ...p };
                          if (n[i.id]) delete n[i.id];
                          else n[i.id] = i;
                          return n;
                        })
                      }
                    />
                    <FileText aria-hidden className="h-4 w-4 text-text-muted" />
                    <span className="flex-1">{i.name}</span>
                    <span className="text-xs text-text-muted">
                      {fileKind(i.mime, i.name)} {fileSize(i.size)}
                    </span>
                  </label>
                </li>
              ),
            )}
          </ul>
          {error ? (
            <p role="alert" className="text-sm text-danger">
              {error}
            </p>
          ) : null}
          <div className="flex items-center justify-end gap-2">
            <Button variant="ghost" onClick={onClose}>
              Cancel
            </Button>
            {mode === 'files' ? (
              <Button disabled={count === 0} loading={busy} onClick={() => void done()}>
                Attach {count > 0 ? `${count} file${count > 1 ? 's' : ''}` : 'files'}
              </Button>
            ) : (
              <Button loading={busy} disabled={Boolean(q)} onClick={() => void done()}>
                Use “{here.name}”
              </Button>
            )}
          </div>
        </div>
      )}
    </Dialog>
  );
}

import { useQueryClient } from '@tanstack/react-query';
import { Cloud } from 'lucide-react';
import { Button, Card } from '../../components/ui';
import { ConnectDrive } from '../../components/drive/DrivePicker';
import { useDriveStatus } from '../../lib/drives';
import { sendJson } from '../../lib/quotes';
import { confirmAction } from '../../lib/confirm';

/** Preferences: your own OneDrive or Google Drive (Sprint 45C). */
export function YourDriveCard() {
  const qc = useQueryClient();
  const status = useDriveStatus();
  if (status.isError || !status.data) return null;
  const c = status.data.connection;
  return (
    <Card title="Your Drive">
      {c && c.status === 'active' ? (
        <div className="flex flex-wrap items-center gap-3 text-sm">
          <Cloud aria-hidden className="h-5 w-5 text-brand" />
          <span className="flex-1">
            {c.label} connected as <strong>{c.address}</strong>. Only you can use it to attach
            files.
          </span>
          <Button
            variant="secondary"
            onClick={() =>
              void confirmAction(
                `Disconnect ${c.label}? Files you attached stay linked, but you can’t attach new ones until you connect again.`,
              ).then(async (ok) => {
                if (!ok) return;
                await sendJson('DELETE', 'drives/connection');
                await qc.invalidateQueries({ queryKey: ['drives'] });
              })
            }
          >
            Disconnect
          </Button>
        </div>
      ) : (
        <ConnectDrive intro="Connect OneDrive or Google Drive to attach files to jobs without downloading them." />
      )}
    </Card>
  );
}

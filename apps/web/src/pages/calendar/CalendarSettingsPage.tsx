import { useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';

interface ConnectionState {
  connection: {
    provider: 'microsoft' | 'google';
    address: string;
    status: string;
    problem: string | null;
    sync_deadlines: boolean;
    last_synced_at: string | null;
  } | null;
  providers: Record<'microsoft' | 'google', boolean>;
}

const notices: Record<string, { tone: 'success' | 'danger'; text: string }> = {
  done: {
    tone: 'success',
    text: 'Calendar connected. Your bookings will appear there within a few minutes.',
  },
  cancelled: { tone: 'danger', text: 'Connecting was cancelled. Nothing was changed.' },
  failed: { tone: 'danger', text: 'We couldn’t connect that calendar. Please try again.' },
  expired: { tone: 'danger', text: 'That took too long. Please start again.' },
};

/** Your own Outlook or Google calendar, synced both ways. */
export function CalendarSettingsPage() {
  const [params] = useSearchParams();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const state = useQuery({
    queryKey: ['calendar-connection'],
    queryFn: () => getJson<ConnectionState>('calendar/connection'),
  });
  const c = state.data?.connection;
  const notice = notices[params.get('connect') ?? ''];
  const refresh = () => queryClient.invalidateQueries({ queryKey: ['calendar-connection'] });

  async function connect(provider: 'microsoft' | 'google') {
    const result = await form.run(async () =>
      unwrap(await api.POST('/calendar/connection', { body: { provider } as never })),
    );
    const url = (result as { url?: string } | undefined)?.url;
    if (url) window.location.assign(url);
  }

  return (
    <div className="mx-auto flex max-w-2xl flex-col gap-4">
      <h1 className="text-2xl font-bold">Your calendar</h1>
      {notice ? <FormMessage tone={notice.tone} message={notice.text} /> : null}
      <Card
        title={
          c
            ? `Connected: ${c.provider === 'google' ? 'Google' : 'Outlook'}`
            : 'Connect your calendar'
        }
      >
        {c ? (
          <div className="flex flex-col gap-3 text-sm">
            <p>
              {c.address}
              {c.last_synced_at
                ? ` · checked ${new Date(c.last_synced_at).toLocaleTimeString('en-ZA')}`
                : ''}
            </p>
            {c.problem ? <p className="text-danger">{c.problem}</p> : null}
            <label className="flex items-center gap-2">
              <input
                type="checkbox"
                checked={c.sync_deadlines}
                onChange={async (e) => {
                  await api.PATCH('/calendar/connection', {
                    body: { sync_deadlines: e.currentTarget.checked } as never,
                  });
                  await refresh();
                }}
              />
              Put my job deadlines in my calendar
            </label>
            <p className="text-text-muted">
              Site visits and meetings you’re booked for appear in your calendar. Your own
              appointments show to colleagues only as “Busy”.
            </p>
            <div className="flex gap-2">
              {c.status !== 'active' ? (
                <Button onClick={() => void connect(c.provider)}>Connect again</Button>
              ) : null}
              <Button
                variant="ghost"
                onClick={async () => {
                  if (
                    !(await confirmAction(
                      'Disconnect your calendar? Entries we added there will be removed.',
                    ))
                  )
                    return;
                  await api.DELETE('/calendar/connection');
                  await refresh();
                }}
              >
                Disconnect
              </Button>
            </div>
          </div>
        ) : (
          <div className="flex flex-col gap-3 text-sm">
            <p>
              See your site visits, meetings and deadlines in the calendar you already use, and keep
              your colleagues’ view of your time up to date.
            </p>
            <div className="flex flex-wrap gap-2">
              <Button
                disabled={!state.data?.providers.microsoft}
                onClick={() => void connect('microsoft')}
              >
                Connect Outlook
              </Button>
              <Button
                variant="secondary"
                disabled={!state.data?.providers.google}
                onClick={() => void connect('google')}
              >
                Connect Google
              </Button>
            </div>
            <FormMessage message={form.message} />
          </div>
        )}
      </Card>
    </div>
  );
}

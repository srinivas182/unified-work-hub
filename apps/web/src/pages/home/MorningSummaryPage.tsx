import { type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';

interface Pref {
  morning_summary: boolean;
  channel: 'whatsapp' | 'email';
  hour: number;
  whatsapp_ready: boolean;
}

/** Your weekday morning summary: on WhatsApp or by email. */
export function MorningSummaryPage() {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const pref = useQuery({
    queryKey: ['morning-summary'],
    queryFn: async () => (await getJson<{ data: Pref }>('me/morning-summary')).data,
  });

  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const d = new FormData(e.currentTarget);
    const ok = await form.run(async () =>
      unwrap(
        await api.PUT('/me/morning-summary', {
          body: {
            morning_summary: d.get('on') === 'on',
            channel: String(d.get('channel')),
            hour: Number(d.get('hour')),
          } as never,
        }),
      ),
    );
    if (ok) void queryClient.invalidateQueries({ queryKey: ['morning-summary'] });
  }

  const p = pref.data;
  return (
    <div className="mx-auto flex max-w-2xl flex-col gap-4">
      <h1 className="text-2xl font-bold">Morning summary</h1>
      <p className="text-sm text-text-muted">
        On weekdays, a few lines about your day: what’s due, what’s late and what waits for your
        approval. Owners also get their company or group picture.
      </p>
      {p ? (
        <Card>
          <form onSubmit={(e) => void save(e)} className="flex flex-col gap-3 text-sm">
            <label className="flex items-center gap-2">
              <input type="checkbox" name="on" defaultChecked={p.morning_summary} /> Send me the
              morning summary
            </label>
            <fieldset className="flex flex-col gap-1">
              <legend className="font-semibold">How</legend>
              <label className="flex items-center gap-2">
                <input
                  type="radio"
                  name="channel"
                  value="whatsapp"
                  defaultChecked={p.channel === 'whatsapp'}
                />{' '}
                WhatsApp
              </label>
              {!p.whatsapp_ready ? (
                <p className="ml-6 text-xs text-text-muted">
                  Confirm your cell number first; until then it comes by email.
                </p>
              ) : null}
              <label className="flex items-center gap-2">
                <input
                  type="radio"
                  name="channel"
                  value="email"
                  defaultChecked={p.channel === 'email'}
                />{' '}
                Email
              </label>
            </fieldset>
            <label className="flex items-center gap-2">
              <span className="font-semibold">At</span>
              <select
                name="hour"
                defaultValue={String(p.hour)}
                className="min-h-11 rounded-md border border-border bg-surface px-3"
              >
                {[5, 6, 7, 8, 9, 10].map((h) => (
                  <option key={h} value={h}>{`${String(h).padStart(2, '0')}:00`}</option>
                ))}
              </select>
            </label>
            <FormMessage message={form.message} />
            <Button type="submit" className="self-start" loading={form.busy}>
              Save
            </Button>
          </form>
        </Card>
      ) : null}
    </div>
  );
}

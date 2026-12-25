import { SpeedCard } from './SpeedCard';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { moduleOn } from '../../lib/modules';
import { YourDriveCard } from './YourDriveCard';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { readThemeChoice, setThemeChoice, type ThemeChoice } from '../../lib/theme-mode';
import { FormMessage } from '../auth/AuthLayout';
import { YourDataCard } from './privacy/YourDataCard';

interface Prefs {
  theme: ThemeChoice;
  language: string;
  tours_done: string[];
  languages: string[];
}

const languageNames: Record<string, string> = { 'en-ZA': 'English (South Africa)' };

/** How the app looks for you. Only you see these. */
export function PreferencesPage() {
  const me = useMe();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const prefs = useQuery({
    queryKey: ['preferences'],
    queryFn: async () => (await getJson<{ data: Prefs }>('me/preferences')).data,
  });
  const theme = prefs.data?.theme ?? readThemeChoice();

  async function save(body: Partial<Prefs>) {
    const ok = await form.run(async () =>
      unwrap(await api.PUT('/me/preferences', { body: body as never })),
    );
    if (ok) {
      if (body.theme) setThemeChoice(body.theme);
      void queryClient.invalidateQueries({ queryKey: ['preferences'] });
    }
  }

  return (
    <div className="mx-auto flex max-w-2xl flex-col gap-4">
      <h1 className="text-2xl font-bold">Your preferences</h1>
      <SpeedCard />
      {moduleOn(me.data, 'drives') ? <YourDriveCard /> : null}
      <Card title="Light or dark">
        <fieldset className="flex flex-wrap gap-3 text-sm">
          <legend className="sr-only">Light or dark</legend>
          {(['system', 'light', 'dark'] as const).map((t) => (
            <label
              key={t}
              className={`flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 ${theme === t ? 'border-brand' : 'border-border'}`}
            >
              <input
                type="radio"
                name="theme"
                checked={theme === t}
                onChange={() => void save({ theme: t })}
              />
              {t === 'system' ? 'Same as my device' : t === 'light' ? 'Light' : 'Dark'}
            </label>
          ))}
        </fieldset>
      </Card>
      <Card title="Language">
        <div className="flex flex-col gap-1 text-sm">
          <select
            aria-label="Language"
            className="min-h-10 self-start rounded-md border border-border bg-surface px-2"
            value={prefs.data?.language ?? 'en-ZA'}
            onChange={(e) => void save({ language: e.target.value })}
          >
            {(prefs.data?.languages ?? ['en-ZA']).map((l) => (
              <option key={l} value={l}>
                {languageNames[l] ?? l}
              </option>
            ))}
          </select>
          <span className="text-xs text-text-muted">
            More languages are added as we open in each country.
          </span>
        </div>
      </Card>
      <Card title="Guided tours">
        <div className="flex flex-col gap-2 text-sm">
          <p>
            {prefs.data?.tours_done.length
              ? 'You’ve taken the tour. Show it again next time you open the app?'
              : 'The tour shows you around in a minute.'}
          </p>
          <button
            type="button"
            className="self-start underline"
            onClick={() => void save({ tours_done: [] })}
          >
            Show the tour again
          </button>
        </div>
      </Card>
      <FormMessage message={form.message} />
      <YourDataCard />
    </div>
  );
}

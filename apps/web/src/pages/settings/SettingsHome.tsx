import { useState } from 'react';
import { Link } from 'react-router';
import { isSimple, usableItem } from '../../app/access';
import { settingsAbout, settingsGroups } from '../../app/navigation';
import { useMe } from '../../lib/api';

/**
 * Settings (Sprint 57B): everything set up once, as cards on one page, instead of twenty
 * items in the menu. Each person sees only the cards they may use.
 */
export function SettingsHome() {
  const me = useMe();
  const [find, setFind] = useState('');
  const words = find.trim().toLowerCase();
  // Staff only change their own account (Sprint 57B).
  const simple = isSimple(me.data);
  const groups = settingsGroups
    .filter((g) => !simple || g.key === 'account')
    .map((g) => ({
      ...g,
      items: g.items.filter(
        (i) =>
          usableItem(me.data, i) &&
          (!words ||
            `${i.label} ${settingsAbout[i.to] ?? ''} ${i.keywords ?? ''}`
              .toLowerCase()
              .includes(words)),
      ),
    }))
    .filter((g) => g.items.length > 0);

  return (
    <div className="mx-auto flex max-w-6xl flex-col gap-6">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-bold">Settings</h1>
        <p className="text-sm text-text-muted">
          Everything you set up once, in one place. Pick what you want to change.
        </p>
      </header>
      <input
        type="search"
        aria-label="Search settings"
        placeholder="Search settings…"
        value={find}
        onChange={(e) => setFind(e.target.value)}
        className="min-h-11 w-full rounded-md border border-border bg-surface px-3 text-sm sm:w-96"
      />
      {groups.length === 0 ? (
        <p className="text-sm text-text-muted">No setting called that.</p>
      ) : null}
      {groups.map((g) => (
        <section key={g.key} aria-labelledby={`set-${g.key}`} className="flex flex-col gap-3">
          <h2 id={`set-${g.key}`} className="text-sm font-semibold text-text-muted">
            {g.label}
          </h2>
          <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {g.items.map((i) => (
              <li key={i.to}>
                <Link
                  to={i.to}
                  className="flex h-full items-start gap-3 rounded-lg border border-border bg-surface p-4 shadow-sm hover:border-brand"
                >
                  <span className="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-brand/10 text-brand">
                    <i.icon aria-hidden className="h-5 w-5" />
                  </span>
                  <span className="min-w-0">
                    <span className="block font-semibold">{i.label}</span>
                    <span className="block text-sm text-text-muted">{settingsAbout[i.to]}</span>
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        </section>
      ))}
    </div>
  );
}

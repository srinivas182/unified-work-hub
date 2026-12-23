import type { ReactNode } from 'react';
import { Link, useLocation } from 'react-router';
import { Lock, PowerOff } from 'lucide-react';
import { useMe } from '../lib/api';
import { moduleLock, moduleOn } from '../lib/modules';
import { moduleForPath } from './navigation';

/**
 * A page whose module is switched off or not in the package shows what to do
 * instead of an error (Sprint 29A): switch it on, try it free, or ask for it.
 */
export function ModuleGate({ children }: { children: ReactNode }) {
  const { pathname } = useLocation();
  const me = useMe();
  const mod = moduleForPath(pathname);
  if (!mod || !me.data || moduleOn(me.data, mod.key)) return <>{children}</>;
  const lock = moduleLock(me.data, mod.key);
  return (
    <section
      aria-label={`${mod.label} is off`}
      className="mx-auto mt-8 flex max-w-lg flex-col items-center gap-3 rounded-xl border border-border bg-surface p-8 text-center shadow-sm"
    >
      <span className="grid h-14 w-14 place-items-center rounded-full bg-background text-text-muted">
        {lock ? (
          <Lock aria-hidden className="h-7 w-7" />
        ) : (
          <PowerOff aria-hidden className="h-7 w-7" />
        )}
      </span>
      <h1 className="text-xl font-bold">
        {lock
          ? `${mod.label} is in ${lock.package ?? 'a bigger package'}`
          : `${mod.label} is switched off`}
      </h1>
      <p className="text-sm text-text-muted">
        {lock
          ? lock.can_try
            ? `Try it free for ${lock.trial_days} days: nothing is charged, and anything you add stays if you move to ${lock.package}.`
            : `You’ve tried it. Ask us to move you to ${lock.package ?? 'a package that has it'}; your information from the trial is still here.`
          : 'An owner switched it off for your companies. Its information is kept; switch it back on in Settings → Modules.'}
      </p>
      <Link
        to="/settings/modules"
        className="inline-flex min-h-11 items-center rounded-md bg-brand px-4 text-sm font-semibold text-white"
      >
        {lock?.can_try ? `Try ${mod.label} free` : 'Open Settings → Modules'}
      </Link>
    </section>
  );
}

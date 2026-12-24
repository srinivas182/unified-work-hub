import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, Gift, Sparkles } from 'lucide-react';
import { api, useMe } from '../lib/api';
import { daysLeftText, useGettingStarted } from '../lib/gettingStarted';
import { FormMessage } from '../pages/auth/AuthLayout';

/**
 * A slim bar for owners while the free trial runs (Sprint 29B): how long is
 * left, that no card is needed, and where to choose a package. Turns amber in
 * the last three days.
 */
export function TrialBar() {
  const me = useMe();
  const trial = me.data?.trial;
  if (!me.data?.permissions?.owner) return null;
  if (me.data.package_status === 'past_due')
    return (
      <div
        role="alert"
        className="mb-4 flex flex-wrap items-center gap-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-900"
      >
        <AlertTriangle aria-hidden className="h-4 w-4 shrink-0" />
        <span className="flex-1">
          <strong>This month’s payment didn’t go through.</strong> Nothing changes yet; fixing it
          takes a minute.
        </span>
        <Link to="/settings/plan" className="font-semibold underline">
          Fix it
        </Link>
      </div>
    );
  if (!trial) return null;
  const late = trial.days_left <= 3;
  return (
    <div
      role="status"
      className={`mb-4 flex flex-wrap items-center gap-2 rounded-lg px-3 py-2 text-sm ${late ? 'bg-amber-50 text-amber-900' : 'bg-brand/5 text-text'}`}
    >
      <Gift aria-hidden className="h-4 w-4 shrink-0" />
      <span className="flex-1">
        <strong>{daysLeftText(trial.days_left)}</strong> · {trial.package}, everything included. No
        card needed.
      </span>
      <Link to="/settings/plan" className="font-semibold underline">
        Choose a package
      </Link>
    </div>
  );
}

/**
 * On Home after sign-up (Sprint 29B): the hub we built from the description,
 * waiting to be checked. Also stops the tips when the email's link says so.
 */
export function HubToCheck() {
  const [params, setParams] = useSearchParams();
  const queryClient = useQueryClient();
  const [stopped, setStopped] = useState(false);
  const data = useGettingStarted();
  const stop = params.get('tips') === 'off';

  useEffect(() => {
    if (!stop) return;
    void api.POST('/setup/getting-started/tips-off').then(() => {
      setStopped(true);
      setParams({}, { replace: true });
      void queryClient.invalidateQueries({ queryKey: ['getting-started'] });
    });
  }, [stop, setParams, queryClient]);

  const description = data.data?.description;
  return (
    <>
      {stopped ? <FormMessage tone="success" message="Done: we won’t send any more tips." /> : null}
      {description ? (
        <section
          aria-label="Your hub is ready to check"
          className="flex flex-col gap-3 rounded-xl border border-brand/40 bg-gradient-to-r from-brand/10 to-transparent p-4 sm:flex-row sm:items-center"
        >
          <Sparkles aria-hidden className="h-8 w-8 shrink-0 text-brand" />
          <div className="flex-1">
            <h2 className="font-semibold">Your hub is ready to check</h2>
            <p className="text-sm text-text-muted">
              Built from “{description.length > 110 ? `${description.slice(0, 110)}…` : description}
              ”. Nothing changes until you say yes. About two minutes.
            </p>
          </div>
          <Link
            to="/setup?from=sign-up"
            className="inline-flex min-h-11 items-center justify-center rounded-md bg-brand px-4 text-sm font-semibold text-brand-contrast"
          >
            Check my hub
          </Link>
        </section>
      ) : null}
    </>
  );
}

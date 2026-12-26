import { useEffect, useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, Gift, Sparkles } from 'lucide-react';
import { api, unwrap, useMe } from '../lib/api';
import { field, useSubmit } from '../lib/forms';
import { Button, Field } from './ui';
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
  // Sprint 54B: today's email cap was reached; emails wait until tomorrow.
  if (me.data.sending_paused)
    return (
      <div
        role="alert"
        className="mb-4 flex flex-wrap items-center gap-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"
      >
        <AlertTriangle aria-hidden className="h-4 w-4 shrink-0" />
        <span className="flex-1">
          <strong>You’ve sent today’s emails.</strong> New workspaces can send a set number each day
          until the first payment, so nobody can misuse a free hub. More go out tomorrow.
        </span>
        <Link to="/settings/plan" className="font-semibold underline">
          Choose a package
        </Link>
      </div>
    );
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

/**
 * A demo hub from the website (Sprint 30A): keep it by adding your name,
 * email and a password. Nothing you set up is lost.
 */
export function DemoBar() {
  const me = useMe();
  const [open, setOpen] = useState(false);
  const [sent, setSent] = useState<string>();
  const form = useSubmit();
  if (!me.data?.demo) return null;

  async function keep(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const email = field(data, 'email');
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/me/keep', {
          body: { name: field(data, 'name'), email, password: String(data.get('password') ?? '') },
        }),
      ),
    );
    if (ok) setSent(email);
  }

  return (
    <div className="mb-4 flex flex-col gap-3 rounded-lg border border-brand/40 bg-brand/5 px-3 py-2 text-sm">
      <div className="flex flex-wrap items-center gap-2">
        <Sparkles aria-hidden className="h-4 w-4 shrink-0 text-brand" />
        <span className="flex-1">
          <strong>This is your demo hub.</strong>{' '}
          {sent
            ? `Check ${sent} to keep it.`
            : 'Keep it free: add your email. Nothing you set up is lost.'}
        </span>
        {sent ? null : (
          <button type="button" className="font-semibold underline" onClick={() => setOpen(!open)}>
            Keep my hub
          </button>
        )}
      </div>
      {open && !sent ? (
        <form className="grid gap-2 sm:grid-cols-4" onSubmit={(e) => void keep(e)} noValidate>
          <Field name="name" label="Your name" autoComplete="name" error={form.fieldErrors.name} />
          <Field
            name="email"
            type="email"
            label="Work email"
            autoComplete="email"
            error={form.fieldErrors.email}
          />
          <Field
            name="password"
            type="password"
            label="Password"
            autoComplete="new-password"
            error={form.fieldErrors.password}
          />
          <div className="flex items-end">
            <Button type="submit" loading={form.busy} className="w-full">
              Keep it
            </Button>
          </div>
          <div className="sm:col-span-4">
            <FormMessage message={form.message} />
          </div>
        </form>
      ) : null}
    </div>
  );
}

/** The link in the "keep your hub" email (Sprint 30A). */
export function KeepPage() {
  const [params] = useSearchParams();
  const queryClient = useQueryClient();
  const [result, setResult] = useState<{ tone: 'success' | 'danger'; text: string }>();
  const token = params.get('token');

  useEffect(() => {
    if (!token) return;
    void api.POST('/me/keep/confirm', { body: { token } }).then((r) => {
      setResult(
        r.data
          ? { tone: 'success', text: 'It’s yours. Everything you set up stays.' }
          : {
              tone: 'danger',
              text: 'That link is wrong or has expired. Add your email again to get a new one.',
            },
      );
      void queryClient.invalidateQueries({ queryKey: ['me'] });
    });
  }, [token, queryClient]);

  return (
    <div className="mx-auto flex max-w-md flex-col gap-3 py-10">
      <h1 className="text-2xl font-bold">Keep your hub</h1>
      <FormMessage
        tone={result?.tone}
        message={result?.text ?? (token ? 'Checking…' : 'This link is missing its code.')}
      />
      {result?.tone === 'success' ? (
        <Link to="/" className="font-semibold underline">
          Go to your hub
        </Link>
      ) : null}
    </div>
  );
}

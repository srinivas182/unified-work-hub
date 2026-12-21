import { useEffect, useRef } from 'react';
import { Link, useSearchParams } from 'react-router';
import { api, unwrap } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { AuthLayout, FormMessage } from './AuthLayout';

/** Opens the confirmation link, creates the workspace and moves to its address. */
export function ConfirmSignUpPage({
  go = (url: string) => window.location.assign(url),
}: {
  go?: (url: string) => void;
}) {
  const [params] = useSearchParams();
  const form = useSubmit();
  const started = useRef(false);

  useEffect(() => {
    const token = params.get('token');
    if (!token || started.current) return;
    started.current = true;
    void form
      .run(async () => unwrap(await api.POST('/sign-up/confirm', { body: { token } })))
      .then((result) => {
        if (!result) return;
        const body = result as unknown as { workspace_url: string; handoff_code: string };
        const url = new URL('/welcome', body.workspace_url);
        url.searchParams.set('code', body.handoff_code);
        go(url.toString());
      });
  }, [go, params, form]); // runs once: guarded by `started`

  return (
    <AuthLayout title={form.message ? 'That link didn’t work' : 'Creating your workspace…'}>
      <FormMessage
        message={
          params.get('token')
            ? form.message
            : 'This link is missing its code. Open the link from the email again.'
        }
      />
      {form.message ? (
        <p className="mt-4 text-sm">
          <Link to="/sign-up" className="font-semibold text-brand underline">
            Sign up again
          </Link>
        </p>
      ) : null}
    </AuthLayout>
  );
}

/** First stop on a new workspace's address: signs in with the handoff code. */
export function WelcomePage({
  go = (url: string) => window.location.replace(url),
}: {
  go?: (url: string) => void;
}) {
  const [params] = useSearchParams();
  const form = useSubmit();
  const started = useRef(false);

  useEffect(() => {
    const code = params.get('code');
    if (!code || started.current) return;
    started.current = true;
    void form
      .run(async () => unwrap(await api.POST('/auth/handoff', { body: { code } })))
      .then((result) => {
        if (result) go('/');
      });
  }, [go, params, form]); // runs once: guarded by `started`

  return (
    <AuthLayout title={form.message ? 'Please sign in' : 'Welcome! Getting things ready…'}>
      <FormMessage message={form.message} />
      {form.message ? (
        <Link to="/sign-in" className="font-semibold text-brand underline">
          Sign in
        </Link>
      ) : null}
    </AuthLayout>
  );
}

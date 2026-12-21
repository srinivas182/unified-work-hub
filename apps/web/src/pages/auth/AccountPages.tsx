import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router';
import { asProblem, type ApiProblem } from '@uwh/api-client';
import { Button, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { field, useSubmit } from '../../lib/forms';
import { AuthLayout, FormMessage } from './AuthLayout';

/** "Find my workspace" on the shared address. Results are emailed, never shown. */
export function FindWorkspacePage() {
  const [sent, setSent] = useState(false);
  const form = useSubmit();

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const identifier = field(new FormData(event.currentTarget), 'identifier');
    // Served by the control plane (not part of the cell API contract).
    const ok = await form.run(async () => {
      const response = await fetch('/api/v1/workspaces/find', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ identifier }),
      });
      if (!response.ok)
        throw (
          asProblem(await response.json().catch(() => null)) ??
          ({ type: 'about:blank', title: 'Error', status: response.status } satisfies ApiProblem)
        );
      return true;
    });
    if (ok) setSent(true);
  }

  return sent ? (
    <AuthLayout
      title="Check your email"
      intro="If that address belongs to a workspace, we’ve emailed you its link."
    />
  ) : (
    <AuthLayout
      title="Find your workspace"
      intro="Type the email address you use for work. We’ll email you the link to your workspace."
    >
      <form className="flex flex-col gap-4" onSubmit={onSubmit} noValidate>
        <FormMessage message={form.message} />
        <Field
          name="identifier"
          type="email"
          label="Work email"
          autoComplete="email"
          required
          error={form.fieldErrors.identifier}
        />
        <Button type="submit" loading={form.busy}>
          Email me the link
        </Button>
      </form>
    </AuthLayout>
  );
}

export function ForgotPasswordPage() {
  const [sent, setSent] = useState(false);
  const form = useSubmit();

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const email = field(new FormData(event.currentTarget), 'email');
    const ok = await form.run(async () =>
      unwrap(await api.POST('/auth/forgot-password', { body: { email } })),
    );
    if (ok) setSent(true);
  }

  return sent ? (
    <AuthLayout
      title="Check your email"
      intro="If that address has an account here, we’ve sent a link to choose a new password. It works for 60 minutes."
      footer={
        <Link to="/sign-in" className="font-semibold text-brand underline">
          Back to sign in
        </Link>
      }
    />
  ) : (
    <AuthLayout title="Forgot your password?" intro="We’ll email you a link to choose a new one.">
      <form className="flex flex-col gap-4" onSubmit={onSubmit} noValidate>
        <FormMessage message={form.message} />
        <Field
          name="email"
          type="email"
          label="Email"
          autoComplete="email"
          required
          error={form.fieldErrors.email}
        />
        <Button type="submit" loading={form.busy}>
          Send the link
        </Button>
      </form>
    </AuthLayout>
  );
}

export function ResetPasswordPage() {
  const [params] = useSearchParams();
  const [done, setDone] = useState(false);
  const form = useSubmit();

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const password = String(new FormData(event.currentTarget).get('password') ?? '');
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/auth/reset-password', {
          body: { token: params.get('token') ?? '', email: params.get('email') ?? '', password },
        }),
      ),
    );
    if (ok) setDone(true);
  }

  return done ? (
    <AuthLayout
      title="Password changed"
      intro="You’ve been signed out on your other devices."
      footer={
        <Link to="/sign-in" className="font-semibold text-brand underline">
          Sign in
        </Link>
      }
    />
  ) : (
    <AuthLayout title="Choose a new password">
      <form className="flex flex-col gap-4" onSubmit={onSubmit} noValidate>
        <FormMessage message={form.message} />
        <Field
          name="password"
          type="password"
          label="New password"
          hint="At least 12 characters."
          autoComplete="new-password"
          required
          error={form.fieldErrors.password}
        />
        <Button type="submit" loading={form.busy}>
          Save my new password
        </Button>
      </form>
    </AuthLayout>
  );
}

interface InvitationDetails {
  company: string | null;
  workspace: string | null;
  invited_by: string | null;
  email: string | null;
  phone: string | null;
}

/** Opening an invitation link: create an account, or accept as the signed-in person. */
export function AcceptInvitationPage() {
  const [params] = useSearchParams();
  const token = params.get('token') ?? '';
  const [details, setDetails] = useState<InvitationDetails>();
  const [joined, setJoined] = useState(false);
  const load = useSubmit();
  const form = useSubmit();
  const started = useRef(false);

  useEffect(() => {
    if (!token || started.current) return;
    started.current = true;
    void load
      .run(async () =>
        unwrap(await api.GET('/invitations/open/{token}', { params: { path: { token } } })),
      )
      .then((r) => {
        if (r) setDetails((r as unknown as { data: InvitationDetails }).data);
      });
  }, [token, load]);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const email = field(data, 'email');
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/invitations/open/{token}/accept', {
          params: { path: { token } },
          body: {
            name: field(data, 'name'),
            password: String(data.get('password') ?? ''),
            ...(email ? { email } : {}),
          },
        }),
      ),
    );
    if (ok) setJoined(true);
  }

  if (joined) {
    return (
      <AuthLayout
        title="You’re in"
        intro={`Your account is ready. Sign in to start working with ${details?.company ?? 'your team'}.`}
        footer={
          <Link to="/sign-in" className="font-semibold text-brand underline">
            Sign in
          </Link>
        }
      />
    );
  }

  if (!details) {
    return (
      <AuthLayout title={load.message ? 'Invitation not found' : 'Opening your invitation…'}>
        <FormMessage
          message={
            token
              ? load.message
              : 'This link is missing its code. Open the link you were sent again.'
          }
        />
      </AuthLayout>
    );
  }

  return (
    <AuthLayout
      title={`Join ${details.company ?? details.workspace ?? 'your team'}`}
      intro={`${details.invited_by ?? 'Someone'} invited you. Create your account to accept.`}
      footer={
        <>
          Already have an account?{' '}
          <Link to="/sign-in" className="font-semibold text-brand underline">
            Sign in
          </Link>
          , then open the link again.
        </>
      }
    >
      <form className="flex flex-col gap-4" onSubmit={onSubmit} noValidate>
        <FormMessage message={form.message} />
        {details.email ? <Field label="Email" value={details.email} readOnly /> : null}
        {details.phone ? <Field label="Cell number" value={details.phone} readOnly /> : null}
        <Field
          name="name"
          label="Your name"
          autoComplete="name"
          required
          error={form.fieldErrors.name}
        />
        {details.phone ? (
          <Field
            name="email"
            type="email"
            label="Email (optional)"
            hint="Lets us email you password reset links."
            error={form.fieldErrors.email}
          />
        ) : null}
        <Field
          name="password"
          type="password"
          label="Choose a password"
          hint="At least 12 characters."
          autoComplete="new-password"
          required
          error={form.fieldErrors.password}
        />
        <Button type="submit" loading={form.busy}>
          Create my account
        </Button>
      </form>
    </AuthLayout>
  );
}

interface InviteLinkDetails {
  company: string | null;
  workspace: string | null;
  role_name: string;
  allowed_domain: string | null;
}

/** Someone opened a shared invite link: they ask to join, and an admin approves them. */
export function JoinWithLinkPage() {
  const [params] = useSearchParams();
  const token = params.get('token') ?? '';
  const [details, setDetails] = useState<InviteLinkDetails>();
  const [asked, setAsked] = useState(false);
  const load = useSubmit();
  const form = useSubmit();
  const started = useRef(false);

  useEffect(() => {
    if (!token || started.current) return;
    started.current = true;
    void load
      .run(async () =>
        unwrap(await api.GET('/invite-links/open/{token}', { params: { path: { token } } })),
      )
      .then((r) => {
        if (r) setDetails((r as unknown as { data: InviteLinkDetails }).data);
      });
  }, [token, load]);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/invite-links/open/{token}/join', {
          params: { path: { token } },
          body: {
            name: field(data, 'name'),
            email: field(data, 'email'),
            password: String(data.get('password') ?? ''),
          },
        }),
      ),
    );
    if (ok) setAsked(true);
  }

  if (asked) {
    return (
      <AuthLayout
        title="Request sent"
        intro={`An admin at ${details?.company ?? 'the company'} will approve you. Then you can sign in with your email and password.`}
      />
    );
  }

  if (!details) {
    return (
      <AuthLayout title={load.message ? 'Link not found' : 'Opening the link…'}>
        <FormMessage
          message={
            token
              ? load.message
              : 'This link is missing its code. Open the link you were sent again.'
          }
        />
      </AuthLayout>
    );
  }

  return (
    <AuthLayout
      title={`Join ${details.company ?? details.workspace ?? 'the team'}`}
      intro={`You’ll join as ${details.role_name}. An admin approves everyone who uses this link.`}
      footer={
        <>
          Already have an account here?{' '}
          <Link to="/sign-in" className="font-semibold text-brand underline">
            Sign in
          </Link>
          , then open the link again.
        </>
      }
    >
      <form className="flex flex-col gap-4" onSubmit={onSubmit} noValidate>
        <FormMessage message={form.message} />
        <Field
          name="name"
          label="Your name"
          autoComplete="name"
          required
          error={form.fieldErrors.name}
        />
        <Field
          name="email"
          type="email"
          label="Email"
          autoComplete="email"
          required
          {...(details.allowed_domain
            ? { hint: `Use your @${details.allowed_domain} address.` }
            : {})}
          error={form.fieldErrors.email}
        />
        <Field
          name="password"
          type="password"
          label="Choose a password"
          hint="At least 12 characters."
          autoComplete="new-password"
          required
          error={form.fieldErrors.password}
        />
        <Button type="submit" loading={form.busy}>
          Ask to join
        </Button>
      </form>
    </AuthLayout>
  );
}

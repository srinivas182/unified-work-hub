import { useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { Button, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { field, useSubmit } from '../../lib/forms';
import { AuthLayout, FormMessage } from './AuthLayout';

/** Sign up on the shared address. Nothing is created until the email is confirmed. */
export function SignUpPage() {
  const [sentTo, setSentTo] = useState<string>();
  const form = useSubmit();

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const email = field(data, 'email');
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/sign-up', {
          body: {
            name: field(data, 'name'),
            email,
            password: String(data.get('password') ?? ''),
            company_name: field(data, 'company_name'),
          },
        }),
      ),
    );
    if (ok) setSentTo(email);
  }

  if (sentTo) {
    return (
      <AuthLayout
        title="Check your email"
        intro={
          <>
            We sent a link to <strong>{sentTo}</strong>. Open it to create your workspace. It works
            for 24 hours.
          </>
        }
      >
        <p className="text-sm text-text-muted">
          No email? Check your spam folder, or sign up again.
        </p>
      </AuthLayout>
    );
  }

  return (
    <AuthLayout
      title="Create your workspace"
      intro="Set up your business in a few minutes. You can add more companies and people later."
      footer={
        <>
          Already have a workspace?{' '}
          <Link to="/find-workspace" className="font-semibold text-brand underline">
            Find it
          </Link>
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
          name="company_name"
          label="Business name"
          hint="Your workspace address is made from this."
          autoComplete="organization"
          required
          error={form.fieldErrors.company_name}
        />
        <Field
          name="email"
          type="email"
          label="Work email"
          autoComplete="email"
          required
          error={form.fieldErrors.email}
        />
        <Field
          name="password"
          type="password"
          label="Password"
          hint="At least 12 characters. A short sentence is easy to remember and hard to guess."
          autoComplete="new-password"
          required
          error={form.fieldErrors.password}
        />
        <Button type="submit" loading={form.busy}>
          Create my workspace
        </Button>
      </form>
    </AuthLayout>
  );
}

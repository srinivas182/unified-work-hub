import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Button, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { field, useSubmit } from '../../lib/forms';
import { AuthLayout, FormMessage } from './AuthLayout';

type Step = 'password' | 'code';

/** Sign in to this workspace, with the two-step code when it's on. */
export function SignInPage() {
  const [step, setStep] = useState<Step>('password');
  const [useRecovery, setUseRecovery] = useState(false);
  const form = useSubmit();
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  async function finish(status: string) {
    await queryClient.invalidateQueries({ queryKey: ['me'] });
    navigate(status === 'two_factor_setup_required' ? '/two-factor/setup' : '/', { replace: true });
  }

  async function onPassword(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const result = await form.run(async () =>
      unwrap(
        await api.POST('/auth/sign-in', {
          body: {
            identifier: field(data, 'identifier'),
            password: String(data.get('password') ?? ''),
          },
        }),
      ),
    );
    if (!result) return;
    if (result.status === 'two_factor_required') setStep('code');
    else await finish(result.status);
  }

  async function onCode(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const result = await form.run(async () =>
      unwrap(await api.POST('/auth/two-factor-challenge', { body: { code: field(data, 'code') } })),
    );
    if (result) await finish('signed_in');
  }

  if (step === 'code' && form.code !== 'two-factor-expired') {
    return (
      <AuthLayout
        title="Enter your code"
        intro={
          useRecovery
            ? 'Type one of the recovery codes you saved when you set up two-step sign-in. Each works once.'
            : 'Open your authenticator app and type the 6-digit code for Unified Work Hub.'
        }
      >
        <form className="flex flex-col gap-4" onSubmit={onCode} noValidate>
          <FormMessage message={form.message} />
          <Field
            key={useRecovery ? 'recovery' : 'totp'}
            name="code"
            label={useRecovery ? 'Recovery code' : '6-digit code'}
            autoComplete="one-time-code"
            inputMode={useRecovery ? 'text' : 'numeric'}
            autoFocus
            required
            error={form.fieldErrors.code}
          />
          <Button type="submit" loading={form.busy}>
            Sign in
          </Button>
          <button
            type="button"
            className="text-sm font-semibold text-brand underline"
            onClick={() => setUseRecovery((v) => !v)}
          >
            {useRecovery ? 'Use my authenticator app instead' : 'I can’t use my authenticator app'}
          </button>
        </form>
      </AuthLayout>
    );
  }

  return (
    <AuthLayout
      title="Sign in"
      footer={
        <Link to="/forgot-password" className="font-semibold text-brand underline">
          Forgot your password?
        </Link>
      }
    >
      <form className="flex flex-col gap-4" onSubmit={onPassword} noValidate>
        <FormMessage message={form.code === 'two-factor-expired' ? form.message : form.message} />
        <Field
          name="identifier"
          label="Email or cell number"
          autoComplete="username"
          autoFocus
          required
          error={form.fieldErrors.identifier}
        />
        <Field
          name="password"
          type="password"
          label="Password"
          autoComplete="current-password"
          required
          error={form.fieldErrors.password}
        />
        <Button type="submit" loading={form.busy}>
          Continue
        </Button>
      </form>
    </AuthLayout>
  );
}

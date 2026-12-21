import { useEffect, useRef, useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { field, useSubmit } from '../../lib/forms';
import { AuthLayout, FormMessage } from '../auth/AuthLayout';

interface Enrolment {
  secret: string;
  otpauth_uri: string;
  qr_svg: string;
}

/** Shows recovery codes once, with copy and download. */
export function RecoveryCodes({ codes, onDone }: { codes: string[]; onDone: () => void }) {
  const text = codes.join('\n');
  return (
    <div className="flex flex-col gap-4">
      <p className="text-sm">
        Keep these somewhere safe, like a password manager. Each one signs you in once if you lose
        your phone.
        <strong> You won’t see them again.</strong>
      </p>
      <ul
        aria-label="Recovery codes"
        className="grid grid-cols-2 gap-2 rounded-md bg-background p-3 font-mono text-sm"
      >
        {codes.map((code) => (
          <li key={code}>{code}</li>
        ))}
      </ul>
      <div className="flex flex-wrap gap-2">
        <Button
          type="button"
          variant="secondary"
          onClick={() => void navigator.clipboard?.writeText(text)}
        >
          Copy codes
        </Button>
        <a
          className="inline-flex min-h-11 items-center rounded-md border border-border px-4 text-sm font-semibold"
          href={`data:text/plain;charset=utf-8,${encodeURIComponent(text)}`}
          download="unified-work-hub-recovery-codes.txt"
        >
          Download
        </a>
      </div>
      <Button type="button" onClick={onDone}>
        I’ve saved my codes
      </Button>
    </div>
  );
}

/** Set up two-step sign-in: scan, confirm with a code, save recovery codes. */
export function TwoFactorSetupPage() {
  const [enrolment, setEnrolment] = useState<Enrolment>();
  const [codes, setCodes] = useState<string[]>();
  const start = useSubmit();
  const confirm = useSubmit();
  const started = useRef(false);
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  useEffect(() => {
    if (started.current) return;
    started.current = true;
    void start
      .run(async () => unwrap(await api.POST('/me/two-factor')))
      .then((r) => {
        if (r) setEnrolment((r as unknown as { data: Enrolment }).data);
      });
  }, [start]);

  async function onConfirm(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const code = field(new FormData(event.currentTarget), 'code');
    const result = await confirm.run(async () =>
      unwrap(await api.POST('/me/two-factor/confirm', { body: { code } })),
    );
    if (result)
      setCodes((result as unknown as { data: { recovery_codes: string[] } }).data.recovery_codes);
  }

  async function done() {
    await queryClient.invalidateQueries({ queryKey: ['me'] });
    navigate('/', { replace: true });
  }

  return (
    <AuthLayout
      title={codes ? 'Save your recovery codes' : 'Set up two-step sign-in'}
      intro={
        codes
          ? undefined
          : 'Each time you sign in, you’ll also type a code from an app on your phone. It keeps your account safe even if your password leaks.'
      }
    >
      {codes ? (
        <RecoveryCodes codes={codes} onDone={() => void done()} />
      ) : (
        <div className="flex flex-col gap-4">
          <FormMessage message={start.message} />
          <Card title="1. Scan this with your authenticator app">
            <p className="mb-3 text-sm text-text-muted">
              For example Google Authenticator, Microsoft Authenticator or 1Password.
            </p>
            {enrolment ? (
              <>
                {/* As an image, so the SVG can never run scripts in the page. */}
                <img
                  className="mx-auto w-48"
                  alt="QR code for your authenticator app"
                  src={`data:image/svg+xml;charset=utf-8,${encodeURIComponent(enrolment.qr_svg)}`}
                />
                <p className="mt-3 text-xs text-text-muted">
                  Can’t scan? Type this key instead:{' '}
                  <code className="break-all font-mono">{enrolment.secret}</code>
                </p>
              </>
            ) : (
              <p className="text-sm">Loading…</p>
            )}
          </Card>
          <form className="flex flex-col gap-4" onSubmit={onConfirm} noValidate>
            <FormMessage message={confirm.message} />
            <Field
              name="code"
              label="2. Type the 6-digit code it shows"
              inputMode="numeric"
              autoComplete="one-time-code"
              required
              error={confirm.fieldErrors.code}
            />
            <Button type="submit" loading={confirm.busy} disabled={!enrolment}>
              Turn on two-step sign-in
            </Button>
          </form>
        </div>
      )}
    </AuthLayout>
  );
}

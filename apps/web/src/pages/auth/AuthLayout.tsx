import type { ReactNode } from 'react';
import { t } from '@uwh/i18n';
import { CompanyMark } from '../../lib/branding';
import { useBranding } from '../../lib/branding-context';

/** Centred card for sign-in, sign-up and other account pages. */
export function AuthLayout({
  title,
  intro,
  children,
  footer,
}: {
  title: string;
  intro?: ReactNode;
  children?: ReactNode;
  footer?: ReactNode;
}) {
  const { company } = useBranding();
  return (
    <div className="flex min-h-screen items-center justify-center bg-background p-4">
      <div className="w-full max-w-md">
        {/* Clients see the company, not Unified Work Hub (UX principles). */}
        <p className="mb-6 flex items-center justify-center gap-2 font-bold">
          <CompanyMark company={company} />
          {company?.name ?? t('app.name')}
        </p>
        <main className="rounded-lg border border-border bg-surface p-6 shadow-sm">
          <h1 className="text-xl font-bold">{title}</h1>
          {intro ? <div className="mt-2 text-sm text-text-muted">{intro}</div> : null}
          {children ? <div className="mt-5">{children}</div> : null}
        </main>
        {footer ? <div className="mt-4 text-center text-sm">{footer}</div> : null}
      </div>
    </div>
  );
}

/** Message for the whole form, read out by screen readers. */
export function FormMessage({
  message,
  tone = 'danger',
}: {
  message?: string | undefined;
  tone?: 'danger' | 'success';
}) {
  if (!message) return null;
  return (
    <p
      role={tone === 'danger' ? 'alert' : 'status'}
      className={`rounded-md px-3 py-2 text-sm ${tone === 'danger' ? 'bg-red-50 text-danger' : 'bg-green-50 text-success'}`}
    >
      {message}
    </p>
  );
}

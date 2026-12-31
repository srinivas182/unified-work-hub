/**
 * Design system v1 components. Accessible by default (WCAG 2.2 AA), themed via
 * company tokens, and written in plain language per docs/ux/principles.md.
 */
import {
  forwardRef,
  useId,
  useState,
  type ButtonHTMLAttributes,
  type InputHTMLAttributes,
  type ReactNode,
} from 'react';
import { Eye, EyeOff, Sparkles, type LucideIcon } from 'lucide-react';
import { asPriority, avatarColour, initials, priorityStyles } from '../../lib/visual';

type ButtonVariant = 'primary' | 'secondary' | 'danger' | 'ghost';

const buttonStyles: Record<ButtonVariant, string> = {
  primary: 'bg-brand text-brand-contrast hover:opacity-90',
  secondary: 'bg-surface text-text border border-border hover:bg-background',
  danger: 'bg-danger text-white hover:opacity-90',
  ghost: 'bg-transparent text-text hover:bg-background',
};

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: ButtonVariant;
  /** Shows a busy state and prevents double submission. */
  loading?: boolean;
}

export const Button = forwardRef<HTMLButtonElement, ButtonProps>(function Button(
  { variant = 'primary', loading = false, disabled, className = '', children, ...props },
  ref,
) {
  return (
    <button
      ref={ref}
      className={`inline-flex min-h-11 items-center justify-center gap-2 rounded-md px-4 text-sm font-semibold transition disabled:cursor-not-allowed disabled:opacity-50 ${buttonStyles[variant]} ${className}`}
      disabled={disabled || loading}
      aria-busy={loading || undefined}
      {...props}
    >
      {loading ? (
        <span
          aria-hidden
          className="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
        />
      ) : null}
      {children}
    </button>
  );
});

export type Status = 'on_track' | 'at_risk' | 'escalated' | 'done';

const statusStyles: Record<Status, { label: string; icon: string; className: string }> = {
  on_track: { label: 'On track', icon: '●', className: 'bg-green-100 text-success' },
  at_risk: { label: 'At risk', icon: '▲', className: 'bg-amber-100 text-warning' },
  escalated: { label: 'Escalated', icon: '!', className: 'bg-red-100 text-danger' },
  done: { label: 'Done', icon: '✓', className: 'bg-slate-100 text-text-muted' },
};

/** Status always combines colour, an icon and a text label (never colour alone). */
export function StatusBadge({ status, label }: { status: Status; label?: string }) {
  const s = statusStyles[status];
  return (
    <span
      className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ${s.className}`}
    >
      <span aria-hidden>{s.icon}</span>
      {label ?? s.label}
    </span>
  );
}

export function Card({
  title,
  children,
  actions,
}: {
  title?: string;
  children: ReactNode;
  actions?: ReactNode;
}) {
  return (
    <section className="rounded-lg border border-border bg-surface p-5 shadow-sm">
      {title || actions ? (
        <header className="mb-3 flex items-center justify-between gap-3">
          {title ? <h2 className="text-base font-semibold">{title}</h2> : null}
          {actions}
        </header>
      ) : null}
      {children}
    </section>
  );
}

export interface FieldProps extends InputHTMLAttributes<HTMLInputElement> {
  label: string;
  hint?: string;
  error?: string;
}

/**
 * An input that, for passwords and other secrets, has a show/hide button inside its right edge
 * (tester observation, 31 Dec 2026). Any other type is a plain input, so it can stand in for one.
 * The button is a real button: reachable with Tab, named "Show password" or "Hide password", and
 * it keeps the caret where it was.
 */
export const PasswordInput = forwardRef<HTMLInputElement, InputHTMLAttributes<HTMLInputElement>>(
  function PasswordInput({ type, className = '', id, ...props }, ref) {
    const [shown, setShown] = useState(false);
    const autoId = useId();
    if (type !== 'password')
      return <input ref={ref} id={id} type={type} className={className} {...props} />;
    const inputId = id ?? autoId;
    const Icon = shown ? EyeOff : Eye;
    return (
      <span className="relative flex w-full">
        <input
          ref={ref}
          id={inputId}
          type={shown ? 'text' : 'password'}
          className={`${className} w-full pr-10`}
          {...props}
        />
        <button
          type="button"
          aria-label={shown ? 'Hide password' : 'Show password'}
          aria-pressed={shown}
          aria-controls={inputId}
          disabled={props.disabled}
          onMouseDown={(e) => e.preventDefault()}
          onClick={() => setShown((v) => !v)}
          className="absolute inset-y-0 right-0 grid w-10 place-items-center rounded-md text-text-muted hover:text-text focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none disabled:opacity-50"
        >
          <Icon aria-hidden className="h-4 w-4" />
        </button>
      </span>
    );
  },
);

/** Labelled input with hint and error text wired up for screen readers. */
export const Field = forwardRef<HTMLInputElement, FieldProps>(function Field(
  { label, hint, error, id, ...props },
  ref,
) {
  const autoId = useId();
  const inputId = id ?? autoId;
  const hintId = hint ? `${inputId}-hint` : undefined;
  const errorId = error ? `${inputId}-error` : undefined;
  return (
    <div className="flex flex-col gap-1.5">
      <label htmlFor={inputId} className="text-sm font-semibold">
        {label}
      </label>
      <PasswordInput
        ref={ref}
        id={inputId}
        aria-invalid={error ? true : undefined}
        aria-describedby={[hintId, errorId].filter(Boolean).join(' ') || undefined}
        className={`min-h-11 rounded-md border bg-surface px-3 text-sm ${error ? 'border-danger' : 'border-border'}`}
        {...props}
      />
      {hint ? (
        <p id={hintId} className="text-xs text-text-muted">
          {hint}
        </p>
      ) : null}
      {error ? (
        <p id={errorId} role="alert" className="text-xs font-semibold text-danger">
          {error}
        </p>
      ) : null}
    </div>
  );
});

/**
 * The message under a field: what to fix in red when there's a problem, otherwise an optional
 * hint. Sits inside the field's label, so screen readers read it with the field.
 */
export function FieldError({ message, hint }: { message?: string | undefined; hint?: string }) {
  if (message)
    return (
      <span role="alert" className="text-xs font-semibold text-danger">
        {message}
      </span>
    );
  return hint ? <span className="text-xs font-normal text-text-muted">{hint}</span> : null;
}

/** Empty states teach: say what goes here and offer the first action. */
export function EmptyState({
  title,
  message,
  action,
  icon: Icon = Sparkles,
}: {
  title: string;
  message: string;
  action?: ReactNode;
  /** A picture of what will be here (Sprint 20A); defaults to a friendly sparkle. */
  icon?: LucideIcon;
}) {
  return (
    <div className="flex flex-col items-center justify-center gap-3 rounded-lg border border-dashed border-border bg-surface px-6 py-10 text-center">
      <EmptyPicture icon={Icon} />
      <h3 className="text-base font-semibold">{title}</h3>
      <p className="max-w-md text-sm text-text-muted">{message}</p>
      {action}
    </div>
  );
}

/**
 * A small scene for empty screens (Sprint 20G): the thing that will be here on
 * a card, with soft shapes around it, in the company's colour.
 */
function EmptyPicture({ icon: Icon }: { icon: LucideIcon }) {
  return (
    <span aria-hidden className="relative block h-28 w-40">
      <svg viewBox="0 0 160 112" className="absolute inset-0 h-full w-full text-brand">
        <ellipse cx="80" cy="96" rx="54" ry="8" fill="currentColor" opacity="0.08" />
        <path
          d="M30 60c0-26 22-46 50-46s50 18 50 44-20 40-50 40S30 86 30 60Z"
          fill="currentColor"
          opacity="0.08"
        />
        <rect x="104" y="18" width="22" height="14" rx="4" fill="currentColor" opacity="0.18" />
        <rect x="108" y="22" width="10" height="2.5" rx="1.25" fill="currentColor" opacity="0.35" />
        <rect
          x="108"
          y="26.5"
          width="14"
          height="2.5"
          rx="1.25"
          fill="currentColor"
          opacity="0.25"
        />
        <circle cx="34" cy="30" r="5" fill="currentColor" opacity="0.2" />
        <circle cx="128" cy="74" r="3.5" fill="currentColor" opacity="0.25" />
        <path d="M22 76l3 6 6 3-6 3-3 6-3-6-6-3 6-3z" fill="currentColor" opacity="0.3" />
        <path d="M134 40l2 4 4 2-4 2-2 4-2-4-4-2 4-2z" fill="currentColor" opacity="0.3" />
      </svg>
      <span className="absolute top-1/2 left-1/2 flex h-16 w-16 -translate-x-1/2 -translate-y-[58%] -rotate-3 items-center justify-center rounded-2xl bg-surface shadow-lg ring-1 ring-border">
        <Icon className="h-8 w-8 text-brand" />
      </span>
    </span>
  );
}

/** A person's initials in their own colour (photos come with profiles). */
export function Avatar({ name, size = 'md' }: { name: string; size?: 'sm' | 'md' }) {
  const px = size === 'sm' ? 'h-7 w-7 text-[11px]' : 'h-9 w-9 text-xs';
  return (
    <span
      role="img"
      aria-label={name || 'Nobody'}
      title={name || 'Nobody yet'}
      className={`inline-flex shrink-0 items-center justify-center rounded-full font-bold text-white ${px}`}
      style={{ backgroundColor: name ? avatarColour(name) : '#94A3B8' }}
    >
      {name ? initials(name) : '–'}
    </span>
  );
}

/** Several people as overlapping faces, then "+3". */
export function AvatarStack({ names, max = 3 }: { names: string[]; max?: number }) {
  const shown = names.slice(0, max);
  return (
    <span className="inline-flex items-center -space-x-2" aria-label={names.join(', ')}>
      {shown.map((n) => (
        <span key={n} className="rounded-full ring-2 ring-surface">
          <Avatar name={n} size="sm" />
        </span>
      ))}
      {names.length > max ? (
        <span className="ml-1 pl-2 text-xs text-text-muted">+{names.length - max}</span>
      ) : null}
    </span>
  );
}

/** Priority as colour, an arrow and a word (never colour alone). */
export function PriorityBadge({ priority }: { priority: string }) {
  const p = priorityStyles[asPriority(priority)];
  return (
    <span
      className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold ${p.className}`}
    >
      <p.icon aria-hidden className="h-3 w-3" />
      {p.label}
    </span>
  );
}

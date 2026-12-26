import { createElement, useState, type FormEvent, type ReactNode } from 'react';
import { NavLink, Navigate, Outlet, useNavigate } from 'react-router';
import {
  DoorOpen,
  Rocket,
  ClipboardCheck,
  Flag,
  Bug,
  Server,
  Activity,
  Blocks,
  Bot,
  Building2,
  Gift,
  Handshake,
  KeyRound,
  LayoutDashboard,
  Lightbulb,
  Package,
  ScrollText,
  ShieldAlert,
  type LucideIcon,
  UserPlus,
  Siren,
  Menu,
  Trash2,
  X,
} from 'lucide-react';
import { useQueryClient } from '@tanstack/react-query';
import { Button, Field } from '../components/ui';
import { field, useSubmit } from '../lib/forms';
import { FormMessage } from '../pages/auth/AuthLayout';
import { hq } from './client';
import { useHqMe } from './hooks';
import { HqBuddy } from './HqBuddy';

function Centered({ title, children }: { title: string; children: ReactNode }) {
  return (
    <main className="flex min-h-screen items-center justify-center bg-[#0A1424] p-6">
      <div className="w-full max-w-md rounded-xl bg-surface p-8 shadow-lg">
        <p className="text-xs font-semibold uppercase tracking-wide text-text-muted">
          Unified Work Hub HQ
        </p>
        <h1 className="mb-6 text-2xl font-bold">{title}</h1>
        {children}
      </div>
    </main>
  );
}

export function HqSignInPage() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const form = useSubmit();

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const result = await form.run(() =>
      hq<{ two_factor_setup_required: boolean }>('POST', 'sign-in', {
        email: field(data, 'email'),
        password: String(data.get('password') ?? ''),
        code: field(data, 'code') || null,
      }),
    );
    if (!result) return;
    await queryClient.invalidateQueries({ queryKey: ['hq-me'] });
    navigate(result.two_factor_setup_required ? '/two-factor' : '/customers');
  }

  return (
    <Centered title="Sign in">
      <form className="flex flex-col gap-4" onSubmit={onSubmit} noValidate>
        <FormMessage message={form.message} />
        <Field name="email" type="email" label="Email" autoComplete="username" required />
        <Field
          name="password"
          type="password"
          label="Password"
          autoComplete="current-password"
          required
        />
        <Field
          name="code"
          label="Authenticator code"
          hint="Leave empty only the first time, before set-up."
          inputMode="numeric"
          autoComplete="one-time-code"
        />
        <Button type="submit" loading={form.busy}>
          Sign in
        </Button>
      </form>
    </Centered>
  );
}

export function HqTwoFactorPage() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [setup, setSetup] = useState<{ secret: string; otpauth_url: string }>();
  const form = useSubmit();

  return (
    <Centered title="Set up two-step sign-in">
      <FormMessage message={form.message} />
      {setup ? (
        <form
          className="flex flex-col gap-4"
          noValidate
          onSubmit={async (event) => {
            event.preventDefault();
            const code = field(new FormData(event.currentTarget), 'code');
            if (await form.run(() => hq('POST', 'two-factor/confirm', { code }))) {
              await queryClient.invalidateQueries({ queryKey: ['hq-me'] });
              navigate('/customers');
            }
          }}
        >
          <p className="text-sm">
            Add this key to your authenticator app, then enter the code it shows.
          </p>
          <p className="break-all rounded-md bg-surface-muted p-3 font-mono text-sm">
            {setup.secret}
          </p>
          <a className="text-sm font-semibold underline" href={setup.otpauth_url}>
            Open in authenticator app
          </a>
          <Field
            name="code"
            label="Code"
            inputMode="numeric"
            autoComplete="one-time-code"
            required
          />
          <Button type="submit" loading={form.busy}>
            Turn on
          </Button>
        </form>
      ) : (
        <div className="flex flex-col gap-4">
          <p className="text-sm">HQ requires two-step sign-in before you can do anything else.</p>
          <Button
            type="button"
            loading={form.busy}
            onClick={() =>
              void form
                .run(() =>
                  hq<{ data: { secret: string; otpauth_url: string } }>('POST', 'two-factor'),
                )
                .then((r) => r && setSetup(r.data))
            }
          >
            Start set-up
          </Button>
        </div>
      )}
    </Centered>
  );
}

const nav: { to: string; label: string; icon: LucideIcon; ability?: string }[] = [
  { to: '/overview', label: 'Overview', icon: LayoutDashboard },
  { to: '/customers', label: 'Customers', icon: Building2 },
  { to: '/pilot', label: 'Pilot', icon: Flag },
  { to: '/launch-scope', label: 'Launch scope', icon: ClipboardCheck },
  { to: '/launch-readiness', label: 'Launch readiness', icon: Rocket },
  { to: '/launch', label: 'Launch', icon: DoorOpen },
  { to: '/cells', label: 'Cells', icon: Server },
  { to: '/packages', label: 'Packages', icon: Package },
  { to: '/partners', label: 'Partners', icon: Handshake, ability: 'customers.view' },
  { to: '/registry', label: 'Modules and templates', icon: Blocks },
  { to: '/feedback', label: 'Ideas and issues', icon: Lightbulb },
  { to: '/whats-new', label: 'What’s new', icon: Gift },
  { to: '/website-bot', label: 'Website bot', icon: Bot },
  { to: '/status', label: 'Status page', icon: Activity },
  { to: '/quarantines', label: 'Quarantines', icon: ShieldAlert },
  { to: '/security-compromises', label: 'Security compromises', icon: Siren },
  { to: '/security-reports', label: 'Security reports', icon: Bug, ability: 'security.manage' },
  { to: '/platform', label: 'Platform keys', icon: KeyRound, ability: 'platform.manage' },
  { to: '/sign-ups', label: 'Sign-ups', icon: UserPlus, ability: 'platform.manage' },
  {
    to: '/cancelled-workspaces',
    label: 'Cancelled workspaces',
    icon: Trash2,
    ability: 'platform.manage',
  },
  { to: '/audit', label: 'HQ audit log', icon: ScrollText, ability: 'audit.view' },
];

export function HqShell() {
  const me = useHqMe();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [menuOpen, setMenuOpen] = useState(false);

  if (me.isLoading) return <p className="p-10 text-sm text-text-muted">Loading…</p>;
  if (me.error) return <Navigate to="/sign-in" replace />;
  if (me.data?.two_factor_setup_required) return <Navigate to="/two-factor" replace />;
  const staff = me.data?.data;
  const links = (onPick?: () => void) =>
    nav
      .filter((n) => !n.ability || staff?.abilities.includes(n.ability))
      .map((n) => (
        <NavLink
          onClick={onPick}
          key={n.to}
          to={n.to}
          className={({ isActive }) =>
            `flex items-center gap-3 rounded-md px-3 py-2 text-sm ${isActive ? 'bg-white/10 font-semibold text-white' : 'hover:bg-white/5'}`
          }
        >
          {createElement(n.icon, { 'aria-hidden': true, className: 'h-4 w-4' })}
          {n.label}
        </NavLink>
      ));

  return (
    <div className="flex min-h-screen">
      <aside className="hidden w-60 flex-col gap-6 bg-[#0A1424] p-4 text-slate-200 md:flex">
        <div className="font-bold text-white">Unified Work Hub HQ</div>
        <nav aria-label="HQ" className="flex flex-col gap-1">
          {links()}
        </nav>
        <div className="mt-auto text-xs">
          <p className="font-semibold text-white">{staff?.name}</p>
          <p className="capitalize">{staff?.role}</p>
          <button
            type="button"
            className="mt-2 underline"
            onClick={() =>
              void hq('POST', 'sign-out').finally(() => {
                queryClient.clear();
                navigate('/sign-in');
              })
            }
          >
            Sign out
          </button>
        </div>
      </aside>
      <main className="flex-1 p-6 md:p-10">
        {/* Phones (Sprint 53G): the side menu is hidden below md, so HQ needs its own menu button. */}
        <div className="-mx-6 -mt-6 mb-4 flex items-center justify-between bg-[#0A1424] px-4 py-3 text-white md:hidden">
          <span className="font-bold">Unified Work Hub HQ</span>
          <button
            type="button"
            aria-expanded={menuOpen}
            aria-controls="hq-phone-menu"
            onClick={() => setMenuOpen((o) => !o)}
            className="flex min-h-11 items-center gap-2 rounded-md px-3 text-sm font-semibold hover:bg-white/10"
          >
            {createElement(menuOpen ? X : Menu, { 'aria-hidden': true, className: 'h-5 w-5' })}
            {menuOpen ? 'Close menu' : 'Menu'}
          </button>
        </div>
        {menuOpen ? (
          <nav
            id="hq-phone-menu"
            aria-label="HQ menu"
            className="-mx-6 -mt-4 mb-4 flex flex-col gap-1 bg-[#0A1424] px-4 pb-4 text-slate-200 md:hidden"
          >
            {links(() => setMenuOpen(false))}
          </nav>
        ) : null}
        <Outlet />
      </main>
      {me.data?.data.abilities.includes('customers.view') ? <HqBuddy /> : null}
    </div>
  );
}

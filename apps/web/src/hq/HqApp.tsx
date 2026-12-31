import {
  createElement,
  useCallback,
  useEffect,
  useRef,
  useState,
  type FormEvent,
  type ReactNode,
} from 'react';
import { NavLink, Navigate, Outlet, useLocation, useNavigate, useSearchParams } from 'react-router';
import {
  DoorOpen,
  Fingerprint,
  ShieldCheck,
  Rocket,
  ClipboardCheck,
  Flag,
  Server,
  Activity,
  Blocks,
  Building2,
  Gift,
  Handshake,
  ChevronDown,
  Plug,
  LayoutDashboard,
  Lightbulb,
  Package,
  ScrollText,
  ShieldAlert,
  Clock,
  Globe,
  Lock,
  type LucideIcon,
  UserPlus,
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
import { getPasskey, passkeysSupported } from '../lib/passkeys';
import { HqBuddy } from './HqBuddy';
import { BrandMark } from '../components/brand/BrandMark';
import { PageErrorBoundary } from '../components/PageErrorBoundary';

/** HQ sign-in and set-up (Sprint 55B): the form beside a reminder of how HQ stays safe. */
function Centered({ title, children }: { title: string; children: ReactNode }) {
  return (
    <div className="grid min-h-screen bg-background lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
      <div className="flex flex-col px-5 py-6 sm:px-10">
        <p className="flex items-center gap-2 font-bold">
          <BrandMark />
          Unified Work Hub{' '}
          <span className="rounded-md bg-slate-900 px-1.5 py-0.5 text-xs text-white">HQ</span>
        </p>
        <main className="uwh-auth mx-auto flex w-full max-w-md flex-1 flex-col justify-center py-10">
          <h1 className="mb-6 text-3xl font-bold tracking-tight">{title}</h1>
          {children}
        </main>
        <p className="text-xs text-text-muted">
          For Unified Work Hub staff only. Every action is recorded.
        </p>
      </div>
      <aside className="relative hidden overflow-hidden bg-[#0A1424] text-white lg:flex lg:flex-col lg:justify-center lg:px-14">
        <div
          aria-hidden
          className="pointer-events-none absolute -right-24 -top-24 h-[460px] w-[460px] rounded-full bg-[radial-gradient(closest-side,rgba(16,185,129,0.3),transparent)]"
        />
        <div className="relative max-w-md">
          <p className="text-sm font-semibold text-emerald-300">Unified Work Hub HQ</p>
          <p className="mt-3 text-4xl font-extrabold leading-tight tracking-tight">
            Run the platform. Keep every customer safe.
          </p>
          <ul className="mt-10 flex flex-col gap-3">
            {[
              [ShieldCheck, 'Two-step sign-in or a passkey, every time'],
              [Clock, 'Signs out after 30 minutes without activity'],
              [ScrollText, 'Every HQ action is in the audit log'],
              [Lock, 'HQ never sees customers’ business records'],
            ].map(([Icon, text]) => {
              const I = Icon as LucideIcon;
              return (
                <li
                  key={text as string}
                  className="flex items-center gap-3 rounded-xl bg-white/5 px-4 py-3 ring-1 ring-white/10"
                >
                  <I aria-hidden className="h-5 w-5 shrink-0 text-emerald-400" /> {text as string}
                </li>
              );
            })}
          </ul>
        </div>
      </aside>
    </div>
  );
}

export function HqSignInPage() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [params] = useSearchParams();
  const idle = params.get('reason') === 'idle';

  async function withPasskey() {
    const result = await form.run(async () => {
      const start = (
        await hq<{ data: { ticket: string; options: Record<string, unknown> } }>(
          'POST',
          'sign-in/passkey/options',
        )
      ).data;
      let credential: Record<string, unknown>;
      try {
        credential = await getPasskey(start.options);
      } catch {
        throw {
          type: 'about:blank',
          title: 'Passkey not used',
          status: 400,
          detail:
            'Your device didn’t use a passkey. Try again, or use your email, password and code.',
        };
      }
      return hq('POST', 'sign-in/passkey', { ticket: start.ticket, credential });
    });
    if (!result) return;
    await queryClient.invalidateQueries({ queryKey: ['hq-me'] });
    navigate('/dashboard');
  }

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
    navigate(result.two_factor_setup_required ? '/two-factor' : '/dashboard');
  }

  return (
    <Centered title="Sign in">
      {idle && !form.message ? (
        <p role="status" className="mb-4 rounded-md bg-background p-3 text-sm">
          You were signed out after 30 minutes without activity, to keep HQ safe.
        </p>
      ) : null}
      {passkeysSupported() ? (
        <>
          <Button type="button" loading={form.busy} onClick={() => void withPasskey()}>
            <Fingerprint aria-hidden className="h-5 w-5" /> Sign in with a passkey
          </Button>
          <p className="my-4 text-center text-xs text-text-muted">or with your password and code</p>
        </>
      ) : null}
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
  const [setup, setSetup] = useState<{ secret: string; otpauth_url: string; qr_svg?: string }>();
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
              navigate('/dashboard');
            }
          }}
        >
          <p className="text-sm">
            Scan this with your authenticator app (Google Authenticator, Microsoft Authenticator or
            similar), then enter the code it shows.
          </p>
          {setup.qr_svg ? (
            <img
              alt="QR code for your authenticator app"
              width={200}
              height={200}
              className="self-start rounded-md bg-white p-2 ring-1 ring-border"
              src={`data:image/svg+xml;charset=utf-8,${encodeURIComponent(setup.qr_svg)}`}
            />
          ) : null}
          <p className="text-xs text-text-muted">Can’t scan? Type this key instead:</p>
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
                  hq<{ data: { secret: string; otpauth_url: string; qr_svg?: string } }>(
                    'POST',
                    'two-factor',
                  ),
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

type NavItem = {
  to: string;
  label: string;
  icon: LucideIcon;
  ability?: string;
  /** Pages shown as tabs under this one menu item (Sprint 57A). */
  tabs?: { to: string; label: string; ability?: string }[];
};

/** The tabs for merged pages: Website and its bot; the five security pages. */
const websiteTabs = [
  { to: '/website', label: 'Website pages', ability: 'site.manage' },
  { to: '/website-bot', label: 'Website bot' },
];
const securityTabs = [
  { to: '/security-alerts', label: 'Alerts', ability: 'security.manage' },
  { to: '/security-reports', label: 'Reports from researchers', ability: 'security.manage' },
  { to: '/security-compromises', label: 'Data incidents' },
  { to: '/quarantines', label: 'Quarantines' },
  { to: '/audit', label: 'HQ audit log', ability: 'audit.view' },
];

const dashboardItem: NavItem = { to: '/dashboard', label: 'Dashboard', icon: LayoutDashboard };

/** HQ's menu in plain groups (Sprint 56A; fewer items in 57A); each person sees only what their role allows. */
const navGroups: { name: string; items: NavItem[] }[] = [
  {
    name: 'Customers',
    items: [
      { to: '/customers', label: 'Customers', icon: Building2 },
      { to: '/sign-ups', label: 'Sign-ups', icon: UserPlus, ability: 'platform.manage' },
      { to: '/feedback', label: 'Ideas and issues', icon: Lightbulb },
      {
        to: '/cancelled-workspaces',
        label: 'Cancelled workspaces',
        icon: Trash2,
        ability: 'platform.manage',
      },
    ],
  },
  {
    name: 'Sales and website',
    items: [
      { to: '/packages', label: 'Packages and prices', icon: Package },
      { to: '/partners', label: 'Partners', icon: Handshake, ability: 'customers.view' },
      { to: '/pilot', label: 'Pilot', icon: Flag },
      { to: '/website', label: 'Website and bot', icon: Globe, tabs: websiteTabs },
      { to: '/whats-new', label: 'What’s new', icon: Gift },
    ],
  },
  {
    name: 'Launch',
    items: [
      { to: '/launch-readiness', label: 'Launch checks', icon: Rocket },
      { to: '/launch-scope', label: 'What’s in at launch', icon: ClipboardCheck },
      { to: '/launch', label: 'Open the doors', icon: DoorOpen },
    ],
  },
  {
    name: 'Platform',
    items: [
      { to: '/integrations', label: 'Integrations', icon: Plug, ability: 'platform.manage' },
      { to: '/cells', label: 'Servers', icon: Server },
      { to: '/status', label: 'Status page', icon: Activity },
      { to: '/registry', label: 'Modules and templates', icon: Blocks },
    ],
  },
  {
    name: 'Security',
    items: [{ to: '/security-alerts', label: 'Security', icon: ShieldAlert, tabs: securityTabs }],
  },
];

/** Does this menu item own the page at `path` (itself, a sub-page, or one of its tabs)? */
function owns(item: NavItem, path: string): boolean {
  const roots = item.tabs ? item.tabs.map((t) => t.to) : [item.to];
  return roots.some((r) => path === r || path.startsWith(`${r}/`));
}

/** Tabs across the top of merged pages, so they read as one page. */
function SectionTabs({ path, can }: { path: string; can: (ability?: string) => boolean }) {
  const item = navGroups.flatMap((g) => g.items).find((i) => i.tabs && owns(i, path));
  const tabs = item?.tabs?.filter((t) => can(t.ability)) ?? [];
  if (!item || tabs.length < 2) return null;
  return (
    <nav
      aria-label={`${item.label} sections`}
      className="mx-auto mb-5 flex max-w-6xl gap-1 overflow-x-auto border-b border-border"
    >
      {tabs.map((t) => (
        <NavLink
          key={t.to}
          to={t.to}
          className={({ isActive }) =>
            `-mb-px shrink-0 border-b-2 px-3 py-2 text-sm ${isActive || path.startsWith(`${t.to}/`) ? 'border-brand font-semibold text-text' : 'border-transparent text-text-muted hover:text-text'}`
          }
        >
          {t.label}
        </NavLink>
      ))}
    </nav>
  );
}

/** HQ signs out after 30 minutes without activity; the server enforces it too (Sprint 54A-2). */
export const HQ_IDLE_MS = 30 * 60_000;
const HQ_WARN_MS = 2 * 60_000;

function useIdleSignOut(signOut: () => void): { warn: boolean; stay: () => void } {
  const last = useRef(0);
  const pinged = useRef(0);
  const [warn, setWarn] = useState(false);
  useEffect(() => {
    last.current = Date.now();
    pinged.current = Date.now();
    const bump = () => {
      last.current = Date.now();
    };
    const events = ['pointerdown', 'keydown', 'wheel', 'touchstart'] as const;
    for (const e of events) window.addEventListener(e, bump, { passive: true });
    const timer = window.setInterval(() => {
      const now = Date.now();
      const idle = now - last.current;
      if (idle >= HQ_IDLE_MS) {
        signOut();
        return;
      }
      setWarn(idle >= HQ_IDLE_MS - HQ_WARN_MS);
      // Someone reading a page makes no requests: tell the server they're still here.
      if (idle < 60_000 && now - pinged.current > 5 * 60_000) {
        pinged.current = now;
        void hq('GET', 'me').catch(() => undefined);
      }
    }, 10_000);
    return () => {
      for (const e of events) window.removeEventListener(e, bump);
      window.clearInterval(timer);
    };
  }, [signOut]);
  return {
    warn,
    stay: () => {
      last.current = Date.now();
      pinged.current = Date.now();
      setWarn(false);
      void hq('GET', 'me').catch(() => undefined);
    },
  };
}

/** A menu heading that folds its links away. The group holding the current page opens itself. */
function NavGroup({
  name,
  open,
  onToggle,
  children,
}: {
  name: string;
  open: boolean;
  onToggle: () => void;
  children: ReactNode;
}) {
  return (
    <div className="flex flex-col gap-0.5">
      <button
        type="button"
        onClick={onToggle}
        aria-expanded={open}
        className="flex items-center justify-between px-3 py-1 text-[11px] font-semibold tracking-wider text-slate-400 uppercase hover:text-slate-200"
      >
        {name}
        <ChevronDown
          aria-hidden
          className={`h-3.5 w-3.5 transition-transform ${open ? '' : '-rotate-90'}`}
        />
      </button>
      {open ? children : null}
    </div>
  );
}

export function HqShell() {
  const me = useHqMe();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [menuOpen, setMenuOpen] = useState(false);
  const { pathname } = useLocation();
  const [toggled, setToggled] = useState<Record<string, boolean>>({});
  const [find, setFind] = useState('');
  const idleSignOut = useCallback(() => {
    void hq('POST', 'sign-out')
      .catch(() => undefined)
      .finally(() => {
        queryClient.clear();
        navigate('/sign-in?reason=idle');
      });
  }, [queryClient, navigate]);
  const idle = useIdleSignOut(idleSignOut);

  if (me.isLoading) return <p className="p-10 text-sm text-text-muted">Loading…</p>;
  if (me.error)
    return (
      <Navigate
        to={
          (me.error as { type?: string }).type?.endsWith('/hq-idle')
            ? '/sign-in?reason=idle'
            : '/sign-in'
        }
        replace
      />
    );
  if (me.data?.two_factor_setup_required) return <Navigate to="/two-factor" replace />;
  const staff = me.data?.data;
  const can = (ability?: string) => !ability || (staff?.abilities.includes(ability) ?? false);
  const target = (n: NavItem) => n.tabs?.find((t) => can(t.ability))?.to ?? n.to;
  const allowed = (n: NavItem) => (n.tabs ? n.tabs.some((t) => can(t.ability)) : can(n.ability));
  const words = find.trim().toLowerCase();
  const link = (n: NavItem, onPick?: () => void) => (
    <NavLink
      onClick={() => {
        setFind('');
        onPick?.();
      }}
      key={n.label}
      to={target(n)}
      aria-current={owns(n, pathname) ? 'page' : undefined}
      className={`flex items-center gap-3 rounded-md px-3 py-1.5 text-sm ${owns(n, pathname) ? 'bg-white/10 font-semibold text-white' : 'hover:bg-white/5'}`}
    >
      {createElement(n.icon, { 'aria-hidden': true, className: 'h-4 w-4 shrink-0' })}
      {n.label}
    </NavLink>
  );
  const links = (onPick?: () => void) => (
    <>
      <input
        type="search"
        aria-label="Search the menu"
        placeholder="Search the menu…"
        value={find}
        onChange={(e) => setFind(e.target.value)}
        className="mb-1 min-h-9 w-full rounded-md border border-white/15 bg-white/5 px-3 text-sm text-white placeholder:text-slate-400"
      />
      {!words || 'dashboard'.includes(words) ? link(dashboardItem, onPick) : null}
      {navGroups
        .map((g) => ({
          ...g,
          items: g.items
            .filter(allowed)
            .filter(
              (n) =>
                !words ||
                n.label.toLowerCase().includes(words) ||
                g.name.toLowerCase().includes(words) ||
                (n.tabs ?? []).some((t) => t.label.toLowerCase().includes(words)),
            ),
        }))
        .filter((g) => g.items.length > 0)
        .map((g) => {
          const here = g.items.some((n) => owns(n, pathname));
          // On the Dashboard nothing is "here": open Customers, the group used most.
          const home = !navGroups.some((x) => x.items.some((n) => owns(n, pathname)));
          const open =
            words !== '' || (toggled[g.name] ?? (here || (home && g.name === 'Customers')));
          return (
            <NavGroup
              key={g.name}
              name={g.name}
              open={open}
              onToggle={() => setToggled((t) => ({ ...t, [g.name]: !open }))}
            >
              {g.items.map((n) => link(n, onPick))}
            </NavGroup>
          );
        })}
      {words &&
      !'dashboard'.includes(words) &&
      navGroups.every((g) =>
        g.items
          .filter(allowed)
          .every(
            (n) =>
              !n.label.toLowerCase().includes(words) &&
              !g.name.toLowerCase().includes(words) &&
              !(n.tabs ?? []).some((t) => t.label.toLowerCase().includes(words)),
          ),
      ) ? (
        <p className="px-3 text-sm text-slate-400">Nothing called that.</p>
      ) : null}
    </>
  );

  return (
    <div className="flex min-h-screen">
      <aside className="sticky top-0 hidden h-screen w-60 shrink-0 flex-col gap-6 bg-[#0A1424] p-4 text-slate-200 md:flex">
        <div className="flex items-center gap-2 font-bold text-white">
          <BrandMark className="h-7 w-7" /> Unified Work Hub HQ
        </div>
        <nav
          aria-label="HQ"
          className="-mx-1 flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto overscroll-contain scroll-smooth px-1 nav-scroll"
        >
          {links()}
        </nav>
        <div className="mt-auto text-xs">
          <p className="font-semibold text-white">{staff?.name}</p>
          <p className="capitalize">{staff?.role}</p>
          <NavLink to="/my-sign-in" className="mt-2 mr-3 inline-block underline">
            My sign-in
          </NavLink>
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
          <span className="flex items-center gap-2 font-bold">
            <BrandMark className="h-7 w-7" /> Unified Work Hub HQ
          </span>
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
        {idle.warn ? (
          <div
            role="alertdialog"
            aria-labelledby="hq-idle-title"
            className="fixed inset-x-4 bottom-4 z-50 mx-auto flex max-w-md items-center gap-3 rounded-lg bg-[#0A1424] p-4 text-white shadow-xl"
          >
            <div className="flex-1">
              <p id="hq-idle-title" className="font-semibold">
                Still there?
              </p>
              <p className="text-sm text-slate-300">
                HQ signs out in 2 minutes to keep customers safe.
              </p>
            </div>
            <Button type="button" onClick={idle.stay}>
              Stay signed in
            </Button>
          </div>
        ) : null}
        <SectionTabs path={pathname} can={can} />
        <PageErrorBoundary>
          <Outlet />
        </PageErrorBoundary>
      </main>
      {me.data?.data.abilities.includes('customers.view') ? <HqBuddy /> : null}
    </div>
  );
}

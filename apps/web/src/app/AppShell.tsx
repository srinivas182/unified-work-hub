import { useCallback, useEffect, useState } from 'react';
import { WhatsNew } from '../components/WhatsNew';
import { NavLink, Outlet, useLocation, useNavigate } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  ChevronDown,
  ChevronsLeft,
  ChevronsRight,
  LogOut,
  Menu,
  MessageCircle,
  Pin,
  PinOff,
  Search,
  X,
} from 'lucide-react';
import { Guide } from '../components/guide/Guide';
import { Avatar } from '../components/ui';
import { t } from '@uwh/i18n';
import { api, useApiHealth, useMe } from '../lib/api';
import { useAiCredits } from '../lib/aiCredits';
import { clearAllDrafts } from '../lib/formDraft';
import { CompanyMark } from '../lib/branding';
import { capitalise, getJson, term } from '../lib/jobs';
import { can } from '../lib/permissions';
import { isSimple, usableItem } from './access';
import { useBranding, useCompanies } from '../lib/branding-context';
import {
  folds,
  ideasItem,
  navGroups,
  pins,
  rail,
  settingsItem,
  simplePaths,
  tabPaths,
  type NavGroup,
  type NavItem,
} from './navigation';
import { QuickBar } from './QuickBar';
import { ModuleGate } from './ModuleGate';
import { CompanySwitcher } from './CompanySwitcher';
import { ViewAsBanner } from './ViewAsBanner';
import { DemoBar, TrialBar } from '../components/GettingStarted';
import { ReadOnlyBar } from '../components/ReadOnlyBar';
import { waLink } from '../lib/whatsapp';
import { RunningTimer } from '../pages/time/RunningTimer';
import { useQuickBarShortcut } from './useQuickBar';
import { PageErrorBoundary } from '../components/PageErrorBoundary';

function daysUntil(iso: string): number {
  return Math.max(0, Math.ceil((new Date(iso).getTime() - Date.now()) / 86_400_000));
}

/** Reminder during the grace period before two-step sign-in becomes compulsory. */
function TwoFactorDue() {
  const me = useMe();
  const due = me.data?.two_factor_due_at;
  if (!due) return null;
  const days = daysUntil(due);
  return (
    <div
      role="status"
      className="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-md bg-amber-50 p-3 text-sm text-amber-900"
    >
      <span>
        Your workspace requires two-step sign-in. Set it up{' '}
        {days === 0 ? 'today' : `within ${days} ${days === 1 ? 'day' : 'days'}`} to keep access.
      </span>
      <NavLink to="/two-factor/setup" className="font-semibold underline">
        Set it up now
      </NavLink>
    </div>
  );
}

function Account({ compact }: { compact: boolean }) {
  const me = useMe();
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  async function signOut() {
    await api.POST('/auth/sign-out');
    queryClient.clear();
    clearAllDrafts();
    navigate('/sign-in', { replace: true });
  }

  const name = me.data?.user.name ?? '';
  return (
    <div className={`flex items-center gap-2 text-sm ${compact ? 'flex-col' : ''}`}>
      <Avatar name={name} size="sm" />
      {compact ? null : (
        <div className="min-w-0 flex-1">
          <p className="truncate font-semibold text-white">{name}</p>
          <p className="truncate text-xs text-slate-400">{me.data?.workspace?.name}</p>
        </div>
      )}
      <WhatsNew />
      {me.data?.help?.whatsapp ? (
        <a
          href={waLink(
            me.data.help.whatsapp.number,
            `Hi, I need help with ${me.data.workspace?.name ?? 'my hub'} (${me.data.workspace?.host ?? ''}). `,
          )}
          target="_blank"
          rel="noopener noreferrer"
          aria-label={`Help on WhatsApp (${me.data.help.whatsapp.hours})`}
          title={`Help on WhatsApp · ${me.data.help.whatsapp.hours}`}
          className="flex h-9 w-9 items-center justify-center rounded-md hover:bg-white/10"
        >
          <MessageCircle aria-hidden className="h-4 w-4" />
        </a>
      ) : null}
      <button
        type="button"
        aria-label="Sign out"
        title="Sign out"
        className="flex h-9 w-9 items-center justify-center rounded-md hover:bg-white/10"
        onClick={() => void signOut()}
      >
        <LogOut aria-hidden className="h-4 w-4" />
      </button>
    </div>
  );
}

/** R2: the AI credits left, at the bottom of the menu; opens who used them and for what. */
function AiCreditsLine() {
  const credits = useAiCredits();
  const left = credits.data?.left;
  if (left === null || left === undefined) return null;
  return (
    <NavLink
      to="/settings/ai-credits"
      className={`text-xs hover:underline ${left === 0 ? 'text-amber-300' : 'text-slate-300'}`}
    >
      <span aria-hidden>✨ </span>
      {left === 0 ? 'No AI credits left' : `${left.toLocaleString('en-ZA')} AI credits left`}
    </NavLink>
  );
}

function ApiStatus() {
  const { isSuccess, isError } = useApiHealth();
  const label = isSuccess ? 'Connected' : isError ? 'API not reachable' : 'Checking…';
  // On the dark menu: lighter status colours keep 4.5:1 (Sprint 53G).
  const tone = isSuccess ? 'text-emerald-400' : isError ? 'text-amber-300' : 'text-slate-400';
  return (
    <p className={`text-xs font-semibold ${tone}`} role="status">
      <span aria-hidden>{isSuccess ? '● ' : isError ? '▲ ' : '○ '}</span>
      {label}
    </p>
  );
}

/** How many things wait for me: shown as small counts on the menu. */
function useCounts(): Record<string, number> {
  const me = useMe();
  const canSort = can(me.data, 'routing.request.sort');
  const approvals = useQuery({
    queryKey: ['nav-count', 'approvals'],
    queryFn: () => getJson<{ waiting_count: number }>('approvals?show=waiting'),
    refetchInterval: 60_000,
    enabled: !!me.data,
  });
  const requests = useQuery({
    queryKey: ['nav-count', 'requests'],
    queryFn: () => getJson<{ waiting: number }>('routing/requests'),
    refetchInterval: 60_000,
    enabled: canSort,
  });
  return {
    '/approvals': approvals.data?.waiting_count ?? 0,
    '/triage': canSort ? (requests.data?.waiting ?? 0) : 0,
  };
}

/** The items this person may use, with the company's own word for jobs. */
function useVisibleGroups(): NavGroup[] {
  const me = useMe();
  const { wording } = useBranding();
  const simple = isSimple(me.data);
  return navGroups
    .map((g) => ({
      ...g,
      items: g.items
        .filter((i) => usableItem(me.data, i) && (!simple || simplePaths.includes(i.to)))
        .map((i) =>
          i.to === '/jobs' ? { ...i, label: capitalise(term(wording, 'job.plural')) } : i,
        ),
    }))
    .filter((g) => g.items.length > 0)
    .reduce<NavGroup[]>(
      // Staff get one plain list: a heading over one or two items only gets in the way.
      (out, g) =>
        simple && out.length > 0
          ? [{ ...out[0]!, items: [...out[0]!.items, ...g.items] }]
          : [...out, g],
      [],
    );
}

function Count({ n, compact }: { n: number; compact: boolean }) {
  if (n <= 0) return null;
  return (
    <span
      aria-label={`${n} waiting`}
      className={`rounded-full bg-amber-500 px-1.5 text-xs font-bold leading-5 text-[#0A1424] ${compact ? 'absolute -top-1 -right-1' : 'ml-auto'}`}
    >
      {n > 99 ? '99+' : n}
    </span>
  );
}

function Item({
  item,
  compact,
  count,
  pinned,
  onPin,
  onGo,
  activeFor,
}: {
  item: NavItem;
  compact: boolean;
  count: number;
  pinned: boolean;
  onPin?: (to: string) => void;
  onGo?: () => void;
  /** Also shown as current on pages under this path (Settings and its pages). */
  activeFor?: string;
}) {
  const { pathname } = useLocation();
  const under = activeFor ? pathname.startsWith(activeFor) : false;
  return (
    <div className="group relative flex items-center">
      <NavLink
        to={item.to}
        data-guide={`nav:${item.to}`}
        end
        title={compact ? item.label : undefined}
        aria-label={compact ? item.label : undefined}
        onClick={onGo}
        className={({ isActive }) =>
          `relative flex min-h-10 flex-1 items-center gap-3 rounded-md px-3 text-sm ${compact ? 'justify-center px-0' : ''} ${isActive || under ? 'bg-white/10 font-semibold text-white' : 'hover:bg-white/5'}`
        }
      >
        <item.icon aria-hidden className="h-[18px] w-[18px] shrink-0" />
        {compact ? null : <span className="truncate">{item.label}</span>}
        <Count n={count} compact={compact} />
      </NavLink>
      {onPin && !compact ? (
        <button
          type="button"
          aria-label={pinned ? `Unpin ${item.label}` : `Pin ${item.label} to the top`}
          title={pinned ? 'Unpin' : 'Pin to the top'}
          onClick={() => onPin(item.to)}
          className="absolute right-1 hidden h-7 w-7 items-center justify-center rounded text-slate-400 hover:bg-white/10 hover:text-white focus:flex group-hover:flex"
        >
          {pinned ? (
            <PinOff aria-hidden className="h-3.5 w-3.5" />
          ) : (
            <Pin aria-hidden className="h-3.5 w-3.5" />
          )}
        </button>
      ) : null}
    </div>
  );
}

/** The grouped menu with icons, pins and counts (Sprint 20A). */
function MainMenu({ compact, onGo }: { compact: boolean; onGo?: () => void }) {
  const groups = useVisibleGroups();
  // A staff member's few items all show at once.
  const simple = isSimple(useMe().data);
  const counts = useCounts();
  const [pinned, setPinned] = useState<string[]>(() => pins.read());
  const [open, setOpen] = useState<Record<string, boolean>>(() => folds.read());
  const location = useLocation();
  const visible = groups.flatMap((g) => g.items);
  const pinnedItems = pinned
    .map((to) => visible.find((i) => i.to === to))
    .filter((i): i is NavItem => !!i);

  function toggle(key: string) {
    const next = { ...open, [key]: !open[key] };
    setOpen(next);
    folds.write(next);
  }

  return (
    <nav aria-label="Main" className="flex flex-col gap-4">
      {pinnedItems.length > 0 ? (
        <div className="flex flex-col gap-0.5">
          {compact ? null : (
            <p className="px-3 pb-1 text-[11px] font-semibold tracking-wider text-slate-400 uppercase">
              Pinned
            </p>
          )}
          {pinnedItems.map((item) => (
            <Item
              key={`pin-${item.to}`}
              item={item}
              compact={compact}
              count={counts[item.to] ?? 0}
              pinned
              onPin={(to) => setPinned(pins.toggle(to))}
              onGo={onGo}
            />
          ))}
        </div>
      ) : null}
      {groups.map((g) => {
        // A folded group still opens when you're on one of its pages.
        const isOpen =
          compact ||
          simple ||
          (open[g.key] ?? !g.folded) ||
          g.items.some(
            (i) =>
              i.to !== '/' &&
              (location.pathname === i.to || location.pathname.startsWith(`${i.to}/`)),
          );
        return (
          <div key={g.key} className="flex flex-col gap-0.5">
            {compact ? (
              <div className="mx-3 mb-1 border-t border-white/10" aria-hidden />
            ) : (
              <button
                type="button"
                aria-expanded={isOpen}
                onClick={() => toggle(g.key)}
                className="flex min-h-7 items-center justify-between px-3 text-[11px] font-semibold tracking-wider text-slate-400 uppercase hover:text-slate-200"
              >
                {g.label}
                <ChevronDown
                  aria-hidden
                  className={`h-3.5 w-3.5 transition-transform ${isOpen ? '' : '-rotate-90'}`}
                />
              </button>
            )}
            {isOpen
              ? g.items.map((item) => (
                  <Item
                    key={item.to}
                    item={item}
                    compact={compact}
                    count={counts[item.to] ?? 0}
                    pinned={pinned.includes(item.to)}
                    onPin={(to) => setPinned(pins.toggle(to))}
                    onGo={onGo}
                  />
                ))
              : null}
          </div>
        );
      })}
      <div className="flex flex-col gap-0.5">
        {compact ? <div className="mx-3 mb-1 border-t border-white/10" aria-hidden /> : null}
        <Item
          item={settingsItem}
          compact={compact}
          count={0}
          pinned={false}
          onGo={onGo}
          activeFor="/settings"
        />
      </div>
    </nav>
  );
}

function QuickBarButton({ compact, onOpen }: { compact: boolean; onOpen: () => void }) {
  return (
    <button
      type="button"
      onClick={onOpen}
      aria-label="Search or go to (Ctrl K)"
      title="Search or go to (Ctrl K)"
      className={`flex min-h-10 items-center gap-2 rounded-md border border-white/10 bg-white/5 px-3 text-sm text-slate-400 hover:text-white ${compact ? 'justify-center px-0' : ''}`}
    >
      <Search aria-hidden className="h-4 w-4" />
      {compact ? null : (
        <>
          <span className="flex-1 text-left">Search or go to…</span>
          <kbd className="rounded border border-white/20 px-1 text-[11px]">Ctrl K</kbd>
        </>
      )}
    </button>
  );
}

/** The phone's bottom bar: Home, My work, Jobs, Inbox and More (Sprint 20A). */
function TabBar({ onMore }: { onMore: () => void }) {
  const groups = useVisibleGroups();
  const counts = useCounts();
  const items = groups.flatMap((g) => g.items);
  const tabs = tabPaths.map((p) => items.find((i) => i.to === p)).filter((i): i is NavItem => !!i);
  const moreCount = Object.entries(counts)
    .filter(([to]) => !tabs.some((t) => t.to === to))
    .reduce((sum, [, n]) => sum + n, 0);
  return (
    <nav
      aria-label="Main"
      className="fixed inset-x-0 bottom-0 z-40 flex border-t border-border bg-surface pb-[env(safe-area-inset-bottom)] md:hidden"
    >
      {tabs.map((item) => (
        <NavLink
          key={item.to}
          to={item.to}
          end
          className={({ isActive }) =>
            `relative flex min-h-14 flex-1 flex-col items-center justify-center gap-0.5 text-[11px] ${isActive ? 'font-semibold text-brand' : 'text-text-muted'}`
          }
        >
          <item.icon aria-hidden className="h-5 w-5" />
          <span className="max-w-full truncate px-1">{item.label}</span>
        </NavLink>
      ))}
      <button
        type="button"
        onClick={onMore}
        className="relative flex min-h-14 flex-1 flex-col items-center justify-center gap-0.5 text-[11px] text-text-muted"
      >
        <Menu aria-hidden className="h-5 w-5" />
        More
        {moreCount > 0 ? (
          <span
            className="absolute top-1.5 right-[calc(50%-18px)] h-2.5 w-2.5 rounded-full bg-amber-500"
            aria-label={`${moreCount} waiting`}
          />
        ) : null}
      </button>
    </nav>
  );
}

/** Application frame: navigation, company identity and the routed page. */
export function AppShell() {
  const { company, setActiveCompany } = useBranding();
  const myCompanies = useCompanies();
  // Signed in, the menu, words and colours follow a company the person works
  // in (Sprint 53G): a property manager was shown the founding IT company's
  // name and "Tickets".
  useEffect(() => {
    const list = myCompanies.data?.data;
    if (!list?.length || (company && list.some((c) => c.id === company.id))) return;
    setActiveCompany(list[0]!);
  }, [myCompanies.data, company, setActiveCompany]);
  const [compact, setCompact] = useState(() => rail.read());
  const [quick, setQuick] = useState(false);
  const [more, setMore] = useState(false);
  const openQuick = useCallback(() => setQuick(true), []);
  useQuickBarShortcut(openQuick);

  function toggleRail() {
    setCompact(!compact);
    rail.write(!compact);
  }

  return (
    <div className="flex min-h-screen">
      <aside
        className={`sticky top-0 hidden h-screen shrink-0 flex-col gap-5 overflow-x-hidden overflow-y-auto overscroll-contain scroll-smooth nav-scroll bg-[#0A1424] p-3 text-slate-300 md:flex ${compact ? 'w-[68px]' : 'w-64'}`}
      >
        <CompanySwitcher compact={compact} />
        <QuickBarButton compact={compact} onOpen={openQuick} />
        <MainMenu compact={compact} />
        <div className="mt-auto flex flex-col gap-3 border-t border-white/10 pt-3">
          <Item item={ideasItem} compact={compact} count={0} pinned={false} />
          <Account compact={compact} />
          {compact ? null : <AiCreditsLine />}
          <div className={`flex items-center ${compact ? 'flex-col gap-2' : 'justify-between'}`}>
            {compact ? null : <ApiStatus />}
            <button
              type="button"
              onClick={toggleRail}
              aria-label={compact ? 'Show the full menu' : 'Show icons only'}
              title={compact ? 'Show the full menu' : 'Show icons only'}
              className="flex h-8 w-8 items-center justify-center rounded-md hover:bg-white/10"
            >
              {compact ? (
                <ChevronsRight aria-hidden className="h-4 w-4" />
              ) : (
                <ChevronsLeft aria-hidden className="h-4 w-4" />
              )}
            </button>
          </div>
        </div>
      </aside>
      <main className="min-w-0 flex-1 p-4 pb-24 has-[>[data-fill]]:flex has-[>[data-fill]]:flex-col md:p-10">
        <div className="mb-4 flex items-center gap-2 md:hidden">
          <CompanyMark company={company} />
          <span className="flex-1 truncate font-bold">{company?.name ?? t('app.name')}</span>
          <button
            type="button"
            aria-label="Search or go to"
            onClick={openQuick}
            className="flex h-11 w-11 items-center justify-center rounded-md border border-border"
          >
            <Search aria-hidden className="h-5 w-5" />
          </button>
        </div>
        <ViewAsBanner />
        <TwoFactorDue />
        <ReadOnlyBar />
        <DemoBar />
        <TrialBar />
        <RunningTimer />
        <ModuleGate>
          <PageErrorBoundary>
            <Outlet />
          </PageErrorBoundary>
        </ModuleGate>
      </main>
      <TabBar onMore={() => setMore(true)} />
      {more ? (
        <div
          className="fixed inset-0 z-50 flex flex-col bg-[#0A1424] p-4 text-slate-300 md:hidden"
          role="dialog"
          aria-modal="true"
          aria-label="Menu"
        >
          <div className="mb-4 flex items-center justify-between">
            <CompanySwitcher />
            <button
              type="button"
              aria-label="Close menu"
              onClick={() => setMore(false)}
              className="flex h-11 w-11 items-center justify-center rounded-md hover:bg-white/10"
            >
              <X aria-hidden className="h-5 w-5" />
            </button>
          </div>
          <div className="flex-1 overflow-y-auto">
            <MainMenu compact={false} onGo={() => setMore(false)} />
            <div className="mt-4 border-t border-white/10 pt-3">
              <Item
                item={ideasItem}
                compact={false}
                count={0}
                pinned={false}
                onGo={() => setMore(false)}
              />
            </div>
          </div>
          <div className="border-t border-white/10 pt-3">
            <Account compact={false} />
          </div>
        </div>
      ) : null}
      {quick ? <QuickBar onClose={() => setQuick(false)} /> : null}
      <Guide />
    </div>
  );
}

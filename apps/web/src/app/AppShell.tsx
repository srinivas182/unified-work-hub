import { NavLink, Outlet, useNavigate } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { SearchBox } from '../pages/home/SearchPage';
import { Guide } from '../components/guide/Guide';
import { t } from '@uwh/i18n';
import { api, unwrap, useApiHealth, useMe } from '../lib/api';
import { CompanyMark } from '../lib/branding';
import { capitalise, term } from '../lib/jobs';
import { can } from '../lib/permissions';
import { useBranding, useCompanies } from '../lib/branding-context';

/** Menu items; `permission` hides an item from people who can't use it (ADR-0020). */
const nav: { to: string; label: string; permission?: string }[] = [
  { to: '/', label: 'Home' },
  { to: '/my-work', label: t('nav.myWork') },
  { to: '/jobs', label: 'Jobs' },
  { to: '/inbox', label: t('nav.inbox'), permission: 'inbox.conversation.view' },
  { to: '/chat', label: 'Chat', permission: 'chat.message.send' },
  { to: '/calendar', label: 'Calendar', permission: 'calendar.event.view' },
  { to: '/approvals', label: t('nav.approvals') },
  { to: '/triage', label: 'Requests to sort', permission: 'routing.request.sort' },
  { to: '/clients', label: 'Clients', permission: 'clients.client.view' },
  { to: '/settings/companies', label: 'Companies' },
  { to: '/settings/people', label: 'People', permission: 'identity.person.view' },
  { to: '/settings/roles', label: 'Roles', permission: 'identity.person.view' },
  { to: '/settings/audit', label: 'Audit log', permission: 'audit.event.view' },
  { to: '/settings/inbox', label: 'Inbox settings', permission: 'inbox.mailbox.manage' },
  {
    to: '/settings/templates',
    label: 'Document templates',
    permission: 'documents.template.manage',
  },
  { to: '/settings/job-forms', label: 'Job forms', permission: 'work.type.manage' },
  { to: '/settings/routing', label: 'Sending requests', permission: 'routing.rule.manage' },
  { to: '/workflows', label: 'Workflows', permission: 'workflows.workflow.view' },
  { to: '/settings/approvals', label: 'Who approves what', permission: 'approvals.rule.manage' },
  { to: '/settings/time-targets', label: 'Time targets', permission: 'targets.rule.manage' },
  { to: '/settings/morning-summary', label: 'Morning summary' },
  { to: '/ideas', label: 'Ideas and issues' },
  { to: '/settings/preferences', label: 'Your preferences' },
  { to: '/setup', label: 'Set up a company', permission: 'setup.company.run' },
  { to: '/settings/security', label: 'Security' },
  { to: '/design', label: 'Design system' },
];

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

/**
 * Company switcher. A company with its own web address opens there, already
 * signed in (ADR-0018); otherwise the switch happens in place.
 */
function CompanySwitcher() {
  const companies = useCompanies();
  const { company, setActiveCompany } = useBranding();
  const active = (companies.data?.data ?? []).filter((c) => !c.archived);
  if (active.length < 2) return null;

  async function onChange(id: string) {
    const target = active.find((c) => c.id === id);
    if (!target) return;
    const result = unwrap(
      await api.POST('/auth/switch-company', { body: { company_id: id } }),
    ) as unknown as {
      url: string | null;
    };
    if (result.url) {
      window.location.assign(result.url);
      return;
    }
    setActiveCompany(target);
  }

  return (
    <label className="flex flex-col gap-1 text-xs text-slate-400">
      Company
      <select
        className="min-h-10 rounded-md border border-white/20 bg-white/5 px-2 text-sm text-white"
        value={company?.id ?? ''}
        onChange={(event) => void onChange(event.currentTarget.value)}
      >
        {active.map((c) => (
          <option key={c.id} value={c.id} className="text-black">
            {c.name}
          </option>
        ))}
      </select>
    </label>
  );
}

function Account() {
  const me = useMe();
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  async function signOut() {
    await api.POST('/auth/sign-out');
    queryClient.clear();
    navigate('/sign-in', { replace: true });
  }

  return (
    <div className="flex flex-col gap-1 text-sm">
      <p className="font-semibold text-white">{me.data?.user.name}</p>
      <p className="text-xs text-slate-400">{me.data?.workspace?.name}</p>
      <button
        type="button"
        className="mt-1 self-start text-xs font-semibold underline"
        onClick={() => void signOut()}
      >
        Sign out
      </button>
    </div>
  );
}

function ApiStatus() {
  const { isSuccess, isError } = useApiHealth();
  const label = isSuccess ? 'Connected' : isError ? 'API not reachable' : 'Checking…';
  const tone = isSuccess ? 'text-success' : isError ? 'text-warning' : 'text-text-muted';
  return (
    <p className={`text-xs font-semibold ${tone}`} role="status">
      <span aria-hidden>{isSuccess ? '● ' : isError ? '▲ ' : '○ '}</span>
      {label}
    </p>
  );
}

/** Application frame: navigation, company identity and the routed page. */
export function AppShell() {
  const { company, wording } = useBranding();
  const me = useMe();
  const navigate = useNavigate();
  return (
    <div className="flex min-h-screen">
      <aside className="hidden w-60 flex-col gap-6 bg-[#0A1424] p-4 text-slate-200 md:flex">
        <div className="flex items-center gap-2 font-bold text-white">
          <CompanyMark company={company} />
          {company?.name ?? t('app.name')}
        </div>
        <CompanySwitcher />
        <SearchBox onSearch={(term) => navigate(`/search?${new URLSearchParams({ q: term })}`)} />
        <nav aria-label="Main" className="flex flex-col gap-1">
          {nav
            .filter((item) => !item.permission || can(me.data, item.permission))
            .map((item) =>
              item.to === '/jobs'
                ? { ...item, label: capitalise(term(wording, 'job.plural')) }
                : item,
            )
            .map((item) => (
              <NavLink
                key={item.to}
                to={item.to}
                data-guide={`nav:${item.to}`}
                end
                className={({ isActive }) =>
                  `rounded-md px-3 py-2 text-sm ${isActive ? 'bg-white/10 font-semibold text-white' : 'hover:bg-white/5'}`
                }
              >
                {item.label}
              </NavLink>
            ))}
        </nav>
        <div className="mt-auto flex flex-col gap-4">
          <Account />
          <ApiStatus />
        </div>
      </aside>
      <main className="flex-1 p-6 md:p-10">
        <TwoFactorDue />
        <Outlet />
      </main>
      <Guide />
    </div>
  );
}

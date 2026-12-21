import { NavLink, Outlet, useNavigate } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { t } from '@uwh/i18n';
import { api, useApiHealth, useMe } from '../lib/api';

const nav = [
  { to: '/', label: t('nav.myWork') },
  { to: '/inbox', label: t('nav.inbox') },
  { to: '/approvals', label: t('nav.approvals') },
  { to: '/settings/people', label: 'People' },
  { to: '/settings/security', label: 'Security' },
  { to: '/design', label: 'Design system' },
];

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
  return (
    <div className="flex min-h-screen">
      <aside className="hidden w-60 flex-col gap-6 bg-[#0A1424] p-4 text-slate-200 md:flex">
        <div className="flex items-center gap-2 font-bold text-white">
          <span
            aria-hidden
            className="grid size-8 place-items-center rounded-md bg-brand text-brand-contrast"
          >
            U
          </span>
          {t('app.name')}
        </div>
        <nav aria-label="Main" className="flex flex-col gap-1">
          {nav.map((item) => (
            <NavLink
              key={item.to}
              to={item.to}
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
        <Outlet />
      </main>
    </div>
  );
}

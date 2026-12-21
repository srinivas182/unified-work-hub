import { NavLink, Outlet } from 'react-router';
import { t } from '@uwh/i18n';
import { useApiHealth } from '../lib/api';

const nav = [
  { to: '/', label: t('nav.myWork') },
  { to: '/inbox', label: t('nav.inbox') },
  { to: '/approvals', label: t('nav.approvals') },
  { to: '/design', label: 'Design system' },
];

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
        <div className="mt-auto">
          <ApiStatus />
        </div>
      </aside>
      <main className="flex-1 p-6 md:p-10">
        <Outlet />
      </main>
    </div>
  );
}

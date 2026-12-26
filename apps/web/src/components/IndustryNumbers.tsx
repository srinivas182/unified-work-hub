import { useMe } from '../lib/api';
import { moduleOn } from '../lib/modules';
import { can, holdsAny } from '../lib/permissions';
import { ModuleKpis } from './ModuleKpis';

/**
 * Home's numbers for the business's own industry (Sprint 53C, ADR-0146). An industry
 * pack switches on its modules, so the first two industry modules that are on decide
 * what shows: a property agency sees units let and rent, a courier sees today's stops.
 */
const INDUSTRY: { key: string; title: string }[] = [
  { key: 'property', title: 'Properties at a glance' },
  { key: 'delivery', title: 'Deliveries at a glance' },
  { key: 'field', title: 'Visits at a glance' },
  { key: 'bookings', title: 'Bookings at a glance' },
  { key: 'devices', title: 'Client devices at a glance' },
  { key: 'compliance', title: 'Compliance at a glance' },
  { key: 'assets', title: 'Assets at a glance' },
  { key: 'documents', title: 'Documents at a glance' },
];

export function IndustryNumbers({ companyId }: { companyId?: string }) {
  const me = useMe();
  // Without the module list we can't tell the industry; show nothing rather than guess.
  if (!me.data?.modules_off) return null;
  // On in the company, and the person holds one of the module's permissions
  // (Sprint 53G: HR was sent asset numbers it couldn't see).
  const on = INDUSTRY.filter(
    (m) => moduleOn(me.data, m.key, companyId) && holdsAny(me.data, `${m.key}.`, companyId),
  ).slice(0, 2);
  if (on.length === 0) return null;
  return (
    <div className="flex flex-col gap-4">
      {on.map((m) => (
        <ModuleKpis key={m.key} module={m.key} companyId={companyId} title={m.title} compact />
      ))}
    </div>
  );
}

/**
 * Home's numbers for what the person looks after (Sprint 53G): finance sees
 * money owed and claims to pay, HR sees who's away and leave waiting. Before,
 * finance and HR opened Home to job tiles that weren't theirs.
 */
const ROLE: { key: string; module: string; permission: string; title: string }[] = [
  {
    key: 'invoices',
    module: 'billing',
    permission: 'accounting.books.view',
    title: 'Money at a glance',
  },
  {
    key: 'expenses',
    module: 'expenses',
    permission: 'expenses.claim.pay',
    title: 'Claims at a glance',
  },
  { key: 'leave', module: 'leave', permission: 'staff.record.manage', title: 'People at a glance' },
];

export function RoleNumbers({ companyId }: { companyId?: string }) {
  const me = useMe();
  if (!me.data?.permissions) return null;
  const rows = ROLE.filter(
    (r) => can(me.data, r.permission, companyId) && moduleOn(me.data, r.module, companyId),
  );
  // Money owed covers claims for people who see both.
  const shown = rows.some((r) => r.key === 'invoices')
    ? rows.filter((r) => r.key !== 'expenses')
    : rows;
  if (shown.length === 0) return null;
  return (
    <div className="flex flex-col gap-4">
      {/* One row: Home already shows the industry's own numbers (Sprint 53G). */}
      {shown.slice(0, 1).map((r) => (
        <ModuleKpis key={r.key} module={r.key} companyId={companyId} title={r.title} compact />
      ))}
    </div>
  );
}

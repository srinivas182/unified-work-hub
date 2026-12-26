import { useMe } from '../lib/api';
import { moduleOn } from '../lib/modules';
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
  const on = INDUSTRY.filter((m) => moduleOn(me.data, m.key, companyId)).slice(0, 2);
  if (on.length === 0) return null;
  return (
    <div className="flex flex-col gap-4">
      {on.map((m) => (
        <ModuleKpis key={m.key} module={m.key} companyId={companyId} title={m.title} compact />
      ))}
    </div>
  );
}

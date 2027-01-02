import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { TriangleAlert, Wallet } from 'lucide-react';
import { useMe } from '../../lib/api';
import { usePaySettings } from '../../lib/payroll';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { PayItemsView } from './PayItemsView';
import { PayPeople } from './PayPeople';
import { PayRuns } from './PayRuns';
import { SarsView } from './SarsView';
import { PaySettingsView } from './PaySettingsView';

type Tab = 'runs' | 'sars' | 'people' | 'items' | 'settings';

/** Payroll (Sprint 37): pay runs, people's pay, earnings and deductions, and settings. */
export function PayrollPage() {
  const me = useMe();
  const ids = companiesWhere(me.data, 'payroll.pay.manage');
  const companies = memberCompanies(me.data).filter((c) => ids.includes(c.id));
  const [companyId, setCompanyId] = useState<string>();
  const company = companyId ?? companies[0]?.id;
  const [tab, setTab] = useState<Tab>('runs');
  const tabs: { key: Tab; label: string }[] = [
    { key: 'runs', label: 'Pay runs' },
    { key: 'sars', label: 'SARS' },
    { key: 'people', label: 'People' },
    { key: 'items', label: 'Earnings and deductions' },
    { key: 'settings', label: 'Settings' },
  ];

  return (
    <div className="flex max-w-5xl flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Wallet aria-hidden className="h-6 w-6 text-brand" /> Payroll
          </h1>
          <p className="text-sm text-text-muted">
            Pay your people with South African PAYE, UIF and SDL worked out for you.
          </p>
        </div>
        {companies.length > 1 ? (
          <select
            aria-label="Company"
            value={company}
            onChange={(e) => setCompanyId(e.target.value)}
            className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
          >
            {companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        ) : null}
      </header>
      {company ? <TaxTablesNotice companyId={company} /> : null}
      {company ? <ModuleKpis module="payroll" companyId={company} /> : null}
      {!company ? (
        <p className="text-sm text-text-muted">
          Only people who manage payroll see everyone’s pay. Your own payslips are under My
          payslips.
        </p>
      ) : (
        <>
          <div
            role="tablist"
            aria-label="Show"
            className="flex max-w-full gap-1 self-start overflow-x-auto rounded-lg border border-border bg-surface p-1"
          >
            {tabs.map((t) => (
              <button
                key={t.key}
                role="tab"
                type="button"
                aria-selected={tab === t.key}
                onClick={() => setTab(t.key)}
                className={`min-h-9 shrink-0 whitespace-nowrap rounded-md px-3 text-sm ${tab === t.key ? 'bg-brand font-semibold text-white' : 'hover:bg-background'}`}
              >
                {t.label}
              </button>
            ))}
          </div>
          {tab === 'runs' ? (
            <PayRuns key={company} companyId={company} />
          ) : tab === 'sars' ? (
            <SarsView companyId={company} />
          ) : tab === 'people' ? (
            <PayPeople companyId={company} />
          ) : tab === 'items' ? (
            <PayItemsView companyId={company} />
          ) : (
            <PaySettingsView companyId={company} />
          )}
        </>
      )}
    </div>
  );
}

/** Warns while SARS's new tables aren't loaded, so people check their payslips later. */
function TaxTablesNotice({ companyId }: { companyId: string }) {
  const notice = usePaySettings(companyId).data?.tax_tables_notice;
  if (!notice) return null;
  return (
    <p
      role="status"
      className="flex items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm"
    >
      <TriangleAlert aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-amber-700" />
      {notice}
    </p>
  );
}

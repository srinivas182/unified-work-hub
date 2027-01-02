import { useState } from 'react';
import { Landmark } from 'lucide-react';
import { useMe } from '../../lib/api';
import { useBooks } from '../../lib/accounting';
import { can, companiesWhere, memberCompanies } from '../../lib/permissions';
import { AgeingView } from './AgeingView';
import { Bank } from './Bank';
import { ChartOfAccounts } from './ChartOfAccounts';
import { ConsolidatedView } from './ConsolidatedView';
import { Journals } from './Journals';
import { Months } from './Months';
import { OpeningBalances } from './OpeningBalances';
import { PostingIssues } from './PostingIssues';
import { WhereThingsLand } from './WhereThingsLand';
import { ReportsView } from './ReportsView';
import { TrialBalanceView } from './TrialBalanceView';
import { VatView } from './VatView';
import { SetUpBooks } from './SetUpBooks';
import { SyncView } from './SyncView';
import { FinanceOverview } from './FinanceOverview';
import { PayrollJournalsView } from './PayrollJournalsView';

type Tab =
  | 'overview'
  | 'bank'
  | 'debtors'
  | 'creditors'
  | 'vat'
  | 'reports'
  | 'journals'
  | 'trial'
  | 'accounts'
  | 'land'
  | 'opening'
  | 'months'
  | 'sync'
  | 'payroll'
  | 'group';

/**
 * Accounting (Sprint 32): each company's books. Before set-up it's one
 * friendly step; after, the chart of accounts and the months of the year.
 */
export function AccountingPage() {
  const me = useMe();
  const ids = companiesWhere(me.data, 'accounting.books.view');
  const companies = memberCompanies(me.data).filter((c) => ids.includes(c.id));
  const [companyId, setCompanyId] = useState<string>();
  const company = companyId ?? companies[0]?.id;
  const view = useBooks(company);
  // ?tab=sync opens a tab directly (the return from signing in to Xero).
  const [tab, setTab] = useState<Tab>(() =>
    new URLSearchParams(window.location.search).get('tab') === 'sync' ? 'sync' : 'overview',
  );
  const [posted, setPosted] = useState<number | null>(null);
  const books = view.data?.books;
  const canPost = company ? can(me.data, 'accounting.journals.post', company) : false;
  // The everyday jobs first (module review: a layman saw 10 tabs including "Journals" and "Trial
  // balance"). The rarely used ones sit together under "For your accountant".
  const tabs: { key: Tab; label: string }[] = [
    { key: 'overview', label: 'Overview' },
    { key: 'bank', label: 'Bank' },
    { key: 'debtors', label: 'Customers' },
    { key: 'creditors', label: 'Suppliers' },
    { key: 'vat', label: 'VAT' },
    { key: 'reports', label: 'Reports' },
    ...(companies.length > 1 ? [{ key: 'group' as Tab, label: 'Group' }] : []),
    { key: 'journals', label: 'For your accountant' },
  ];
  const setup: { key: Tab; label: string }[] = [
    { key: 'journals', label: 'Journals' },
    { key: 'trial', label: 'Trial balance' },
    { key: 'accounts', label: 'Chart of accounts' },
    { key: 'land', label: 'Where it lands' },
    { key: 'opening', label: 'Opening balances' },
    { key: 'months', label: 'Close a month' },
    { key: 'sync', label: 'Xero or Sage' },
    { key: 'payroll', label: 'Payroll journals' },
  ];
  const inSetup = setup.some((x) => x.key === tab);

  return (
    <div className="flex max-w-5xl flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Landmark aria-hidden className="h-6 w-6 text-brand" /> Accounting
          </h1>
          <p className="text-sm text-text-muted">
            {books
              ? `${books.industry_name} books · year ends in ${new Date(2000, books.year_end_month - 1, 1).toLocaleString('en-ZA', { month: 'long' })}`
              : 'Your books, kept as you work: invoices, payments and supplier bills post themselves.'}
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

      {!company ? (
        <p className="text-sm text-text-muted">
          Only finance people, admins and owners see the books.
        </p>
      ) : null}
      {view.isLoading ? <p className="text-sm text-text-muted">Opening the books…</p> : null}

      {view.data && !books && company ? (
        <SetUpBooks companyId={company} view={view.data} onDone={setPosted} />
      ) : null}

      {books && company && view.data ? (
        <>
          <PostingIssues companyId={company} canManage={view.data.can_manage} posted={posted} />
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
                aria-selected={t.key === 'journals' ? inSetup : tab === t.key}
                onClick={() => setTab(t.key === 'journals' && inSetup ? tab : t.key)}
                className={`inline-flex min-h-9 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-md px-2.5 text-sm ${(t.key === 'journals' ? inSetup : tab === t.key) ? 'bg-brand font-semibold text-white' : 'hover:bg-background'}`}
              >
                {t.label}
              </button>
            ))}
          </div>
          {inSetup ? (
            <div
              role="tablist"
              aria-label="For your accountant"
              className="-mt-2 flex flex-wrap gap-4 border-b border-border text-sm"
            >
              {setup.map((x) => (
                <button
                  key={x.key}
                  role="tab"
                  type="button"
                  aria-selected={tab === x.key}
                  onClick={() => setTab(x.key)}
                  className={`-mb-px border-b-2 pb-2 ${tab === x.key ? 'border-brand font-semibold text-text' : 'border-transparent text-text-muted hover:text-text'}`}
                >
                  {x.label}
                </button>
              ))}
            </div>
          ) : null}
          {tab === 'bank' ? (
            <Bank
              companyId={company}
              canManage={view.data.can_manage}
              canReopen={view.data.can_reopen}
            />
          ) : tab === 'debtors' || tab === 'creditors' ? (
            <AgeingView key={tab} companyId={company} side={tab} canManage={view.data.can_manage} />
          ) : tab === 'vat' ? (
            <VatView
              companyId={company}
              canManage={view.data.can_manage}
              canPost={canPost}
              canReopen={view.data.can_reopen}
            />
          ) : tab === 'reports' ? (
            <ReportsView companyId={company} books={books} canManage={view.data.can_manage} />
          ) : tab === 'journals' ? (
            <Journals companyId={company} canPost={canPost} />
          ) : tab === 'trial' ? (
            <TrialBalanceView companyId={company} />
          ) : tab === 'accounts' ? (
            <ChartOfAccounts companyId={company} canManage={view.data.can_manage} />
          ) : tab === 'land' ? (
            <WhereThingsLand companyId={company} canManage={view.data.can_manage} />
          ) : tab === 'opening' ? (
            <OpeningBalances companyId={company} books={books} canPost={canPost} />
          ) : tab === 'sync' ? (
            <SyncView
              companyId={company}
              canManage={view.data.can_manage}
              canPost={canPost}
              startsOn={books.starts_on}
            />
          ) : tab === 'overview' ? (
            <FinanceOverview companyId={company} onOpen={setTab} />
          ) : tab === 'payroll' ? (
            <PayrollJournalsView companyId={company} canPost={canPost} />
          ) : tab === 'group' ? (
            <ConsolidatedView
              onOpen={(id) => {
                setCompanyId(id);
                setTab('journals');
              }}
            />
          ) : (
            <Months companyId={company} view={view.data} />
          )}
        </>
      ) : null}
    </div>
  );
}

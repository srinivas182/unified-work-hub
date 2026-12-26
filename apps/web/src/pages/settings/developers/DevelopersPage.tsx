import { useState } from 'react';
import { BookOpen, Code, KeyRound, Webhook as WebhookIcon } from 'lucide-react';
import { EmptyState } from '../../../components/ui';
import { useMe } from '../../../lib/api';
import { useDevelopers } from '../../../lib/developers';
import { moduleOn } from '../../../lib/modules';
import { companiesWhere, memberCompanies } from '../../../lib/permissions';
import { GuideTab } from './GuideTab';
import { KeysTab } from './KeysTab';
import { WebhooksTab } from './WebhooksTab';

type Tab = 'keys' | 'webhooks' | 'guide';

const TABS: { key: Tab; label: string; icon: typeof KeyRound }[] = [
  { key: 'keys', label: 'API keys', icon: KeyRound },
  { key: 'webhooks', label: 'Webhooks', icon: WebhookIcon },
  { key: 'guide', label: 'API guide', icon: BookOpen },
];

/** Settings → Developers (Sprint 45B): connect other systems with API keys and signed webhooks. */
export function DevelopersPage() {
  const me = useMe();
  const companies = memberCompanies(me.data).filter(
    (c) =>
      moduleOn(me.data, 'developers', c.id) &&
      companiesWhere(me.data, 'developers.api.manage').includes(c.id),
  );
  const [picked, setPicked] = useState('');
  const company = picked || companies[0]?.id || '';
  const [tab, setTab] = useState<Tab>('keys');
  const data = useDevelopers(company);

  if (me.data && companies.length === 0)
    return (
      <EmptyState
        icon={Code}
        title="Developers is off"
        message="An owner can switch it on in Settings → Modules, then make API keys and webhooks here."
      />
    );

  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-5 p-4 sm:p-6">
      <header className="flex flex-col gap-3 sm:flex-row sm:items-end">
        <div className="flex-1">
          <h1 className="text-2xl font-semibold">Developers</h1>
          <p className="text-sm text-text-muted">
            Connect your accounting, booking or field apps. Keys let them read and create work;
            webhooks tell them the moment something changes.
          </p>
        </div>
        {companies.length > 1 ? (
          <label className="flex flex-col gap-1 text-sm font-semibold">
            Company
            <select
              className="min-h-11 rounded-md border border-border bg-surface px-3"
              value={company}
              onChange={(e) => setPicked(e.target.value)}
            >
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
          </label>
        ) : null}
      </header>

      <nav
        role="tablist"
        aria-label="Developers"
        className="flex gap-1 overflow-x-auto border-b border-border"
      >
        {TABS.map((t) => (
          <button
            key={t.key}
            role="tab"
            type="button"
            aria-selected={tab === t.key}
            onClick={() => setTab(t.key)}
            className={`-mb-px inline-flex min-h-11 shrink-0 items-center gap-2 whitespace-nowrap border-b-2 px-3 text-sm font-semibold ${
              tab === t.key
                ? 'border-brand text-text'
                : 'border-transparent text-text-muted hover:text-text'
            }`}
          >
            <t.icon aria-hidden className="h-4 w-4" />
            {t.label}
            {t.key === 'keys' && data.data ? (
              <span className="rounded-full bg-surface-muted px-2 text-xs">
                {data.data.keys.filter((k) => k.status === 'on').length}
              </span>
            ) : null}
            {t.key === 'webhooks' && data.data ? (
              <span className="rounded-full bg-surface-muted px-2 text-xs">
                {data.data.webhooks.length}
              </span>
            ) : null}
          </button>
        ))}
      </nav>

      {data.isLoading || !data.data ? (
        <p className="text-sm text-text-muted">Loading…</p>
      ) : tab === 'keys' ? (
        <KeysTab companyId={company} data={data.data} onGuide={() => setTab('guide')} />
      ) : tab === 'webhooks' ? (
        <WebhooksTab companyId={company} data={data.data} />
      ) : (
        <GuideTab companyId={company} data={data.data} />
      )}
    </div>
  );
}

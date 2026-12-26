import { AlertOctagon, AlertTriangle, CheckCircle2, ShieldAlert } from 'lucide-react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { hq } from './client';

/**
 * Security alerts (Sprint 54D, ADR-0154): things that may be an attack, or a
 * protection that stopped working, from every cell. High and critical ones are
 * also emailed to HQ owners and admins. Ids and counts only, never personal details.
 */
export interface SecurityAlert {
  id: string;
  cell: string;
  group_id: string | null;
  workspace: string | null;
  kind: string;
  severity: 'medium' | 'high' | 'critical';
  summary: string;
  context: Record<string, string | number | boolean | null>;
  created_at: string;
  acknowledged: { by: string | null; at: string } | null;
}

/** Plain-language “what to do” for each kind of alert. */
const advice: Record<string, string> = {
  'sign_in.account_attacked':
    'The account is locked for a while. Check whether its owner needs help signing in.',
  'confirm.locked':
    'Their session may be in the wrong hands: sign them out everywhere and tell the owner.',
  'hq.sign_in.locked': 'If it wasn’t one of us, follow the security compromise runbook.',
  'edge.bypass': 'Check the cell’s firewall and the edge key.',
  'malware.upload':
    'Nothing was saved. Tell the workspace: one of their computers may be infected.',
  'malware.email': 'It was removed before anyone opened it. Usually nothing to do.',
  'malware.scanner_down': 'Restart the scanner on that cell.',
  'sending.limit': 'Check it isn’t sending spam before raising its limit.',
  'ai.limit': 'Check for misuse or an automation stuck in a loop.',
  'keys.decrypt_failed': 'Check the cell’s key setting (UWH_DATA_KEK) before anything else.',
  'abuse.reports': 'Review the reports on the Quarantines page.',
};

/** Risky actions (new keys, new admins, bulk exports) are usually normal for a customer. */
function adviceFor(kind: string): string | undefined {
  return (
    advice[kind] ??
    (kind.startsWith('risky.')
      ? 'Usually normal. Look closer if it’s unexpected for this workspace, or comes with other alerts.'
      : undefined)
  );
}

const tone = {
  critical: { icon: AlertOctagon, badge: 'bg-danger text-white', text: 'text-danger' },
  high: { icon: AlertTriangle, badge: 'bg-danger/10 text-danger', text: 'text-danger' },
  medium: { icon: ShieldAlert, badge: 'bg-warning/15 text-warning', text: 'text-warning' },
} as const;

export function SecurityAlertsPage() {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const list = useQuery({
    queryKey: ['hq-security-alerts'],
    queryFn: () => hq<{ data: SecurityAlert[] }>('GET', 'security-alerts'),
  });
  const alerts = list.data?.data ?? [];
  const waiting = alerts.filter((a) => a.acknowledged === null);
  const weekAgo = list.dataUpdatedAt - 7 * 24 * 3600_000; // when the list was fetched
  const figures = [
    {
      label: 'Waiting for a look',
      value: waiting.length,
      tone: waiting.length > 0 ? 'text-danger' : 'text-success',
    },
    {
      label: 'Critical waiting',
      value: waiting.filter((a) => a.severity === 'critical').length,
      tone: waiting.some((a) => a.severity === 'critical') ? 'text-danger' : 'text-success',
    },
    {
      label: 'Last 7 days',
      value: alerts.filter((a) => Date.parse(a.created_at) >= weekAgo).length,
      tone: 'text-text',
    },
    {
      label: 'Workspaces involved',
      value: new Set(waiting.map((a) => a.group_id).filter(Boolean)).size,
      tone: 'text-text',
    },
  ];

  async function acknowledge(id: string) {
    const ok = await form.run(() => hq('POST', `security-alerts/${id}/acknowledge`, {}));
    if (ok) await queryClient.invalidateQueries({ queryKey: ['hq-security-alerts'] });
  }

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4">
      <div>
        <h1 className="text-2xl font-bold">Security alerts</h1>
        <p className="text-sm text-text-muted">
          Signs of an attack, or a protection that stopped working, from every cell. High and
          critical alerts are also emailed to HQ owners and admins. The same alert for the same
          workspace comes at most once an hour.
        </p>
      </div>
      <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        {figures.map((f) => (
          <div key={f.label} className="rounded-lg border border-border bg-surface p-3">
            <dt className="text-xs text-text-muted">{f.label}</dt>
            <dd className={`text-2xl font-bold tabular-nums ${f.tone}`}>{f.value}</dd>
          </div>
        ))}
      </dl>
      <FormMessage message={form.message} />
      <Card title={`Alerts (${alerts.length})`}>
        {list.isPending ? (
          <p className="text-sm text-text-muted">Loading…</p>
        ) : alerts.length === 0 ? (
          <p className="flex items-center gap-2 text-sm text-text-muted">
            <CheckCircle2 aria-hidden className="h-4 w-4 text-success" /> No alerts. All quiet.
          </p>
        ) : (
          <ul className="divide-y divide-border text-sm">
            {alerts.map((a) => {
              const t = tone[a.severity];
              const Icon = t.icon;
              return (
                <li key={a.id} className="flex flex-wrap items-start gap-3 py-3">
                  <Icon aria-hidden className={`mt-0.5 h-5 w-5 shrink-0 ${t.text}`} />
                  <div className="min-w-48 flex-1">
                    <p className="font-semibold">
                      {a.summary}{' '}
                      <span
                        className={`rounded-full px-2 py-0.5 text-xs font-medium capitalize ${t.badge}`}
                      >
                        {a.severity}
                      </span>
                    </p>
                    {adviceFor(a.kind) ? (
                      <p className="text-text-muted">{adviceFor(a.kind)}</p>
                    ) : null}
                    <p className="text-xs text-text-muted">
                      {new Date(a.created_at).toLocaleString('en-ZA')} · {a.workspace ?? 'Platform'}{' '}
                      · cell {a.cell}
                      {a.acknowledged
                        ? ` · looked at by ${a.acknowledged.by ?? 'a former HQ person'}`
                        : ''}
                    </p>
                  </div>
                  {a.acknowledged === null ? (
                    <Button
                      type="button"
                      variant="secondary"
                      onClick={() => void acknowledge(a.id)}
                    >
                      I’ve looked at this
                    </Button>
                  ) : null}
                </li>
              );
            })}
          </ul>
        )}
      </Card>
    </div>
  );
}

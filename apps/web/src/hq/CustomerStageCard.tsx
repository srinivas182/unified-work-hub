import { useQueryClient } from '@tanstack/react-query';
import { Check } from 'lucide-react';
import { Button, Card } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { hq } from './client';
import { useHqCan } from './hooks';

export type Stage = 'setup' | 'ready' | 'live';

const steps: { key: Stage; name: string; what: string }[] = [
  { key: 'setup', name: 'Setting up', what: 'Sample information only' },
  { key: 'ready', name: 'Ready', what: 'Real information can be imported' },
  { key: 'live', name: 'Live', what: 'In daily use' },
];

/**
 * A customer's way to real use (Sprint 48A, ADR-0139). Moving to "Ready" or "Live"
 * needs every hosting safeguard confirmed for the customer's cell.
 */
export function CustomerStageCard({ groupId, stage }: { groupId: string; stage: Stage }) {
  const canManage = useHqCan('cells.manage');
  const queryClient = useQueryClient();
  const form = useSubmit();
  const at = steps.findIndex((s) => s.key === stage);
  const next = steps[at + 1];

  async function move(to: Stage) {
    const ok = await form.run(async () => {
      await hq('PUT', `customers/${groupId}/stage`, { stage: to });
      return true;
    });
    if (ok) await queryClient.invalidateQueries({ queryKey: ['hq-customer', groupId] });
  }

  return (
    <Card title="Way to real use">
      <div className="flex flex-col gap-3 text-sm">
        <ol className="grid grid-cols-3 gap-2" aria-label="Stages">
          {steps.map((s, i) => (
            <li
              key={s.key}
              aria-current={i === at ? 'step' : undefined}
              className={`flex flex-col gap-1 rounded-md border p-2 ${
                i === at
                  ? 'border-brand bg-brand/5'
                  : i < at
                    ? 'border-emerald-300 dark:border-emerald-800'
                    : 'border-border'
              }`}
            >
              <span className="flex items-center gap-1.5 font-semibold">
                {i < at ? <Check aria-hidden className="h-4 w-4 text-emerald-600" /> : null}
                {s.name}
              </span>
              <span className="text-xs text-text-muted">{s.what}</span>
            </li>
          ))}
        </ol>
        {canManage ? (
          <div className="flex flex-wrap gap-2">
            {next ? (
              <Button loading={form.busy} onClick={() => void move(next.key)}>
                Move to {next.name.toLowerCase()}
              </Button>
            ) : null}
            {at > 0 ? (
              <Button variant="secondary" onClick={() => void move(steps[at - 1]!.key)}>
                Back to {steps[at - 1]!.name.toLowerCase()}
              </Button>
            ) : null}
          </div>
        ) : null}
        <FormMessage message={form.message} />
      </div>
    </Card>
  );
}

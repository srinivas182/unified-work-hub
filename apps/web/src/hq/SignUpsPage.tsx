import { useState } from 'react';
import { ModuleKpis } from '../components/ModuleKpis';
import type { ModuleInsights } from '../lib/insights';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Gift, UserPlus } from 'lucide-react';
import { Button } from '../components/ui';
import { useSubmit } from '../lib/forms';
import { FormMessage } from '../pages/auth/AuthLayout';
import { hq } from './client';

interface SignUps {
  trial: boolean;
  trial_package: string | null;
  after_trial_package: string | null;
  packages: { key: string; name: string; trial_days: number }[];
  trials_running: number;
}

const select = 'min-h-11 rounded-md border border-border bg-surface px-2 text-sm';

/**
 * Self sign-up and the free trial (Sprint 29B, ADR-0075). One switch, two
 * packages: what new sign-ups try (no card) and where they land when the
 * trial ends. Saving tells every cell at once; nothing to run on a server.
 */
export function SignUpsPage() {
  const data = useQuery({
    queryKey: ['hq-sign-ups'],
    queryFn: async () => (await hq<{ data: SignUps }>('GET', 'sign-ups')).data,
  });
  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-5">
      <header>
        <h1 className="flex items-center gap-2 text-2xl font-bold">
          <UserPlus aria-hidden className="h-6 w-6" /> Sign-ups
        </h1>
        <p className="text-sm text-text-muted">
          Let businesses sign up on their own and try everything free, with no card. When the trial
          ends they keep their work and move to the package you choose here.
        </p>
      </header>
      <ModuleKpis
        module="hq-sign-ups"
        load={async () => (await hq<{ data: ModuleInsights }>('GET', 'insights/sign-ups')).data}
      />
      {data.data ? <SignUpsForm key={JSON.stringify(data.data)} current={data.data} /> : null}
    </div>
  );
}

function SignUpsForm({ current }: { current: SignUps }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [trial, setTrial] = useState(current.trial);
  const [trialPackage, setTrialPackage] = useState(current.trial_package ?? '');
  const [after, setAfter] = useState(current.after_trial_package ?? '');
  const [saved, setSaved] = useState<string>();
  const days = current.packages.find((p) => p.key === trialPackage)?.trial_days ?? 0;

  async function save() {
    setSaved(undefined);
    const r = await form.run(() =>
      hq<{ cells: { reached: number; failed: string[] } }>('PUT', 'sign-ups', {
        trial,
        trial_package: trialPackage || null,
        after_trial_package: after || null,
      }),
    );
    if (r) {
      setSaved(
        r.cells.failed.length === 0
          ? `Saved and sent to all ${r.cells.reached} cells.`
          : `Saved. ${r.cells.failed.length} cells didn’t answer; they pick it up within ten minutes.`,
      );
      void queryClient.invalidateQueries({ queryKey: ['hq-sign-ups'] });
    }
  }

  return (
    <section className="flex flex-col gap-4 rounded-lg border border-border bg-surface p-5">
      <label className="flex items-center gap-3 text-sm font-semibold">
        <input
          type="checkbox"
          className="h-5 w-5"
          checked={trial}
          onChange={(e) => setTrial(e.target.checked)}
        />
        Free trial and quick sign-up for new businesses
      </label>
      <label className="flex flex-col gap-1 text-sm font-semibold">
        What they try
        <select
          className={select}
          value={trialPackage}
          onChange={(e) => setTrialPackage(e.target.value)}
        >
          <option value="">Choose a package</option>
          {current.packages.map((p) => (
            <option key={p.key} value={p.key}>
              {p.name} ({p.trial_days} days free)
            </option>
          ))}
        </select>
        <FormMessage message={form.fieldErrors.trial_package} />
      </label>
      <label className="flex flex-col gap-1 text-sm font-semibold">
        Where they go when the trial ends
        <select className={select} value={after} onChange={(e) => setAfter(e.target.value)}>
          <option value="">Choose a package</option>
          {current.packages.map((p) => (
            <option key={p.key} value={p.key}>
              {p.name}
            </option>
          ))}
        </select>
        <span className="font-normal text-text-muted">
          Their work stays. Parts outside this package lock until they choose a bigger one.
        </span>
        <FormMessage message={form.fieldErrors.after_trial_package} />
      </label>
      {trial && days > 0 ? (
        <p className="flex items-center gap-2 rounded-md bg-success/10 px-3 py-2 text-sm text-success">
          <Gift aria-hidden className="h-4 w-4" /> The sign-up page says: “{days} days free,
          everything included. No card needed.”
        </p>
      ) : null}
      <p className="text-sm text-text-muted">{current.trials_running} trials running now.</p>
      <FormMessage message={form.message} />
      <FormMessage tone="success" message={saved} />
      <Button className="self-start" loading={form.busy} onClick={() => void save()}>
        Save and send to cells
      </Button>
    </section>
  );
}

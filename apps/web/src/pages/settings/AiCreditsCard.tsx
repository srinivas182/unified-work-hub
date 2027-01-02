import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Sparkles } from 'lucide-react';
import { Button } from '../../components/ui';
import { useAiCredits } from '../../lib/aiCredits';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

const rand = (minor: number) =>
  `R ${(minor / 100).toLocaleString('en-ZA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const num = (n: number) => n.toLocaleString('en-ZA');
const day = (d: string) =>
  new Date(`${d}T12:00:00`).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long' });

/**
 * AI credits (R2, ADR-0168): what the package includes this month, what's
 * used and bought, and buying more packs (paid through HQ billing).
 */
export function AiCreditsCard() {
  const credits = useAiCredits();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [done, setDone] = useState<string>();
  const c = credits.data;
  if (!c || c.included === null) return null;
  const monthLeft = Math.max(0, c.included - c.used);
  const pct = c.included > 0 ? Math.min(100, Math.round((c.used / c.included) * 100)) : 100;

  async function buy(amount: number) {
    const r = await form.run(async () =>
      sendJson<{ data: { url?: string; done?: boolean; message: string } }>(
        'POST',
        'ai-credits/buy',
        { credits: amount },
      ),
    );
    const data = r?.data;
    if (data?.url && /^https:\/\//.test(data.url)) window.location.assign(data.url);
    else if (data) {
      setDone(data.message);
      void queryClient.invalidateQueries({ queryKey: ['ai-credits'] });
      void queryClient.invalidateQueries({ queryKey: ['plan'] });
    }
  }

  return (
    <section
      aria-label="AI credits"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4"
    >
      <div className="flex items-start gap-3">
        <Sparkles aria-hidden className="mt-1 h-5 w-5 text-brand" />
        <div className="flex-1">
          <h2 className="text-lg font-semibold">AI credits</h2>
          <p className="text-sm text-text-muted">
            One credit is one question to My Buddy or one workflow it drafts. Your package includes{' '}
            {num(c.included)} a month; they start again on {day(c.resets_on)}.
          </p>
        </div>
        <p className="text-right">
          <span className="block text-2xl font-bold">{num(c.left ?? 0)}</span>
          <span className="text-xs text-text-muted">left</span>
        </p>
      </div>
      <div
        role="progressbar"
        aria-label="This month’s credits used"
        aria-valuenow={pct}
        aria-valuemin={0}
        aria-valuemax={100}
        className="h-2 overflow-hidden rounded-full bg-border"
      >
        <div className="h-full bg-brand" style={{ width: `${pct}%` }} />
      </div>
      <p className="text-sm">
        This month: {num(c.used)} of {num(c.included)} used ({num(monthLeft)} left)
        {c.bought > 0 ? ` · ${num(c.bought)} bought credits left (they don’t expire)` : ''}.
      </p>
      {c.left === 0 ? (
        <FormMessage message="You’ve used all your AI credits, so My Buddy is resting. Everything else works as normal." />
      ) : null}
      {done ? <FormMessage tone="success" message={done} /> : null}
      <FormMessage message={form.message} />
      {c.can_buy ? (
        <div className="flex flex-wrap gap-2">
          {c.packs.map((p) => (
            <Button
              key={p.credits}
              variant="secondary"
              loading={form.busy}
              onClick={() => void buy(p.credits)}
            >
              Buy {num(p.credits)} for {rand(p.total_minor)}
            </Button>
          ))}
        </div>
      ) : (
        <p className="text-sm text-text-muted">Your owner can buy more when they run out.</p>
      )}
    </section>
  );
}

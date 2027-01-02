import { useState } from 'react';
import { Link } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  ArrowRight,
  CheckCircle2,
  Circle,
  Lock,
  MessageCircle,
  PartyPopper,
  Rocket,
  ShieldCheck,
} from 'lucide-react';
import { Button, Card } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

export interface GoLiveCheck {
  key: string;
  label: string;
  done: boolean;
  fix: string;
  link: string;
}

export interface GoLiveList {
  stage: 'setup' | 'ready' | 'live';
  safeguards: boolean;
  ready: number;
  total: number;
  companies: { id: string; name: string; done: number; total: number; checks: GoLiveCheck[] }[];
}

/**
 * Settings → Go live (Sprint 49A, ADR-0141): one place that shows, company by company,
 * what's ready for real work, with a link to finish each thing, and the owner's
 * "We're live". Only the hosting safeguards must be confirmed; the rest is advice.
 */
export function GoLivePage() {
  const me = useMe();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [confirming, setConfirming] = useState(false);
  const list = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['go-live'],
    queryFn: () => getJson<{ data: GoLiveList }>('setup/go-live'),
  });
  const d = list.data?.data;
  const help = me.data?.help?.whatsapp;

  async function goLive() {
    const ok = await form.run(async () => {
      await sendJson('POST', 'setup/go-live');
      return true;
    });
    if (ok) {
      setConfirming(false);
      await queryClient.invalidateQueries();
    }
  }

  if (list.error) {
    return (
      <div className="mx-auto max-w-3xl p-4">
        <p className="flex items-center gap-2 text-text-muted">
          <Lock aria-hidden className="h-4 w-4" /> Only the group’s owner or admins can take the
          workspace live.
        </p>
      </div>
    );
  }
  if (!d)
    return (
      <div
        role="status"
        aria-label="Loading"
        className="mx-auto h-64 max-w-3xl animate-pulse rounded-xl bg-border/40"
      />
    );

  const percent = d.total > 0 ? Math.round((d.ready / d.total) * 100) : 0;
  const open = d.companies.flatMap((c) =>
    c.checks.filter((x) => !x.done).map((x) => `${c.name}: ${x.label}`),
  );

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4 p-4">
      <header className="flex flex-wrap items-center gap-4">
        <div
          role="img"
          aria-label={`${d.ready} of ${d.total} checks done`}
          className="grid h-20 w-20 shrink-0 place-items-center rounded-full"
          style={{
            background: `conic-gradient(var(--uwh-color-brand, #0f766e) ${percent * 3.6}deg, rgb(226 232 240) 0deg)`,
          }}
        >
          <span className="grid h-16 w-16 place-items-center rounded-full bg-surface text-lg font-bold">
            {percent}%
          </span>
        </div>
        <div className="flex flex-1 flex-col gap-1">
          <h1 className="flex items-center gap-2 text-2xl font-semibold">
            <Rocket aria-hidden className="h-6 w-6 text-brand" />
            {d.stage === 'live' ? 'You’re live' : 'Go live'}
          </h1>
          <p className="text-text-muted">
            {d.stage === 'live'
              ? 'Real work runs here now. Keep measuring each week so you can see what changed.'
              : `${d.ready} of ${d.total} things ready across your companies.`}
          </p>
        </div>
      </header>

      <div
        role="status"
        className={`flex items-start gap-3 rounded-lg border p-4 text-sm ${
          d.safeguards
            ? 'border-emerald-300 bg-emerald-50 text-emerald-950 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100'
            : 'border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100'
        }`}
      >
        {d.safeguards ? (
          <ShieldCheck aria-hidden className="mt-0.5 h-5 w-5 shrink-0" />
        ) : (
          <Lock aria-hidden className="mt-0.5 h-5 w-5 shrink-0" />
        )}
        <p>
          {d.safeguards
            ? 'Hosting safeguards confirmed: your workspace can hold real information.'
            : 'We’re confirming the hosting safeguards for your workspace (privacy law, POPIA). You can finish everything else meanwhile; we’ll tell you when it’s done.'}
        </p>
      </div>

      <div className="grid gap-4 md:grid-cols-2">
        {d.companies.map((c) => (
          <Card key={c.id} title={c.name}>
            <div className="flex flex-col gap-3 text-sm">
              <div className="flex items-center gap-2">
                <div
                  role="progressbar"
                  aria-label={`${c.name}: ${c.done} of ${c.total} ready`}
                  aria-valuenow={c.done}
                  aria-valuemin={0}
                  aria-valuemax={c.total}
                  className="h-2 flex-1 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"
                >
                  <div
                    className="h-full rounded-full bg-emerald-500"
                    style={{ width: `${(c.done / c.total) * 100}%` }}
                  />
                </div>
                <span className="text-xs text-text-muted">
                  {c.done} of {c.total}
                </span>
              </div>
              <ul className="flex flex-col gap-2">
                {c.checks.map((x) => (
                  <li key={x.key} className="flex items-start gap-2">
                    {x.done ? (
                      <CheckCircle2
                        aria-hidden
                        className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600"
                      />
                    ) : (
                      <Circle aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-text-muted" />
                    )}
                    <span className="flex-1">
                      <span className={x.done ? '' : 'font-medium'}>{x.label}</span>
                      <span className="sr-only">: {x.done ? 'done' : 'not yet'}</span>
                      {!x.done ? (
                        <span className="block text-xs text-text-muted">{x.fix}</span>
                      ) : null}
                    </span>
                    {!x.done ? (
                      <Link
                        to={x.link}
                        className="flex shrink-0 items-center gap-1 text-xs font-semibold text-brand"
                        aria-label={`${x.label} in ${c.name}`}
                      >
                        Do it <ArrowRight aria-hidden className="h-3.5 w-3.5" />
                      </Link>
                    ) : null}
                  </li>
                ))}
              </ul>
            </div>
          </Card>
        ))}
      </div>

      {d.stage === 'live' ? (
        <Card title="Help while you settle in">
          <div className="flex flex-col gap-2 text-sm">
            <p className="flex items-center gap-2">
              <PartyPopper aria-hidden className="h-4 w-4 text-brand" /> Each company’s numbers were
              measured today, for your pilot results.
            </p>
            {help ? (
              <a
                className="flex items-center gap-2 font-semibold text-brand"
                href={`https://wa.me/${help.number.replace('+', '')}?text=${encodeURIComponent(`Hi, it's ${me.data?.workspace?.name ?? 'us'}: `)}`}
                target="_blank"
                rel="noreferrer"
              >
                <MessageCircle aria-hidden className="h-4 w-4" /> WhatsApp us · {help.hours}
              </a>
            ) : null}
          </div>
        </Card>
      ) : (
        <div className="flex flex-col gap-2">
          {confirming ? (
            <div
              role="alertdialog"
              aria-label="Go live now"
              className="flex flex-col gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-950 dark:bg-amber-950/40 dark:text-amber-100"
            >
              <p className="font-semibold">Still open:</p>
              <ul className="list-disc pl-5">
                {open.slice(0, 8).map((o) => (
                  <li key={o}>{o}</li>
                ))}
              </ul>
              <p>You can finish these after going live.</p>
              <div className="flex gap-2">
                <Button loading={form.busy} onClick={() => void goLive()}>
                  Go live anyway
                </Button>
                <Button variant="secondary" onClick={() => setConfirming(false)}>
                  Not yet
                </Button>
              </div>
            </div>
          ) : (
            <Button
              className="self-start"
              disabled={!d.safeguards}
              loading={form.busy}
              onClick={() => (open.length > 0 ? setConfirming(true) : void goLive())}
            >
              <Rocket aria-hidden className="h-4 w-4" /> We’re live
            </Button>
          )}
          <FormMessage message={form.message} />
        </div>
      )}
    </div>
  );
}

/** A slim card on Home for owners until the workspace is live (Sprint 49A). */
export function GoLiveBanner() {
  const me = useMe();
  const p = me.data?.permissions;
  const show = Boolean(
    (p?.owner || p?.group.includes('setup.company.run')) &&
    me.data?.workspace?.stage &&
    me.data.workspace.stage !== 'live',
  );
  const list = useQuery({
    throwOnError: false, // a small extra: it stays hidden if this fails
    queryKey: ['go-live'],
    queryFn: () => getJson<{ data: GoLiveList }>('setup/go-live'),
    enabled: show,
  });
  const d = list.data?.data;
  if (!show || !d) return null;
  return (
    <Link
      to="/settings/go-live"
      className="flex items-center gap-3 rounded-xl border border-brand/30 bg-brand/5 p-4 text-sm hover:bg-brand/10"
    >
      <Rocket aria-hidden className="h-6 w-6 text-brand" />
      <span className="flex-1">
        <span className="block font-semibold">Getting ready to go live</span>
        <span className="text-text-muted">
          {d.ready} of {d.total} things ready
          {d.safeguards ? '' : ' · hosting safeguards being confirmed'}
        </span>
      </span>
      <span className="flex items-center gap-1 font-semibold text-brand">
        Continue <ArrowRight aria-hidden className="h-4 w-4" />
      </span>
    </Link>
  );
}

import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Check, Circle, MessageCircle, Wrench } from 'lucide-react';
import { Button, Field } from '../../components/ui';
import { rand } from '../../lib/costing';
import { useSubmit } from '../../lib/forms';
import { repairStatus, useRepair, useUnits, type Repair, type ShareLink } from '../../lib/property';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

/**
 * A work order's repair (Sprint 28A): pick the unit (suggested from the
 * tenant's cell number), send it to a contractor on WhatsApp, and watch it go
 * quote → owner approval (over the limit) → fixed with a photo. No calls.
 */
export function JobRepair({ job }: { job: { id: string } }) {
  const repair = useRepair(job.id);
  const [asking, setAsking] = useState(false);
  const [share, setShare] = useState<ShareLink | null>(null);
  const data = repair.data;
  if (!data) return null;
  const r = data.repair;
  if (!r && !data.can_manage) return null;
  return (
    <section
      aria-label="Repair"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="flex flex-wrap items-center gap-2">
        <Wrench aria-hidden className="h-5 w-5 text-brand" />
        <h2 className="flex-1 font-semibold">Repair</h2>
        {r ? (
          <span
            className={`rounded-full px-2 py-0.5 text-xs font-semibold ${repairStatus[r.status].tone}`}
          >
            {repairStatus[r.status].label}
          </span>
        ) : null}
      </div>
      {share ? (
        <ShareBox share={share} who="the contractor" onClose={() => setShare(null)} />
      ) : null}
      {asking || !r ? (
        <AskContractor
          jobId={job.id}
          repair={r}
          suggested={data.suggested_unit}
          onDone={(s) => {
            setShare(s);
            setAsking(false);
          }}
          onCancel={r ? () => setAsking(false) : undefined}
        />
      ) : (
        <RepairSteps
          repair={r}
          canManage={data.can_manage}
          onAgain={() => setAsking(true)}
          onShare={setShare}
        />
      )}
    </section>
  );
}

function ShareBox({ share, who, onClose }: { share: ShareLink; who: string; onClose: () => void }) {
  return (
    <div className="flex flex-col gap-2 rounded-lg bg-emerald-50 p-3 text-emerald-950">
      <p className="text-sm">
        Ready to send to {who}. They answer from the link: no app, no account.
      </p>
      <div className="flex flex-wrap gap-2">
        <a
          href={share.whatsapp}
          target="_blank"
          rel="noreferrer"
          className="inline-flex min-h-11 items-center gap-2 rounded-md bg-emerald-600 px-4 text-sm font-semibold text-white"
        >
          <MessageCircle aria-hidden className="h-4 w-4" /> Send on WhatsApp
        </a>
        <Button variant="ghost" onClick={() => void navigator.clipboard?.writeText(share.message)}>
          Copy the message
        </Button>
        <Button variant="ghost" onClick={onClose}>
          Done
        </Button>
      </div>
    </div>
  );
}

function AskContractor({
  jobId,
  repair,
  suggested,
  onDone,
  onCancel,
}: {
  jobId: string;
  repair: Repair | null;
  suggested: { id: string; name: string; why: string } | null;
  onDone: (s: ShareLink) => void;
  onCancel: (() => void) | undefined;
}) {
  const units = useUnits('');
  const queryClient = useQueryClient();
  const { busy, fieldErrors, message, run } = useSubmit();
  const [unitId, setUnitId] = useState(repair?.unit?.id ?? suggested?.id ?? '');
  const [name, setName] = useState('');
  const [phone, setPhone] = useState('');
  async function send() {
    const r = await run(() =>
      sendJson<{ data: ShareLink }>('POST', `jobs/${jobId}/repair`, {
        unit_id: unitId,
        contractor_name: name,
        contractor_phone: phone || null,
      }),
    );
    if (r) {
      await queryClient.invalidateQueries({ queryKey: ['property'] });
      onDone(r.data);
    }
  }
  return (
    <form
      aria-label="Send to a contractor"
      onSubmit={(e) => {
        e.preventDefault();
        void send();
      }}
      className="flex flex-col gap-3"
    >
      <label className="flex flex-col gap-1.5 text-sm font-semibold">
        Unit
        <select
          value={unitId}
          onChange={(e) => setUnitId(e.target.value)}
          className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
        >
          <option value="">Choose the unit</option>
          {(units.data?.units ?? []).map((u) => (
            <option key={u.id} value={u.id}>
              {u.name}
              {u.lease ? ` · ${u.lease.tenant_name}` : ''}
            </option>
          ))}
        </select>
        {suggested && unitId === suggested.id ? (
          <span className="text-xs font-normal text-text-muted">Found from {suggested.why}.</span>
        ) : null}
        {fieldErrors.unit_id ? (
          <span role="alert" className="text-xs text-danger">
            {fieldErrors.unit_id}
          </span>
        ) : null}
      </label>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field
          label="Contractor"
          value={name}
          onChange={(e) => setName(e.target.value)}
          error={fieldErrors.contractor_name}
          required
        />
        <Field
          label="Contractor’s cell"
          value={phone}
          onChange={(e) => setPhone(e.target.value)}
          inputMode="tel"
          error={fieldErrors.phone}
        />
      </div>
      <FormMessage message={message} />
      <div className="flex gap-2">
        <Button type="submit" loading={busy} disabled={!unitId}>
          Ask for a quote
        </Button>
        {onCancel ? (
          <Button type="button" variant="ghost" onClick={onCancel}>
            Cancel
          </Button>
        ) : null}
      </div>
    </form>
  );
}

function RepairSteps({
  repair: r,
  canManage,
  onAgain,
  onShare,
}: {
  repair: Repair;
  canManage: boolean;
  onAgain: () => void;
  onShare: (s: ShareLink) => void;
}) {
  const queryClient = useQueryClient();
  const [busy, setBusy] = useState(false);
  async function act(path: string, share: boolean) {
    setBusy(true);
    try {
      const res = await sendJson<{ data: ShareLink }>('POST', path);
      if (share) onShare(res.data);
      await queryClient.invalidateQueries({ queryKey: ['property'] });
      await queryClient.invalidateQueries({ queryKey: ['job'] });
    } finally {
      setBusy(false);
    }
  }
  const order = ['asked', 'quoted', 'waiting_owner', 'approved', 'fixed'];
  const at = r.status === 'declined' ? 2 : order.indexOf(r.status);
  const steps: { label: string; detail?: string | undefined; done: boolean }[] = [
    { label: `Sent to ${r.contractor_name ?? 'the contractor'}`, detail: r.unit?.name, done: true },
    {
      label: r.quote_minor ? `Quoted ${rand(r.quote_minor)}` : 'Waiting for the quote',
      detail: r.quote_note ?? undefined,
      done: r.quote_minor !== null,
    },
    {
      label:
        r.status === 'declined'
          ? `Declined by ${r.decided_by ?? 'the owner'}`
          : r.approved_by === 'limit'
            ? `Approved: within your ${rand(r.unit?.limit_minor ?? 0)} limit`
            : r.approved_by === 'owner'
              ? `Approved by the owner (${r.decided_by})`
              : r.approved_by === 'manager'
                ? `Approved by ${r.decided_by}`
                : r.status === 'waiting_owner'
                  ? `Waiting for ${r.unit?.owner_name ?? 'the owner'}: over your ${rand(r.unit?.limit_minor ?? 0)} limit`
                  : 'Approval',
      detail:
        r.decision_note ??
        (r.status === 'waiting_owner' && r.unit?.owner_email
          ? `Emailed to ${r.unit.owner_email}`
          : undefined),
      done: at >= 3 || r.status === 'declined',
    },
    {
      label: r.fixed_at ? 'Fixed' : 'Being fixed',
      detail: r.fixed_note ?? undefined,
      done: r.status === 'fixed',
    },
  ];
  return (
    <div className="flex flex-col gap-3">
      <ol className="flex flex-col gap-2">
        {steps.map((s) => (
          <li key={s.label} className="flex gap-2 text-sm">
            {s.done ? (
              <Check aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
            ) : (
              <Circle aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-text-muted" />
            )}
            <span>
              <span className={s.done ? 'font-medium' : 'text-text-muted'}>{s.label}</span>
              {s.detail ? <span className="block text-xs text-text-muted">{s.detail}</span> : null}
            </span>
          </li>
        ))}
      </ol>
      {r.quote_photos.length || r.fixed_photos.length ? (
        <div className="flex gap-2 overflow-x-auto">
          {r.quote_photos.map((p, i) => (
            <img key={p} src={p} alt={`Before ${i + 1}`} className="h-24 rounded-lg object-cover" />
          ))}
          {r.fixed_photos.map((p, i) => (
            <img
              key={p}
              src={p}
              alt={`After ${i + 1}`}
              className="h-24 rounded-lg border-2 border-emerald-500 object-cover"
            />
          ))}
        </div>
      ) : null}
      {canManage ? (
        <div className="flex flex-wrap gap-2">
          {r.status === 'waiting_owner' ? (
            <>
              <Button
                loading={busy}
                onClick={() => void act(`property/repairs/${r.id}/owner-link`, true)}
              >
                <MessageCircle aria-hidden className="h-4 w-4" /> Send to the owner on WhatsApp
              </Button>
              <Button
                variant="secondary"
                loading={busy}
                onClick={() => void act(`property/repairs/${r.id}/approve`, false)}
              >
                The owner said yes another way
              </Button>
            </>
          ) : null}
          {r.status !== 'fixed' ? (
            <Button variant="ghost" onClick={onAgain}>
              {r.status === 'declined' ? 'Ask another contractor' : 'Change the contractor'}
            </Button>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

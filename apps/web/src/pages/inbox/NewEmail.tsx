import { useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { X } from 'lucide-react';
import { Button, Field } from '../../components/ui';
import { field, useSubmit } from '../../lib/forms';
import type { Mailbox } from '../../lib/inbox';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { useKeepTyping } from '../../lib/useKeepTyping';

/**
 * A new email from the Inbox (Sprint 57D). It goes out like a reply: through the platform's
 * sender with the company's name, answers come back to the chosen address.
 */
export function NewEmail({ mailboxes, onClose }: { mailboxes: Mailbox[]; onClose: () => void }) {
  const keep = useKeepTyping(onClose); // a stray tap outside doesn't lose typing
  const form = useSubmit();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const usable = mailboxes.filter((m) => m.kind !== 'whatsapp' && m.status === 'active');
  const [from, setFrom] = useState(usable[0]?.id ?? '');

  async function send(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const made = await form.run(() =>
      sendJson<{ data: { id: string } }>('POST', 'inbox/conversations', {
        mailbox_id: from,
        to: field(data, 'to'),
        subject: field(data, 'subject'),
        body: field(data, 'body'),
      }),
    );
    if (made) {
      await queryClient.invalidateQueries({ queryKey: ['inbox'] });
      onClose();
      const id = made.data.id;
      if (id) navigate(`/inbox/${id}`);
    }
  }

  return (
    <div className="fixed inset-0 z-40 flex justify-end">
      <button
        type="button"
        aria-label="Close"
        tabIndex={-1}
        onClick={keep.closeUnlessTyped}
        className="absolute inset-0 bg-slate-900/30"
      />
      <form
        role="dialog"
        {...keep.watch}
        aria-modal="true"
        aria-labelledby="new-email-title"
        noValidate
        onSubmit={(e) => void send(e)}
        className="relative flex h-full w-full max-w-md flex-col gap-3 overflow-y-auto bg-surface p-5 shadow-2xl"
      >
        <div className="flex items-center justify-between">
          <h2 id="new-email-title" className="text-lg font-bold">
            New email
          </h2>
          <button
            type="button"
            aria-label="Close new email"
            onClick={onClose}
            className="rounded p-1 hover:bg-background"
          >
            <X aria-hidden className="h-5 w-5" />
          </button>
        </div>
        {usable.length === 0 ? (
          <p className="text-sm text-text-muted">
            There’s no email address to send from yet. An owner adds one in Settings → Inbox
            settings.
          </p>
        ) : (
          <>
            <label className="flex flex-col gap-1.5 text-sm font-semibold">
              From
              <select
                value={from}
                onChange={(e) => setFrom(e.target.value)}
                className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
              >
                {usable.map((m) => (
                  <option key={m.id} value={m.id}>
                    {m.name} ({m.public_address ?? m.address})
                  </option>
                ))}
              </select>
              <span className="text-xs font-normal text-text-muted">
                Answers come back to this address, into this inbox.
              </span>
            </label>
            <Field
              label="To"
              name="to"
              type="email"
              required
              placeholder="client@example.co.za"
              error={form.fieldErrors.to}
            />
            <Field label="Subject" name="subject" required error={form.fieldErrors.subject} />
            <label className="flex flex-col gap-1.5 text-sm font-semibold">
              Message
              <textarea
                name="body"
                required
                rows={7}
                className={`rounded-md border bg-surface p-3 font-normal ${form.fieldErrors.body ? 'border-danger' : 'border-border'}`}
              />
              {form.fieldErrors.body ? (
                <span role="alert" className="text-xs text-danger">
                  {form.fieldErrors.body}
                </span>
              ) : null}
            </label>
            <FormMessage message={form.message} />
            <div className="flex justify-end gap-2">
              <Button type="button" variant="secondary" onClick={onClose}>
                Cancel
              </Button>
              <Button type="submit" loading={form.busy}>
                Send
              </Button>
            </div>
          </>
        )}
      </form>
    </div>
  );
}

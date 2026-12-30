import { useState, type FormEvent } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { MessageSquareQuote, Pencil, Trash2 } from 'lucide-react';
import { Button, Card, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { field, useSubmit } from '../../lib/forms';
import { FormMessage } from '../auth/AuthLayout';
import { useSavedReplies, type SavedReply } from './SavedReplies';
import { confirmAction } from '../../lib/confirm';

/** Keep the company's saved replies: answers people insert with "/". */
export function SavedRepliesCard({ companyId }: { companyId: string | null }) {
  const replies = useSavedReplies();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [editing, setEditing] = useState<SavedReply | 'new'>();
  const list = (replies.data ?? []).filter((r) => r.company_id === companyId);

  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const body = {
      shortcut: field(data, 'shortcut').toLowerCase(),
      title: field(data, 'title'),
      body: String(data.get('body') ?? ''),
    };
    const ok = await form.run(async () =>
      editing && editing !== 'new'
        ? unwrap(
            await api.PATCH('/inbox/saved-replies/{reply}', {
              params: { path: { reply: editing.id } },
              body: body as never,
            }),
          )
        : unwrap(
            await api.POST('/inbox/saved-replies', {
              body: { ...body, company_id: companyId } as never,
            }),
          ),
    );
    if (ok) {
      setEditing(undefined);
      await queryClient.invalidateQueries({ queryKey: ['saved-replies'] });
    }
  }

  async function remove(r: SavedReply) {
    if (!(await confirmAction(`Remove the saved reply “${r.title}”?`))) return;
    await form.run(async () =>
      unwrap(
        await api.DELETE('/inbox/saved-replies/{reply}', { params: { path: { reply: r.id } } }),
      ),
    );
    await queryClient.invalidateQueries({ queryKey: ['saved-replies'] });
  }

  const current = editing && editing !== 'new' ? editing : undefined;

  return (
    <Card title="Saved replies">
      <div className="flex flex-col gap-3">
        <p className="text-sm text-text-muted">
          Answers you send often. While replying, type <kbd className="rounded border px-1">/</kbd>{' '}
          and part of the name. <code>{'{first_name}'}</code>, <code>{'{my_name}'}</code> and{' '}
          <code>{'{company}'}</code> are filled in.
        </p>
        <FormMessage message={form.message} />
        <ul className="grid gap-2 sm:grid-cols-2">
          {list.map((r) => (
            <li key={r.id} className="flex gap-3 rounded-lg border border-border p-3 text-sm">
              <MessageSquareQuote aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-brand" />
              <span className="min-w-0 flex-1">
                <span className="font-semibold">{r.title}</span>{' '}
                <span className="text-xs text-text-muted">/{r.shortcut}</span>
                <span className="line-clamp-2 block text-xs text-text-muted">{r.body}</span>
                <span className="text-[11px] text-text-muted">Used {r.times_used} times</span>
              </span>
              <span className="flex flex-col gap-1">
                <button
                  type="button"
                  aria-label={`Change ${r.title}`}
                  onClick={() => setEditing(r)}
                >
                  <Pencil aria-hidden className="h-4 w-4 text-text-muted" />
                </button>
                <button
                  type="button"
                  aria-label={`Remove ${r.title}`}
                  onClick={() => void remove(r)}
                >
                  <Trash2 aria-hidden className="h-4 w-4 text-text-muted" />
                </button>
              </span>
            </li>
          ))}
        </ul>
        {editing ? (
          <form
            key={current?.id ?? 'new'}
            onSubmit={(e) => void save(e)}
            className="flex flex-col gap-3 rounded-lg border border-border p-3"
          >
            <div className="grid gap-3 sm:grid-cols-[1fr_12rem]">
              <Field
                name="title"
                label="Name"
                defaultValue={current?.title}
                required
                error={form.fieldErrors.title}
              />
              <Field
                name="shortcut"
                label="Shortcut (after /)"
                defaultValue={current?.shortcut}
                placeholder="thanks"
                required
                error={form.fieldErrors.shortcut}
              />
            </div>
            <label className="flex flex-col gap-1.5 text-sm font-semibold">
              Reply
              <textarea
                name="body"
                rows={4}
                defaultValue={current?.body ?? 'Hi {first_name},\n\n'}
                className="rounded-md border border-border p-2 font-normal"
                required
              />
            </label>
            <div className="flex gap-2">
              <Button type="submit" loading={form.busy}>
                Save
              </Button>
              <Button type="button" variant="ghost" onClick={() => setEditing(undefined)}>
                Cancel
              </Button>
            </div>
          </form>
        ) : (
          <Button
            type="button"
            variant="secondary"
            className="self-start"
            onClick={() => setEditing('new')}
          >
            Add a saved reply
          </Button>
        )}
      </div>
    </Card>
  );
}

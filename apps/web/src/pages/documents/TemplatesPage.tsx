import { useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import type { DocumentTemplate } from '../../lib/documents';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { FormMessage } from '../auth/AuthLayout';

const starter = `# Service agreement

{{company.name}} will do the following for {{client.name}} on job {{job.reference}} ({{job.title}}):

- {{scope}}

**Price:** {{price}} (VAT included)

Date: {{date}}`;

/** Document templates: quotes, job cards, agreements, with {{fields}} filled in when used. */
export function TemplatesPage() {
  const me = useMe();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [editing, setEditing] = useState<DocumentTemplate | 'new' | null>(null);
  const templates = useQuery({
    queryKey: ['document-templates'],
    queryFn: async () => (await getJson<{ data: DocumentTemplate[] }>('document-templates')).data,
  });
  const companies = memberCompanies(me.data).filter((c) =>
    companiesWhere(me.data, 'documents.template.manage').includes(c.id),
  );

  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const body = { name: String(data.get('name')), body: String(data.get('body')) };
    const ok = await form.run(async () =>
      unwrap(
        editing === 'new'
          ? await api.POST('/document-templates', {
              body: { ...body, company_id: String(data.get('company_id') || '') || null } as never,
            })
          : await api.PUT('/document-templates/{template}', {
              params: { path: { template: (editing as DocumentTemplate).id } },
              body: body as never,
            }),
      ),
    );
    if (ok) {
      setEditing(null);
      await queryClient.invalidateQueries({ queryKey: ['document-templates'] });
    }
  }

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-2xl font-bold">Document templates</h1>
        {companies.length > 0 ? (
          <Button onClick={() => setEditing('new')}>New template</Button>
        ) : null}
      </div>
      {editing ? (
        <Card title={editing === 'new' ? 'New template' : `Edit ${editing.name}`}>
          <form onSubmit={(e) => void save(e)} className="flex flex-col gap-3">
            {editing === 'new' ? (
              <label className="flex flex-col gap-1 text-sm">
                For
                <select
                  name="company_id"
                  className="min-h-11 rounded-md border border-border bg-surface px-2"
                >
                  {companies.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.name}
                    </option>
                  ))}
                </select>
              </label>
            ) : null}
            <Field
              label="Name"
              name="name"
              required
              defaultValue={editing === 'new' ? 'Service agreement' : editing.name}
              error={form.fieldErrors.name}
            />
            <label htmlFor="body" className="text-sm font-semibold">
              Text
            </label>
            <textarea
              id="body"
              name="body"
              rows={14}
              required
              defaultValue={editing === 'new' ? starter : editing.body}
              className="rounded-md border border-border bg-surface p-2 font-mono text-sm"
            />
            <p className="text-xs text-text-muted">
              Use # for headings, **bold** and - for lists. Write {'{{field}}'} where details go:{' '}
              {'{{company.name}}'}, {'{{date}}'}, {'{{job.reference}}'} and {'{{job.title}}'} fill
              themselves in; anything else (like {'{{client.name}}'} or {'{{price}}'}) is asked for
              when someone uses the template.
            </p>
            <FormMessage message={form.message} />
            <div className="flex gap-2">
              <Button type="submit" loading={form.busy}>
                Save
              </Button>
              <Button type="button" variant="ghost" onClick={() => setEditing(null)}>
                Cancel
              </Button>
            </div>
          </form>
        </Card>
      ) : null}
      <ul className="flex flex-col gap-2">
        {templates.data?.map((t) => (
          <li
            key={t.id}
            className="flex items-center justify-between rounded-md border border-border bg-surface p-3 text-sm"
          >
            <span>
              <span className="font-semibold">{t.name}</span>{' '}
              <span className="text-text-muted">
                · asks for{' '}
                {t.fields
                  .filter(
                    (f) => !['company.name', 'date', 'job.reference', 'job.title'].includes(f),
                  )
                  .join(', ') || 'nothing'}
              </span>
            </span>
            {t.can_manage ? (
              <Button variant="ghost" onClick={() => setEditing(t)}>
                Edit
              </Button>
            ) : null}
          </li>
        ))}
      </ul>
    </div>
  );
}

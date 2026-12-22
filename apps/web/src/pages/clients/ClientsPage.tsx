import { useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, EmptyState } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useCompanies } from '../../lib/branding-context';
import { field, useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';

const input = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm font-normal';

export interface Client {
  id: string;
  name: string;
  emails: string[];
  phones: string[];
  home_company_id: string | null;
  company_ids: string[];
}

/** One client list for the whole group, so every company recognises a client. */
export function ClientsPage() {
  const companies = useCompanies();
  const [q, setQ] = useState('');
  const [editing, setEditing] = useState<Client | 'new' | null>(null);
  const list = useQuery({
    queryKey: ['clients', q],
    queryFn: () =>
      getJson<{ data: Client[]; can_manage: boolean }>(
        `clients${q.trim() ? `?q=${encodeURIComponent(q.trim())}` : ''}`,
      ),
  });
  const names = Object.fromEntries((companies.data?.data ?? []).map((c) => [c.id, c.name]));

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4">
      <div className="flex flex-wrap items-end justify-between gap-2">
        <div>
          <h1 className="text-2xl font-bold">Clients</h1>
          <p className="text-sm text-text-muted">
            Shared by all your companies. Requests from a known client go to the company that
            usually serves them.
          </p>
        </div>
        {list.data?.can_manage && editing === null ? (
          <Button onClick={() => setEditing('new')}>Add a client</Button>
        ) : null}
      </div>
      <input
        aria-label="Search clients"
        className={input}
        value={q}
        onChange={(e) => setQ(e.target.value)}
        placeholder="Search by name, email or cell number"
      />
      {editing === 'new' ? <ClientForm onDone={() => setEditing(null)} /> : null}
      {list.data?.data.length === 0 ? (
        <EmptyState
          title="No clients found"
          message="Clients are added here, or when a request is sorted with “remember as a client”."
        />
      ) : null}
      <ul className="flex flex-col gap-2">
        {list.data?.data.map((c) =>
          editing !== null && editing !== 'new' && editing.id === c.id ? (
            <li key={c.id}>
              <ClientForm client={c} onDone={() => setEditing(null)} />
            </li>
          ) : (
            <li
              key={c.id}
              className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-surface p-3 text-sm"
            >
              <span className="flex flex-col">
                <span className="font-semibold">{c.name}</span>
                <span className="text-text-muted">
                  {[...c.emails, ...c.phones].join(' · ') || 'No contact details'}
                </span>
                <span className="text-xs text-text-muted">
                  {c.home_company_id
                    ? `Usually ${names[c.home_company_id] ?? ''}`
                    : 'No usual company'}
                  {c.company_ids.filter((x) => x !== c.home_company_id).length
                    ? ` · also ${c.company_ids
                        .filter((x) => x !== c.home_company_id)
                        .map((x) => names[x])
                        .join(', ')}`
                    : ''}
                </span>
              </span>
              {list.data?.can_manage ? (
                <Button variant="ghost" onClick={() => setEditing(c)}>
                  Change
                </Button>
              ) : null}
            </li>
          ),
        )}
      </ul>
    </div>
  );
}

function ClientForm({ client, onDone }: { client?: Client; onDone: () => void }) {
  const companies = useCompanies();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [also, setAlso] = useState<string[]>(client?.company_ids ?? []);

  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const split = (name: string) =>
      field(data, name)
        .split(/[,;\n]/)
        .map((x) => x.trim())
        .filter(Boolean);
    const home = field(data, 'home_company_id') || null;
    const body = {
      name: field(data, 'name'),
      emails: split('emails'),
      phones: split('phones'),
      home_company_id: home,
      company_ids: also.filter((x) => x !== home),
    };
    const ok = await form.run(async () =>
      client
        ? unwrap(
            await api.PUT('/clients/{client}', {
              params: { path: { client: client.id } },
              body: body as never,
            }),
          )
        : unwrap(await api.POST('/clients', { body: body as never })),
    );
    if (ok) {
      void queryClient.invalidateQueries({ queryKey: ['clients'] });
      onDone();
    }
  }

  async function remove() {
    if (!client) return;
    const ok = await form.run(async () =>
      unwrap(await api.DELETE('/clients/{client}', { params: { path: { client: client.id } } })),
    );
    if (ok !== undefined) {
      void queryClient.invalidateQueries({ queryKey: ['clients'] });
      onDone();
    }
  }

  return (
    <Card title={client ? `Change ${client.name}` : 'New client'}>
      <form onSubmit={(e) => void save(e)} className="grid gap-3 sm:grid-cols-2" noValidate>
        <label className="flex flex-col gap-1 text-sm font-semibold sm:col-span-2">
          Name
          <input name="name" className={input} defaultValue={client?.name} required />
        </label>
        <label className="flex flex-col gap-1 text-sm font-semibold">
          Email addresses
          <input
            name="emails"
            className={input}
            defaultValue={client?.emails.join(', ')}
            placeholder="office@school.co.za"
          />
        </label>
        <label className="flex flex-col gap-1 text-sm font-semibold">
          Cell numbers
          <input
            name="phones"
            className={input}
            defaultValue={client?.phones.join(', ')}
            placeholder="082 123 4567"
          />
        </label>
        <label className="flex flex-col gap-1 text-sm font-semibold">
          Usually served by
          <select
            name="home_company_id"
            className={input}
            defaultValue={client?.home_company_id ?? ''}
          >
            <option value="">No usual company</option>
            {companies.data?.data.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </label>
        <fieldset className="flex flex-col gap-1 text-sm">
          <legend className="font-semibold">Also works with</legend>
          {companies.data?.data.map((c) => (
            <label key={c.id} className="flex items-center gap-2">
              <input
                type="checkbox"
                checked={also.includes(c.id)}
                onChange={(e) =>
                  setAlso(e.target.checked ? [...also, c.id] : also.filter((x) => x !== c.id))
                }
              />
              {c.name}
            </label>
          ))}
        </fieldset>
        <div className="sm:col-span-2">
          <FormMessage
            message={
              form.message ??
              form.fieldErrors.emails ??
              form.fieldErrors.phones ??
              form.fieldErrors.name ??
              form.fieldErrors.company_ids
            }
          />
        </div>
        <div className="flex gap-2 sm:col-span-2">
          <Button type="submit" loading={form.busy}>
            Save
          </Button>
          <Button type="button" variant="ghost" onClick={onDone}>
            Cancel
          </Button>
          {client ? (
            <Button type="button" variant="ghost" onClick={() => void remove()}>
              Remove client
            </Button>
          ) : null}
        </div>
        <p className="text-xs text-text-muted sm:col-span-2">
          Keep only what your companies need to recognise and contact the client.
        </p>
      </form>
    </Card>
  );
}

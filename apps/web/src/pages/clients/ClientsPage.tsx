import { useState, type FormEvent } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Contact as ContactIcon } from 'lucide-react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router';
import { Avatar, Button, Card, EmptyState, FieldError } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { confirmAction } from '../../lib/confirm';
import { useCompanies } from '../../lib/branding-context';
import { field, useSubmit } from '../../lib/forms';
import { emailListProblem, phoneListProblem, splitList } from '../../lib/validate';
import { getJson } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { Loading } from '../../components/PageState';

const input = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm font-normal';

export interface Client {
  id: string;
  name: string;
  emails: string[];
  phones: string[];
  home_company_id: string | null;
  company_ids: string[];
  archived_at?: string | null;
}

/** One client list for the whole group, so every company recognises a client. */
export function ClientsPage() {
  const companies = useCompanies();
  const [q, setQ] = useState('');
  const [editing, setEditing] = useState<Client | 'new' | null>(null);
  const [importing, setImporting] = useState(false);
  const [archived, setArchived] = useState(false);
  const queryClient = useQueryClient();
  const restore = useSubmit();
  const list = useQuery({
    queryKey: ['clients', q, archived],
    queryFn: () => {
      const params = new URLSearchParams();
      if (q.trim()) params.set('q', q.trim());
      if (archived) params.set('archived', '1');
      const query = params.toString();
      return getJson<{ data: Client[]; can_manage: boolean }>(`clients${query ? `?${query}` : ''}`);
    },
  });

  async function bringBack(c: Client) {
    const ok = await restore.run(() => sendJson('POST', `clients/${c.id}/restore`));
    if (ok !== undefined) void queryClient.invalidateQueries({ queryKey: ['clients'] });
  }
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
          <span className="flex gap-2">
            <Button variant="secondary" onClick={() => setImporting(!importing)}>
              Import from a spreadsheet
            </Button>
            <Button onClick={() => setEditing('new')}>Add a client</Button>
          </span>
        ) : null}
      </div>
      <ModuleKpis module="clients" />
      <input
        aria-label="Search clients"
        className={input}
        value={q}
        onChange={(e) => setQ(e.target.value)}
        placeholder="Search by name, email or cell number"
      />
      <label className="flex items-center gap-2 self-start text-sm">
        <input
          type="checkbox"
          checked={archived}
          onChange={(e) => {
            setArchived(e.target.checked);
            setEditing(null);
          }}
        />
        Show removed clients
      </label>
      <FormMessage message={restore.message} />
      {importing ? <ClientImport onDone={() => setImporting(false)} /> : null}
      {editing === 'new' ? <ClientForm onDone={() => setEditing(null)} /> : null}
      {list.isLoading ? <Loading /> : null}
      {list.data?.data.length === 0 ? (
        <EmptyState
          icon={ContactIcon}
          title={archived ? 'No removed clients' : 'No clients found'}
          message={
            archived
              ? 'Clients you remove are kept here with their history, so you can bring them back.'
              : 'Clients are added here, or when a request is sorted with “remember as a client”.'
          }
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
              <Link
                to={`/clients/${c.id}`}
                className="flex min-w-0 flex-1 items-center gap-3 hover:underline"
              >
                <Avatar name={c.name} />
                <span className="flex min-w-0 flex-col">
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
              </Link>
              {list.data?.can_manage && c.archived_at ? (
                <Button variant="ghost" loading={restore.busy} onClick={() => void bringBack(c)}>
                  Bring back
                </Button>
              ) : list.data?.can_manage ? (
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
    const split = (name: string) => splitList(field(data, name));
    const name = field(data, 'name');
    if (
      !form.check({
        name: !name ? 'Fill in the client’s name.' : name.length < 2 && 'Use at least 2 letters.',
        emails: emailListProblem(field(data, 'emails')),
        phones: phoneListProblem(field(data, 'phones')),
      })
    )
      return;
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
    const sure = await confirmAction(
      `Remove ${client.name}? Their jobs, quotes, invoices and history stay. You can bring them back from “Show removed clients”.`,
    );
    if (!sure) return;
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
          <input
            name="name"
            className={input}
            defaultValue={client?.name}
            required
            aria-invalid={form.fieldErrors.name ? true : undefined}
          />
          <FieldError message={form.fieldErrors.name} />
        </label>
        <label className="flex flex-col gap-1 text-sm font-semibold">
          Email addresses
          <input
            name="emails"
            className={input}
            defaultValue={client?.emails.join(', ')}
            placeholder="office@school.co.za"
            inputMode="email"
            aria-invalid={form.fieldErrors.emails ? true : undefined}
          />
          <FieldError
            message={form.fieldErrors.emails}
            hint="Separate more than one with a comma."
          />
        </label>
        <label className="flex flex-col gap-1 text-sm font-semibold">
          Cell numbers
          <input
            name="phones"
            className={input}
            defaultValue={client?.phones.join(', ')}
            placeholder="082 123 4567"
            inputMode="tel"
            aria-invalid={form.fieldErrors.phones ? true : undefined}
          />
          <FieldError
            message={form.fieldErrors.phones}
            hint="Separate more than one with a comma."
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
          <FormMessage message={form.message ?? form.fieldErrors.company_ids} />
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

interface ImportResult {
  rows: {
    row: number;
    name: string;
    contact: string;
    company: string | null;
    status: 'new' | 'existing' | 'error';
    message: string;
  }[];
  new: number;
  added_to_company: number;
  errors: number;
  saved: boolean;
}

/** Bring clients over from a spreadsheet: check first, then add the good rows. */
function ClientImport({ onDone }: { onDone: () => void }) {
  const companies = useCompanies();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [file, setFile] = useState<File | null>(null);
  const [company, setCompany] = useState('');
  const [result, setResult] = useState<ImportResult | null>(null);

  async function run(save: boolean) {
    if (!file) return;
    const body = new FormData();
    body.append('file', file);
    if (company) body.append('company_id', company);
    if (save) body.append('save', '1');
    const r = await form.run(async () =>
      unwrap(
        await api.POST('/clients/import', {
          body: body as never,
          bodySerializer: (b: unknown) => b as FormData,
        } as never),
      ),
    );
    if (r) {
      const data = (r as unknown as { data: ImportResult }).data;
      setResult(data);
      if (data.saved) void queryClient.invalidateQueries({ queryKey: ['clients'] });
    }
  }

  return (
    <Card title="Import clients from a spreadsheet">
      <div className="flex flex-col gap-3 text-sm">
        <p className="text-text-muted">
          Save your spreadsheet as CSV. The first row needs headings: <strong>Name</strong>, and{' '}
          <strong>Email</strong> or <strong>Phone</strong> (or Cell). A <strong>Company</strong>{' '}
          column is optional. We check every row before anything is added.
        </p>
        <div className="flex flex-wrap items-center gap-2">
          <input
            aria-label="Spreadsheet (CSV)"
            type="file"
            accept=".csv,text/csv"
            onChange={(e) => {
              setFile(e.target.files?.[0] ?? null);
              setResult(null);
            }}
          />
          <select
            aria-label="Usual company"
            className={input}
            value={company}
            onChange={(e) => setCompany(e.target.value)}
          >
            <option value="">No usual company (unless the file says)</option>
            {companies.data?.data.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
          <Button
            variant="secondary"
            disabled={!file}
            loading={form.busy && !result}
            onClick={() => void run(false)}
          >
            Check it
          </Button>
        </div>
        <FormMessage
          message={form.message ?? form.fieldErrors.file ?? form.fieldErrors.company_id}
        />
        {result ? (
          <>
            <p role="status">
              {result.saved ? 'Done: ' : ''}
              {result.new} new, {result.added_to_company} already known
              {result.errors ? `, ${result.errors} need fixing` : ''}.
            </p>
            <div className="max-h-72 overflow-auto rounded-md border border-border">
              <table className="w-full text-left text-xs">
                <thead className="bg-slate-50">
                  <tr>
                    <th className="p-2">Row</th>
                    <th className="p-2">Name</th>
                    <th className="p-2">Contact</th>
                    <th className="p-2">What happens</th>
                  </tr>
                </thead>
                <tbody>
                  {result.rows.map((r) => (
                    <tr key={r.row} className="border-t border-border">
                      <td className="p-2">{r.row}</td>
                      <td className="p-2">{r.name}</td>
                      <td className="p-2">{r.contact}</td>
                      <td className={`p-2 ${r.status === 'error' ? 'text-danger' : ''}`}>
                        {r.message}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <div className="flex gap-2">
              {!result.saved && result.new + result.added_to_company > 0 ? (
                <Button loading={form.busy} onClick={() => void run(true)}>
                  Add {result.new + result.added_to_company}{' '}
                  {result.new + result.added_to_company === 1 ? 'client' : 'clients'}
                </Button>
              ) : null}
              <Button variant="ghost" onClick={onDone}>
                {result.saved ? 'Close' : 'Cancel'}
              </Button>
            </div>
          </>
        ) : null}
      </div>
    </Card>
  );
}

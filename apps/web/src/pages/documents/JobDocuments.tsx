import { useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import {
  automaticFields,
  statusLabel,
  type DocumentSummary,
  type DocumentTemplate,
} from '../../lib/documents';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';

/** Documents on a job: make from a template or upload, send for signing, download. */
export function JobDocuments({
  jobId,
  companyId,
  canManage,
}: {
  jobId: string;
  companyId: string;
  canManage: boolean;
}) {
  const queryClient = useQueryClient();
  const [making, setMaking] = useState(false);
  const [sending, setSending] = useState<string | null>(null);
  const key = ['documents', jobId];
  const docs = useQuery({
    queryKey: key,
    queryFn: async () =>
      (await getJson<{ data: DocumentSummary[] }>(`documents?job_id=${jobId}`)).data,
  });
  const refresh = () => void queryClient.invalidateQueries({ queryKey: key });

  async function open(id: string, which: 'original' | 'signed' | 'certificate') {
    const { url } = await getJson<{ url: string }>(`documents/${id}/link?which=${which}`);
    window.location.assign(url);
  }

  return (
    <Card title="Documents">
      <div className="flex flex-col gap-3 text-sm">
        {docs.data?.length === 0 ? (
          <p className="text-text-muted">
            No documents yet. Make a quote or agreement from a template, or upload a PDF to sign.
          </p>
        ) : null}
        <ul className="flex flex-col gap-2">
          {docs.data?.map((d) => (
            <li key={d.id} className="flex flex-col gap-1 rounded-md border border-border p-2">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="font-semibold">{d.title}</span>
                <span
                  className={
                    d.status === 'signed'
                      ? 'text-success'
                      : d.status === 'declined'
                        ? 'text-danger'
                        : 'text-text-muted'
                  }
                >
                  {statusLabel[d.status]}
                </span>
              </div>
              {d.signers.length > 0 ? (
                <p className="text-xs text-text-muted">
                  {d.signers
                    .map(
                      (s) =>
                        `${s.name}: ${s.status === 'signed' ? 'signed' : s.status === 'declined' ? `declined${s.decline_reason ? ` (${s.decline_reason})` : ''}` : s.status === 'viewed' ? 'opened it' : 'not opened yet'}`,
                    )
                    .join(' · ')}
                </p>
              ) : null}
              <div className="flex flex-wrap gap-2">
                <button className="text-xs underline" onClick={() => void open(d.id, 'original')}>
                  Open
                </button>
                {d.status === 'signed' ? (
                  <>
                    <button className="text-xs underline" onClick={() => void open(d.id, 'signed')}>
                      Signed copy
                    </button>
                    <button
                      className="text-xs underline"
                      onClick={() => void open(d.id, 'certificate')}
                    >
                      Certificate
                    </button>
                  </>
                ) : null}
                {d.can.manage && d.status === 'draft' ? (
                  <button
                    className="text-xs font-semibold underline"
                    onClick={() => setSending(d.id)}
                  >
                    Send for signing
                  </button>
                ) : null}
                {d.can.manage && (d.status === 'draft' || d.status === 'out_for_signature') ? (
                  <button
                    className="text-xs underline"
                    onClick={async () => {
                      await api.POST('/documents/{document}/void', {
                        params: { path: { document: d.id } },
                      });
                      refresh();
                    }}
                  >
                    Cancel
                  </button>
                ) : null}
              </div>
              {sending === d.id ? (
                <SendForm
                  documentId={d.id}
                  onSent={() => {
                    setSending(null);
                    refresh();
                  }}
                />
              ) : null}
            </li>
          ))}
        </ul>
        {canManage ? (
          making ? (
            <MakeForm
              jobId={jobId}
              companyId={companyId}
              onMade={() => {
                setMaking(false);
                refresh();
              }}
            />
          ) : (
            <Button variant="secondary" onClick={() => setMaking(true)}>
              Add a document
            </Button>
          )
        ) : null}
      </div>
    </Card>
  );
}

function MakeForm({
  jobId,
  companyId,
  onMade,
}: {
  jobId: string;
  companyId: string;
  onMade: () => void;
}) {
  const form = useSubmit();
  const [templateId, setTemplateId] = useState('');
  const [values, setValues] = useState<Record<string, string>>({});
  const templates = useQuery({
    queryKey: ['document-templates', companyId],
    queryFn: async () =>
      (await getJson<{ data: DocumentTemplate[] }>(`document-templates?company_id=${companyId}`))
        .data,
  });
  const template = templates.data?.find((t) => t.id === templateId);
  const toFill = template?.fields.filter((f) => !automaticFields.includes(f)) ?? [];

  async function make(e: FormEvent) {
    e.preventDefault();
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/documents', {
          body: { template_id: templateId, job_id: jobId, fields: values } as never,
        }),
      ),
    );
    if (ok) onMade();
  }

  async function upload(file: File) {
    const data = new FormData();
    data.append('file', file);
    data.append('title', file.name.replace(/\.pdf$/i, ''));
    data.append('job_id', jobId);
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/documents/upload', {
          body: data as never,
          bodySerializer: (b: unknown) => b as FormData,
        } as never),
      ),
    );
    if (ok) onMade();
  }

  return (
    <form
      onSubmit={(e) => void make(e)}
      className="flex flex-col gap-2 rounded-md border border-border p-2"
    >
      <select
        aria-label="Template"
        value={templateId}
        onChange={(e) => setTemplateId(e.currentTarget.value)}
        className="min-h-10 rounded-md border border-border bg-surface px-2"
      >
        <option value="">Choose a template…</option>
        {templates.data?.map((t) => (
          <option key={t.id} value={t.id}>
            {t.name}
          </option>
        ))}
      </select>
      {toFill.map((f) => (
        <Field
          key={f}
          label={f.replace(/[._]/g, ' ')}
          name={f}
          value={values[f] ?? ''}
          onChange={(e) => setValues({ ...values, [f]: e.currentTarget.value })}
        />
      ))}
      <FormMessage message={form.message} />
      <div className="flex flex-wrap items-center gap-2">
        <Button type="submit" disabled={!templateId} loading={form.busy}>
          Make the document
        </Button>
        <label className="cursor-pointer text-xs underline">
          or upload a PDF
          <input
            type="file"
            accept="application/pdf"
            className="sr-only"
            onChange={(e) => e.currentTarget.files?.[0] && void upload(e.currentTarget.files[0])}
          />
        </label>
      </div>
    </form>
  );
}

function SendForm({ documentId, onSent }: { documentId: string; onSent: () => void }) {
  const form = useSubmit();
  const [signers, setSigners] = useState([{ name: '', email: '' }]);

  async function send(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const message = String(new FormData(e.currentTarget).get('message') || '');
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/documents/{document}/send', {
          params: { path: { document: documentId } },
          body: { signers, message: message || null } as never,
        }),
      ),
    );
    if (ok) onSent();
  }

  return (
    <form
      onSubmit={(e) => void send(e)}
      className="mt-2 flex flex-col gap-2 rounded-md bg-background p-2"
    >
      {signers.map((s, i) => (
        <div key={i} className="grid gap-2 sm:grid-cols-2">
          <Field
            label={`Signer ${i + 1} name`}
            value={s.name}
            required
            onChange={(e) =>
              setSigners(
                signers.map((x, j) => (j === i ? { ...x, name: e.currentTarget.value } : x)),
              )
            }
          />
          <Field
            label="Email"
            type="email"
            value={s.email}
            required
            onChange={(e) =>
              setSigners(
                signers.map((x, j) => (j === i ? { ...x, email: e.currentTarget.value } : x)),
              )
            }
          />
        </div>
      ))}
      <button
        type="button"
        className="self-start text-xs underline"
        onClick={() => setSigners([...signers, { name: '', email: '' }])}
      >
        Add another signer
      </button>
      <Field label="Message (optional)" name="message" />
      <p className="text-xs text-text-muted">
        Each signer gets a personal link and confirms with a code sent to their email. Some
        documents (selling property, long leases, wills) can’t be signed electronically in South
        Africa.
      </p>
      <FormMessage message={form.message} />
      <Button type="submit" loading={form.busy}>
        Send
      </Button>
    </form>
  );
}

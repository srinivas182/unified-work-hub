import { createElement, useState, type FormEvent } from 'react';
import {
  Ban,
  RefreshCw,
  CheckCircle2,
  Download,
  FileCheck2,
  FileText,
  PenLine,
  Plus,
  Send,
  ShieldCheck,
  X,
  XCircle,
  type LucideIcon,
} from 'lucide-react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Avatar, Button, Card, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import {
  automaticFields,
  statusLabel,
  type DocumentSummary,
  type DocumentTemplate,
} from '../../lib/documents';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { confirmAction } from '../../lib/confirm';
import { FormMessage } from '../auth/AuthLayout';

/** Documents on a job: make from a template or upload, send for signing, download. */
export function JobDocuments({
  jobId,
  companyId,
  canManage,
  tucked = false,
  start = false,
}: {
  jobId: string;
  companyId: string;
  canManage: boolean;
  tucked?: boolean;
  start?: boolean;
}) {
  const queryClient = useQueryClient();
  const [making, setMaking] = useState(start && canManage);
  const [sending, setSending] = useState<string | null>(null);
  const [previewing, setPreviewing] = useState<string | null>(null);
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

  async function preview(id: string) {
    const { url } = await getJson<{ url: string }>(`documents/${id}/link?which=original`);
    setPreviewing(url);
  }

  if (tucked && (docs.data?.length ?? 0) === 0 && !making) return null;
  return (
    <Card title="Documents">
      <div className="flex flex-col gap-3 text-sm">
        {docs.data?.length === 0 ? (
          <p className="text-text-muted">
            No documents yet. Make a quote or agreement from a template, or upload a PDF to sign.
          </p>
        ) : null}
        <ul className="grid gap-3 sm:grid-cols-2">
          {docs.data?.map((d) => {
            const look = statusLook[d.status];
            const signed = d.signers.filter((x) => x.status === 'signed').length;
            return (
              <li
                key={d.id}
                className="flex flex-col overflow-hidden rounded-lg border border-border bg-surface"
              >
                <button
                  type="button"
                  onClick={() => void preview(d.id)}
                  aria-label={`Preview ${d.title}`}
                  className={`relative flex h-28 items-center justify-center ${look.bg}`}
                >
                  <span className="relative grid h-20 w-16 place-items-center rounded-md bg-white shadow">
                    <FileText aria-hidden className={`h-8 w-8 ${look.fg}`} />
                    <span className="absolute bottom-1 text-[10px] font-bold text-slate-500">
                      PDF
                    </span>
                  </span>
                  <span
                    className={`absolute top-2 right-2 flex items-center gap-1 rounded-full bg-white/90 px-2 py-0.5 text-xs font-semibold ${look.fg}`}
                  >
                    {createElement(look.icon, { 'aria-hidden': true, className: 'h-3.5 w-3.5' })}
                    {statusLabel[d.status]}
                  </span>
                </button>
                <div className="flex flex-1 flex-col gap-2 p-3">
                  <span className="font-semibold">{d.title}</span>
                  {d.signers.length > 0 ? (
                    <div className="flex flex-col gap-1">
                      <div className="flex items-center justify-between text-xs text-text-muted">
                        <span>
                          {signed} of {d.signers.length} signed
                        </span>
                      </div>
                      <div className="h-1.5 overflow-hidden rounded-full bg-slate-100">
                        <span
                          className="block h-full rounded-full bg-emerald-500"
                          style={{ width: `${(signed / d.signers.length) * 100}%` }}
                        />
                      </div>
                      <ul className="flex flex-col gap-1">
                        {d.signers.map((x) => (
                          <li key={x.name} className="flex items-center gap-2 text-xs">
                            <span className="relative">
                              <Avatar name={x.name} size="sm" />
                              {x.status === 'signed' ? (
                                <CheckCircle2
                                  aria-hidden
                                  className="absolute -right-1 -bottom-1 h-3.5 w-3.5 rounded-full bg-white text-emerald-600"
                                />
                              ) : null}
                            </span>
                            <span className="flex-1 truncate">{x.name}</span>
                            <span
                              className={
                                x.status === 'signed'
                                  ? 'text-emerald-700'
                                  : x.status === 'declined'
                                    ? 'text-danger'
                                    : 'text-text-muted'
                              }
                            >
                              {x.status === 'signed'
                                ? 'Signed'
                                : x.status === 'declined'
                                  ? `Declined${x.decline_reason ? `: ${x.decline_reason}` : ''}`
                                  : x.status === 'viewed'
                                    ? 'Opened it'
                                    : 'Not opened yet'}
                            </span>
                          </li>
                        ))}
                      </ul>
                    </div>
                  ) : null}
                  <div className="mt-auto flex flex-wrap gap-1">
                    <Button variant="ghost" onClick={() => void open(d.id, 'original')}>
                      <Download aria-hidden className="h-4 w-4" /> Download
                    </Button>
                    {d.status === 'signed' ? (
                      <>
                        <Button variant="ghost" onClick={() => void open(d.id, 'signed')}>
                          <FileCheck2 aria-hidden className="h-4 w-4" /> Signed copy
                        </Button>
                        <Button variant="ghost" onClick={() => void open(d.id, 'certificate')}>
                          <ShieldCheck aria-hidden className="h-4 w-4" /> Certificate
                        </Button>
                      </>
                    ) : null}
                    {d.can.manage && d.status === 'draft' ? (
                      <Button variant="secondary" onClick={() => setSending(d.id)}>
                        <PenLine aria-hidden className="h-4 w-4" /> Send for signing
                      </Button>
                    ) : null}
                    {d.can.manage && d.status === 'completing' ? (
                      <Button
                        variant="secondary"
                        onClick={async () => {
                          await sendJson('POST', `documents/${d.id}/finish`).catch(() => null);
                          refresh();
                        }}
                      >
                        <RefreshCw aria-hidden className="h-4 w-4" /> Finish again
                      </Button>
                    ) : null}
                    {d.can.manage && (d.status === 'draft' || d.status === 'out_for_signature') ? (
                      <Button
                        variant="ghost"
                        onClick={async () => {
                          if (
                            !(await confirmAction(
                              `Cancel “${d.title}”? Signers can’t sign it any more.`,
                            ))
                          )
                            return;
                          await api.POST('/documents/{document}/void', {
                            params: { path: { document: d.id } },
                          });
                          refresh();
                        }}
                      >
                        Cancel
                      </Button>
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
                </div>
              </li>
            );
          })}
        </ul>
        {previewing ? (
          <div
            role="dialog"
            aria-modal="true"
            aria-label="Document preview"
            className="fixed inset-0 z-50 flex flex-col bg-black/60 p-4 md:p-10"
          >
            <div className="mx-auto flex h-full w-full max-w-4xl flex-col overflow-hidden rounded-lg bg-surface">
              <div className="flex items-center justify-between border-b border-border px-3 py-2">
                <span className="font-semibold">Preview</span>
                <Button
                  variant="ghost"
                  onClick={() => setPreviewing(null)}
                  aria-label="Close preview"
                >
                  <X aria-hidden className="h-4 w-4" />
                </Button>
              </div>
              <iframe
                title="Document preview"
                src={previewing}
                className="flex-1"
                sandbox="allow-same-origin"
              />
            </div>
          </div>
        ) : null}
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
              <Plus aria-hidden className="h-4 w-4" /> Add a document
            </Button>
          )
        ) : null}
      </div>
    </Card>
  );
}

const statusLook: Record<DocumentSummary['status'], { bg: string; fg: string; icon: LucideIcon }> =
  {
    draft: { bg: 'bg-slate-100', fg: 'text-slate-600', icon: PenLine },
    out_for_signature: { bg: 'bg-sky-50', fg: 'text-sky-700', icon: Send },
    completing: { bg: 'bg-emerald-50', fg: 'text-emerald-700', icon: RefreshCw },
    signed: { bg: 'bg-emerald-50', fg: 'text-emerald-700', icon: CheckCircle2 },
    declined: { bg: 'bg-red-50', fg: 'text-red-700', icon: XCircle },
    voided: { bg: 'bg-slate-100', fg: 'text-slate-500', icon: Ban },
  };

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

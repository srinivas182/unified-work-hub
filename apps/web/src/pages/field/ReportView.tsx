import { useState } from 'react';
import { FileText, Link2 } from 'lucide-react';
import { answerWords, type VisitReport } from '../../lib/field';

/** A visit's filled-in job card (Sprint 42B): answers, photos, the client's signature and the report. */
export function ReportView({ report }: { report: VisitReport }) {
  const [copied, setCopied] = useState(false);
  const photosFor = (key: string) => report.photos.filter((p) => p.field === key);
  return (
    <section
      aria-label="Job card"
      className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-3"
    >
      <div className="flex flex-wrap items-center gap-2">
        <h3 className="flex-1 font-semibold">{report.name}</h3>
        <a
          href={`/api/v1/${report.pdf_path}`}
          target="_blank"
          rel="noreferrer"
          className="inline-flex min-h-9 items-center gap-1.5 rounded-md bg-brand px-3 text-sm font-semibold text-brand-contrast"
        >
          <FileText aria-hidden className="h-4 w-4" /> Service report
        </a>
        <button
          type="button"
          onClick={() =>
            void navigator.clipboard?.writeText(report.share_url).then(() => {
              setCopied(true);
              setTimeout(() => setCopied(false), 2500);
            })
          }
          className="inline-flex min-h-9 items-center gap-1.5 rounded-md border border-border px-3 text-sm font-semibold"
        >
          <Link2 aria-hidden className="h-4 w-4" /> {copied ? 'Link copied' : 'Link for the client'}
        </button>
      </div>
      <dl className="grid gap-x-4 gap-y-2 text-sm sm:grid-cols-[minmax(8rem,auto)_1fr]">
        {report.fields.map((f) => (
          <div key={f.key} className="contents">
            <dt className="text-text-muted">{f.label}</dt>
            <dd>
              {f.type === 'photo' ? (
                photosFor(f.key).length === 0 ? (
                  '—'
                ) : (
                  <span className="flex flex-wrap gap-2">
                    {photosFor(f.key).map((p, i) => (
                      <a key={p.url} href={p.url} target="_blank" rel="noreferrer">
                        <img
                          src={p.url}
                          alt={`${f.label}, photo ${i + 1}`}
                          className="h-20 w-28 rounded-md object-cover ring-1 ring-border"
                        />
                      </a>
                    ))}
                  </span>
                )
              ) : (
                <span className="whitespace-pre-line">
                  {answerWords(report.answers[f.key] ?? null)}
                </span>
              )}
            </dd>
          </div>
        ))}
      </dl>
      {report.signature ? (
        <div className="flex items-end gap-3">
          <img
            src={report.signature}
            alt={`Signed by ${report.signed_by ?? 'the client'}`}
            className="h-16 w-40 rounded-md bg-white ring-1 ring-border"
          />
          <span className="text-sm">
            Signed by <span className="font-semibold">{report.signed_by}</span>
          </span>
        </div>
      ) : null}
      <p className="text-xs text-text-muted">
        Sent by {report.by},{' '}
        {new Date(report.submitted_at).toLocaleString('en-ZA', {
          day: 'numeric',
          month: 'short',
          hour: '2-digit',
          minute: '2-digit',
          timeZone: 'Africa/Johannesburg',
        })}
      </p>
    </section>
  );
}

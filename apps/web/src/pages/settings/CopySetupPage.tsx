import { useRef, useState } from 'react';
import { ArrowRight, CheckCircle2, Copy, Download, FileUp, Info, Lock } from 'lucide-react';
import { Button, Card } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

interface Preview {
  made_at: string | null;
  from: string | null;
  companies: { ref: string; name: string; match: string | null }[];
  here: { id: string; name: string }[];
  sections: { key: string; label: string; count: number; lines: string[] }[];
}

interface Result {
  key: string;
  label: string;
  added: number;
  skipped: number;
  notes: string[];
}

/**
 * Settings → Copy set-up (Sprint 48A, ADR-0139): download how this workspace is set up
 * (job types, checklists, workflows, routing, time targets, colours, words, modules) and add
 * it to another workspace, e.g. from staging to production. People, clients, messages and
 * files never go in the file. Everything is shown before it's added; workflows and routing
 * arrive switched off.
 */
export function CopySetupPage() {
  const me = useMe();
  const p = me.data?.permissions;
  const allowed = Boolean(p?.owner || p?.group.includes('setup.company.run'));
  const fileInput = useRef<HTMLInputElement>(null);
  const download = useSubmit();
  const read = useSubmit();
  const apply = useSubmit();
  const [bundle, setBundle] = useState<Record<string, unknown>>();
  const [preview, setPreview] = useState<Preview>();
  const [map, setMap] = useState<Record<string, string>>({});
  const [results, setResults] = useState<Result[]>();

  async function save() {
    await download.run(async () => {
      const data = await getJson<Record<string, unknown>>('setup/bundle');
      const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
      const a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = `setup-${new Date().toISOString().slice(0, 10)}.json`;
      a.click();
      URL.revokeObjectURL(a.href);
      return true;
    });
  }

  async function open(file: File) {
    setResults(undefined);
    await read.run(async () => {
      let parsed: Record<string, unknown>;
      try {
        parsed = JSON.parse(await file.text()) as Record<string, unknown>;
      } catch {
        throw { status: 422, title: 'This file can’t be used', detail: 'Choose a set-up file.' };
      }
      const r = await sendJson<{ data: Preview }>('POST', 'setup/bundle/preview', {
        bundle: parsed,
      });
      setBundle(parsed);
      setPreview(r.data);
      setMap(Object.fromEntries(r.data.companies.map((c) => [c.ref, c.match ?? ''])));
      return true;
    });
  }

  async function copy() {
    await apply.run(async () => {
      const companies = Object.fromEntries(
        Object.entries(map).map(([ref, id]) => [ref, id === '' ? null : id]),
      );
      const r = await sendJson<{ data: Result[] }>('POST', 'setup/bundle/apply', {
        bundle,
        companies,
      });
      setResults(r.data);
      setPreview(undefined);
      return true;
    });
  }

  if (!allowed) {
    return (
      <div className="mx-auto flex max-w-3xl flex-col gap-4 p-4">
        <h1 className="text-2xl font-semibold">Copy set-up</h1>
        <p className="flex items-center gap-2 text-text-muted">
          <Lock aria-hidden className="h-4 w-4" />
          Only the group’s owner or admins can copy the whole set-up.
        </p>
      </div>
    );
  }

  const matched = Object.values(map).filter((v) => v !== '').length;
  const total = preview?.sections.reduce((n, s) => n + s.count, 0) ?? 0;

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-4 p-4">
      <header className="flex flex-col gap-1">
        <h1 className="flex items-center gap-2 text-2xl font-semibold">
          <Copy aria-hidden className="h-6 w-6 text-brand" /> Copy set-up
        </h1>
        <p className="text-text-muted">
          Move how you work from one workspace to another: from your practice workspace to your live
          one, for example.
        </p>
      </header>

      <div className="grid gap-4 sm:grid-cols-2">
        <Card title="1. Download from here">
          <div className="flex flex-col gap-3 text-sm">
            <p>
              Job types, checklists, workflows, routing, time targets, working hours, colours, words
              and modules.
            </p>
            <p className="flex items-start gap-1.5 text-xs text-text-muted">
              <Info aria-hidden className="mt-0.5 h-3.5 w-3.5 shrink-0" />
              Never people, clients, messages, files or inboxes.
            </p>
            <Button className="self-start" loading={download.busy} onClick={() => void save()}>
              <Download aria-hidden className="h-4 w-4" /> Download set-up
            </Button>
            <FormMessage message={download.message} />
          </div>
        </Card>
        <Card title="2. Add to this workspace">
          <div className="flex flex-col gap-3 text-sm">
            <p>Choose a set-up file. You’ll see everything before anything changes.</p>
            <input
              ref={fileInput}
              type="file"
              accept="application/json,.json"
              className="sr-only"
              aria-label="Set-up file"
              onChange={(e) => {
                const f = e.target.files?.[0];
                if (f) void open(f);
                e.target.value = '';
              }}
            />
            <Button
              variant="secondary"
              className="self-start"
              loading={read.busy}
              onClick={() => fileInput.current?.click()}
            >
              <FileUp aria-hidden className="h-4 w-4" /> Choose file
            </Button>
            <FormMessage message={read.message} />
          </div>
        </Card>
      </div>

      {preview ? (
        <Card title={`From ${preview.from ?? 'another workspace'}`}>
          <div className="flex flex-col gap-4 text-sm">
            <section aria-label="Match companies" className="flex flex-col gap-2">
              <h2 className="font-semibold">Which company gets each set-up?</h2>
              {preview.companies.map((c) => (
                <label key={c.ref} className="grid items-center gap-2 sm:grid-cols-[1fr_auto_1fr]">
                  <span className="font-medium">{c.name}</span>
                  <ArrowRight aria-hidden className="hidden h-4 w-4 text-text-muted sm:block" />
                  <select
                    aria-label={`Company for ${c.name}`}
                    className="min-h-10 rounded-md border border-border bg-surface px-2"
                    value={map[c.ref] ?? ''}
                    onChange={(e) => setMap({ ...map, [c.ref]: e.target.value })}
                  >
                    <option value="">Leave out</option>
                    {preview.here.map((h) => (
                      <option key={h.id} value={h.id}>
                        {h.name}
                      </option>
                    ))}
                  </select>
                </label>
              ))}
            </section>
            <section aria-label="What will be added" className="flex flex-col gap-3">
              <h2 className="font-semibold">What will be added ({total})</h2>
              {preview.sections.map((s) => (
                <details key={s.key} className="rounded-md border border-border p-3" open>
                  <summary className="cursor-pointer font-medium">
                    {s.label} <span className="text-text-muted">· {s.count}</span>
                  </summary>
                  <ul className="mt-2 list-disc pl-5 text-text-muted">
                    {s.lines.map((l, i) => (
                      <li key={i}>{l}</li>
                    ))}
                  </ul>
                </details>
              ))}
              <p className="text-xs text-text-muted">
                What you already have with the same name stays as it is. Workflows and routing
                arrive switched off so you can check them first.
              </p>
            </section>
            <div className="flex gap-2">
              <Button loading={apply.busy} disabled={matched === 0} onClick={() => void copy()}>
                Copy into this workspace
              </Button>
              <Button variant="secondary" onClick={() => setPreview(undefined)}>
                Cancel
              </Button>
            </div>
            <FormMessage message={apply.message} />
          </div>
        </Card>
      ) : null}

      {results ? (
        <Card title="Copied">
          <ul className="flex flex-col gap-2 text-sm" aria-label="What was copied">
            {results.map((r) => (
              <li key={r.key} className="flex items-start gap-2">
                <CheckCircle2 aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                <span>
                  <span className="font-medium">{r.label}:</span> {r.added} added
                  {r.skipped > 0 ? `, ${r.skipped} already here or left out` : ''}
                  {r.notes.map((n) => (
                    <span key={n} className="block text-xs text-amber-700 dark:text-amber-300">
                      {n}
                    </span>
                  ))}
                </span>
              </li>
            ))}
          </ul>
        </Card>
      ) : null}
    </div>
  );
}

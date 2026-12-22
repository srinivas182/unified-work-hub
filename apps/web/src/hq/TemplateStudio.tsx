import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../components/ui';
import { asProblem } from '@uwh/api-client';
import { hq } from './client';
import { useHqCan } from './hooks';

interface PackField {
  key: string;
  label: string;
  type: string;
  required?: boolean;
  options?: string[];
}
interface PackJobType {
  name: string;
  statuses: 'quoted' | null;
  fields: PackField[];
}
export interface PackContent {
  words: string[];
  wording: string | null;
  job_types: PackJobType[];
  workflows: string[];
  roles: { role: string; why: string }[];
  dashboard: string;
  routing_words: string[];
}
interface StudioTemplate {
  id: string;
  key: string;
  name: string;
  kind: string;
  industry: string | null;
  description: string | null;
  status: string;
  version: number;
  content: PackContent | null;
}

const empty: PackContent = {
  words: [],
  wording: null,
  job_types: [],
  workflows: ['urgent-job'],
  roles: [{ role: 'staff', why: 'Everyone who does the work' }],
  dashboard: 'company',
  routing_words: [],
};
const input = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm font-normal';
const list = (s: string) =>
  s
    .split(',')
    .map((w) => w.trim().toLowerCase())
    .filter(Boolean);

/**
 * Template studio v1 (ADR-0032): HQ edits industry packs and publishes them.
 * Cells pick up published versions and offer them when a company sets itself up.
 */
export function TemplateStudioPage() {
  const { key = '' } = useParams();
  const canManage = useHqCan('registry.manage');
  const queryClient = useQueryClient();
  const templates = useQuery({
    queryKey: ['hq-templates'],
    queryFn: () => hq<{ data: StudioTemplate[] }>('GET', 'templates'),
  });
  const starters = useQuery({
    queryKey: ['hq-template-starters'],
    queryFn: () =>
      hq<{
        data: Record<string, PackContent & { name: string; industry: string; description: string }>;
        wording_presets: Record<string, { name: string }>;
        workflows: string[];
      }>('GET', 'templates/starters'),
  });
  const template = templates.data?.data.find((t) => t.key === key);
  if (!template)
    return (
      <p className="text-text-muted">{templates.isLoading ? 'Loading…' : 'Template not found.'}</p>
    );
  return (
    <Editor
      key={`${template.key}-${template.version}-${template.status}`}
      template={template}
      canManage={canManage}
      starters={starters.data}
      onSaved={() => void queryClient.invalidateQueries({ queryKey: ['hq-templates'] })}
    />
  );
}

function Editor({
  template,
  canManage,
  starters,
  onSaved,
}: {
  template: StudioTemplate;
  canManage: boolean;
  starters:
    | {
        data: Record<string, PackContent & { name: string }>;
        wording_presets: Record<string, { name: string }>;
        workflows: string[];
      }
    | undefined;
  onSaved: () => void;
}) {
  const [busy, setBusy] = useState(false);
  const [saved, setSaved] = useState<string | null>(null);
  const [content, setContent] = useState<PackContent>(template.content ?? empty);
  const [words, setWords] = useState(content.words.join(', '));
  const [routing, setRouting] = useState(content.routing_words.join(', '));
  const [types, setTypes] = useState(JSON.stringify(content.job_types, null, 2));
  const [typesError, setTypesError] = useState<string | null>(null);
  const [problems, setProblems] = useState<string[]>([]);

  function startFrom(k: string) {
    const s = starters?.data[k];
    if (!s) return;
    setContent({
      words: s.words,
      wording: s.wording,
      job_types: s.job_types,
      workflows: s.workflows,
      roles: s.roles,
      dashboard: s.dashboard,
      routing_words: s.routing_words,
    });
    setWords(s.words.join(', '));
    setRouting(s.routing_words.join(', '));
    setTypes(JSON.stringify(s.job_types, null, 2));
  }

  function parsedTypes(): PackJobType[] | null {
    try {
      const v = JSON.parse(types) as PackJobType[];
      setTypesError(null);
      return Array.isArray(v) ? v : null;
    } catch {
      setTypesError('Job types aren’t valid JSON yet.');
      return null;
    }
  }

  async function save(status: 'draft' | 'published') {
    const jobTypes = parsedTypes();
    if (!jobTypes) return;
    setProblems([]);
    setBusy(true);
    try {
      await hq('PUT', 'templates', {
        key: template.key,
        name: template.name,
        kind: template.kind,
        industry: template.industry,
        description: template.description,
        status,
        requires_modules: [],
        content: {
          ...content,
          words: list(words),
          routing_words: list(routing),
          job_types: jobTypes,
        },
      });
      setSaved(
        status === 'published'
          ? 'Published. Companies get it when they next set up.'
          : 'Draft saved.',
      );
      onSaved();
    } catch (e) {
      const problem = asProblem(e);
      setProblems(
        problem?.errors?.content ?? [problem?.detail ?? 'Something went wrong. Please try again.'],
      );
    } finally {
      setBusy(false);
    }
  }

  const preview = (() => {
    try {
      return JSON.parse(types) as PackJobType[];
    } catch {
      return [];
    }
  })();

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4">
      <Link to="/registry" className="text-sm underline">
        ← Modules and templates
      </Link>
      <h1 className="text-2xl font-bold">{template.name}</h1>
      <p className="text-sm text-text-muted">
        Industry pack · v{template.version} · {template.status}. Companies see the published version
        when they set themselves up.
      </p>
      {starters ? (
        <label className="flex items-center gap-2 text-sm">
          Start from a built-in pack
          <select
            className={input}
            defaultValue=""
            onChange={(e) => startFrom(e.target.value)}
            disabled={!canManage}
          >
            <option value="">Choose…</option>
            {Object.entries(starters.data).map(([k, s]) => (
              <option key={k} value={k}>
                {s.name}
              </option>
            ))}
          </select>
        </label>
      ) : null}
      <Card title="Recognising the industry">
        <div className="grid gap-3 text-sm sm:grid-cols-2">
          <label className="flex flex-col gap-1 font-semibold sm:col-span-2">
            Words in a description that point to this industry
            <input
              className={input}
              value={words}
              onChange={(e) => setWords(e.target.value)}
              disabled={!canManage}
            />
          </label>
          <label className="flex flex-col gap-1 font-semibold">
            Company words
            <select
              className={input}
              value={content.wording ?? ''}
              onChange={(e) => setContent({ ...content, wording: e.target.value || null })}
              disabled={!canManage}
            >
              <option value="">Keep the usual words</option>
              {Object.entries(starters?.wording_presets ?? {}).map(([k, p]) => (
                <option key={k} value={k}>
                  {p.name}
                </option>
              ))}
            </select>
          </label>
          <label className="flex flex-col gap-1 font-semibold">
            Dashboard
            <select
              className={input}
              value={content.dashboard}
              onChange={(e) => setContent({ ...content, dashboard: e.target.value })}
              disabled={!canManage}
            >
              <option value="company">Company</option>
              <option value="team">Team</option>
              <option value="me">Personal</option>
            </select>
          </label>
          <label className="flex flex-col gap-1 font-semibold sm:col-span-2">
            Routing words customers use
            <input
              className={input}
              value={routing}
              onChange={(e) => setRouting(e.target.value)}
              disabled={!canManage}
            />
          </label>
        </div>
      </Card>
      <Card title="Starter workflows">
        <div className="flex flex-wrap gap-3 text-sm">
          {(starters?.workflows ?? []).map((w) => (
            <label key={w} className="flex items-center gap-2">
              <input
                type="checkbox"
                disabled={!canManage}
                checked={content.workflows.includes(w)}
                onChange={(e) =>
                  setContent({
                    ...content,
                    workflows: e.target.checked
                      ? [...content.workflows, w]
                      : content.workflows.filter((x) => x !== w),
                  })
                }
              />
              {w}
            </label>
          ))}
        </div>
      </Card>
      <Card title="Job forms">
        <div className="grid gap-3 lg:grid-cols-2">
          <label className="flex flex-col gap-1 text-sm font-semibold">
            Job types (JSON)
            <textarea
              aria-label="Job types JSON"
              className={`${input} min-h-72 py-2 font-mono text-xs`}
              value={types}
              onChange={(e) => setTypes(e.target.value)}
              onBlur={() => parsedTypes()}
              disabled={!canManage}
            />
            {typesError ? <span className="text-xs text-danger">{typesError}</span> : null}
          </label>
          <div className="flex flex-col gap-2 text-sm">
            <span className="font-semibold">Preview</span>
            {preview.map((t, i) => (
              <div key={i} className="rounded-md border border-border p-2">
                <strong>{t.name}</strong>
                {t.statuses === 'quoted' ? ' (with “Quoted”)' : ''}
                <ul className="text-text-muted">
                  {(t.fields ?? []).map((f) => (
                    <li key={f.key}>
                      {f.label} · {f.type}
                      {f.required ? ' · needed' : ''}
                      {f.options ? ` · ${f.options.join(' / ')}` : ''}
                    </li>
                  ))}
                </ul>
              </div>
            ))}
          </div>
        </div>
      </Card>
      {problems.length ? (
        <ul
          role="alert"
          className="list-disc rounded-md border border-danger p-3 pl-6 text-sm text-danger"
        >
          {problems.map((p) => (
            <li key={p}>{p}</li>
          ))}
        </ul>
      ) : saved ? (
        <p role="status" className="text-sm text-success">
          {saved}
        </p>
      ) : null}
      {canManage ? (
        <div className="flex gap-2">
          <Button variant="secondary" loading={busy} onClick={() => void save('draft')}>
            Save draft
          </Button>
          <Button loading={busy} onClick={() => void save('published')}>
            Publish
          </Button>
        </div>
      ) : null}
    </div>
  );
}

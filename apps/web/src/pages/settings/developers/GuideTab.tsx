import { useState } from 'react';
import { Download } from 'lucide-react';
import { Button } from '../../../components/ui';
import { apiOrigin } from '../../../lib/api';
import { VERIFY_SNIPPETS, type DevelopersData } from '../../../lib/developers';
import { downloadFrom } from '../../../lib/download';
import { CodeBlock } from './ShownOnce';

/** The API guide in the app: the address, a first call, what each scope opens, and checking signatures. */
export function GuideTab({ companyId, data }: { companyId: string; data: DevelopersData }) {
  const [lang, setLang] = useState(VERIFY_SNIPPETS[0]!.lang);
  const base = `${apiOrigin}/api/v1`;
  const snippet = VERIFY_SNIPPETS.find((s) => s.lang === lang) ?? VERIFY_SNIPPETS[0]!;
  return (
    <section className="flex flex-col gap-6">
      <div className="flex flex-col gap-2">
        <h2 className="text-lg font-semibold">1. Make a call</h2>
        <p className="text-sm text-text-muted">
          Send the key as a Bearer token. Leave out <code>company_id</code>: the key knows its
          company. Errors come back as problem details with a plain <code>detail</code> to show
          people.
        </p>
        <CodeBlock
          label="Create a job"
          code={`curl -X POST ${base}/jobs \\\n  -H "Authorization: Bearer uwh_live_…" \\\n  -H "Content-Type: application/json" \\\n  -d '{"title": "Install router at Soweto branch"}'`}
        />
        <div>
          <Button
            variant="secondary"
            onClick={() =>
              void downloadFrom(
                `developers/openapi.json?company_id=${companyId}`,
                'unified-work-hub-public-api.json',
              )
            }
          >
            <Download aria-hidden className="h-4 w-4" />
            Download the OpenAPI file
          </Button>
        </div>
      </div>

      <div className="flex flex-col gap-2">
        <h2 className="text-lg font-semibold">2. What each scope opens</h2>
        <div className="overflow-x-auto rounded-lg border border-border">
          <table className="w-full text-left text-sm">
            <thead className="bg-surface-muted text-xs text-text-muted">
              <tr>
                <th className="px-3 py-2 font-semibold">Scope</th>
                <th className="px-3 py-2 font-semibold">Lets the key</th>
                <th className="px-3 py-2 font-semibold">Calls</th>
              </tr>
            </thead>
            <tbody>
              {data.scopes.map((s) => (
                <tr key={s.scope} className="border-t border-border align-top">
                  <td className="px-3 py-2 font-mono text-xs">{s.scope}</td>
                  <td className="px-3 py-2">
                    {s.label}
                    {!s.on ? (
                      <span className="text-xs text-text-muted">
                        {' '}
                        ({s.module_name} is switched off)
                      </span>
                    ) : null}
                  </td>
                  <td className="px-3 py-2 font-mono text-xs text-text-muted">
                    {s.routes.map((r) => r.replace('api.v1.', '')).join(', ')}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      <div className="flex flex-col gap-2">
        <h2 className="text-lg font-semibold">3. Check each webhook is really from us</h2>
        <p className="text-sm text-text-muted">
          Every message has <code>Uwh-Signature: t=…,v1=…</code>: an HMAC-SHA256 of the time, a dot
          and the raw body, with your signing secret. Refuse it if the signature doesn’t match or
          it’s more than 5 minutes old. Use <code>Uwh-Event-Id</code> to ignore repeats. Messages
          carry ids only; fetch the details with your key.
        </p>
        <div role="tablist" aria-label="Language" className="flex gap-1">
          {VERIFY_SNIPPETS.map((s) => (
            <button
              key={s.lang}
              role="tab"
              type="button"
              aria-selected={lang === s.lang}
              onClick={() => setLang(s.lang)}
              className={`min-h-9 rounded-md px-3 text-sm font-semibold ${lang === s.lang ? 'bg-brand text-brand-contrast' : 'bg-surface ring-1 ring-border'}`}
            >
              {s.lang}
            </button>
          ))}
        </div>
        <CodeBlock label={`Check the signature in ${snippet.lang}`} code={snippet.code} />
      </div>
    </section>
  );
}

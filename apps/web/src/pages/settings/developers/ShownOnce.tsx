import { useState } from 'react';
import { Check, Copy, ShieldAlert } from 'lucide-react';

/** A secret shown once, with a copy button and a plain warning. */
export function ShownOnce({ label, value, hint }: { label: string; value: string; hint?: string }) {
  const [copied, setCopied] = useState(false);
  return (
    <div className="flex flex-col gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-amber-950">
      <p className="flex items-center gap-2 text-sm font-semibold">
        <ShieldAlert aria-hidden className="h-4 w-4" />
        Copy your {label} now. You won’t see it again.
      </p>
      <div className="flex items-center gap-2">
        <code className="flex-1 overflow-x-auto rounded bg-white px-2 py-2 font-mono text-xs ring-1 ring-amber-200">
          {value}
        </code>
        <button
          type="button"
          onClick={() => void navigator.clipboard?.writeText(value).then(() => setCopied(true))}
          className="inline-flex min-h-11 items-center gap-1 rounded-md bg-white px-3 text-sm font-semibold ring-1 ring-amber-300 hover:bg-amber-100"
        >
          {copied ? (
            <Check aria-hidden className="h-4 w-4" />
          ) : (
            <Copy aria-hidden className="h-4 w-4" />
          )}
          {copied ? 'Copied' : 'Copy'}
        </button>
      </div>
      {hint ? <p className="text-xs">{hint}</p> : null}
    </div>
  );
}

/** A code block with a copy button. */
export function CodeBlock({ code, label }: { code: string; label: string }) {
  const [copied, setCopied] = useState(false);
  return (
    <div className="relative">
      <pre
        aria-label={label}
        className="overflow-x-auto rounded-lg bg-slate-900 p-3 pr-20 font-mono text-xs leading-relaxed text-slate-100"
      >
        {code}
      </pre>
      <button
        type="button"
        onClick={() => void navigator.clipboard?.writeText(code).then(() => setCopied(true))}
        className="absolute right-2 top-2 inline-flex min-h-8 items-center gap-1 rounded bg-slate-700 px-2 text-xs font-semibold text-white hover:bg-slate-600"
      >
        {copied ? (
          <Check aria-hidden className="h-3 w-3" />
        ) : (
          <Copy aria-hidden className="h-3 w-3" />
        )}
        {copied ? 'Copied' : 'Copy'}
      </button>
    </div>
  );
}

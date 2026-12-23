import { blocks } from '../lib/articles';

/** Shows an article's steps (text only, never HTML). */
export function ArticleBody({ md, tone = 'app' }: { md: string; tone?: 'app' | 'public' }) {
  const h = tone === 'public' ? 'text-slate-900' : 'text-text';
  return (
    <div className="flex flex-col gap-3 text-sm leading-relaxed">
      {blocks(md).map((b, i) =>
        b.kind === 'h' ? (
          <h3 key={i} className={`mt-1 text-base font-semibold ${h}`}>
            {b.text}
          </h3>
        ) : b.kind === 'ol' ? (
          <ol key={i} className="list-decimal space-y-1 pl-6">
            {b.items.map((t, j) => (
              <li key={j}>{t}</li>
            ))}
          </ol>
        ) : b.kind === 'ul' ? (
          <ul key={i} className="list-disc space-y-1 pl-6">
            {b.items.map((t, j) => (
              <li key={j}>{t}</li>
            ))}
          </ul>
        ) : (
          <p key={i}>{b.text}</p>
        ),
      )}
    </div>
  );
}

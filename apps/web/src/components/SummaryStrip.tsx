import { useQuery } from '@tanstack/react-query';
import { getJson } from '../lib/jobs';
import { formatKpi, type InsightKpi } from '../lib/insights';

/**
 * A row of figures at the top of a record's page (Sprint 53E, ADR-0146), such as a
 * client's total owed or a job's checklist progress. Each module adds its own figures
 * under its own permissions; a person who can't see a figure doesn't get it.
 */
const toneText: Record<InsightKpi['tone'], string> = {
  good: 'text-success',
  warn: 'text-warning',
  bad: 'text-danger',
  neutral: 'text-text',
};
const toneWord: Record<InsightKpi['tone'], string> = {
  good: 'looking good',
  warn: 'worth a look',
  bad: 'needs attention',
  neutral: '',
};

export function SummaryStrip({ subject, id }: { subject: string; id: string | undefined }) {
  const q = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['summary', subject, id],
    enabled: Boolean(id),
    queryFn: () =>
      getJson<{ data: { figures: InsightKpi[] } }>(`summary/${subject}/${id}`).then(
        (r) => r.data.figures,
      ),
    staleTime: 30_000,
    retry: false,
  });
  if (q.isError) return null;
  if (!q.data) {
    return (
      <div
        aria-hidden
        className="h-[66px] animate-pulse rounded-lg border border-border bg-surface"
      />
    );
  }
  if (q.data.length === 0) return null;
  return (
    <dl
      aria-label="Summary"
      className="flex flex-wrap overflow-hidden rounded-lg border border-border bg-surface shadow-sm print:hidden"
    >
      {q.data.map((k) => (
        <div
          key={k.key}
          className="-mt-px -ml-px flex min-w-0 flex-[1_1_9.5rem] flex-col gap-0.5 border-t border-l border-border px-4 py-3"
        >
          <dt className="text-xs leading-tight text-text-muted">{k.label}</dt>
          <dd className={`text-lg font-bold tabular-nums ${toneText[k.tone]}`}>
            {formatKpi(k.value, k.format)}
            {toneWord[k.tone] ? <span className="sr-only">, {toneWord[k.tone]}</span> : null}
          </dd>
          {k.hint ? <dd className="text-xs leading-tight text-text-muted">{k.hint}</dd> : null}
        </div>
      ))}
    </dl>
  );
}

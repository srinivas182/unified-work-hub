import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

export interface ArticleRow {
  id: string;
  company_id: string;
  status: 'draft' | 'published' | 'archived';
  title: string;
  summary: string | null;
  client_id?: string | null;
  client?: string | null;
  drafted_by_ai: boolean;
  published_at: string | null;
  updated_at: string;
  views: number;
  helpful_yes: number;
  helpful_no: number;
}

export interface Article extends ArticleRow {
  body: string;
  tickets: { id: string; reference: string; title: string }[];
  can_publish: boolean;
}

export interface ArticleHit {
  id: string;
  title: string;
  summary: string | null;
  status?: string;
}

export function useArticles(companyId: string | undefined, q: string) {
  return useQuery({
    queryKey: ['articles', companyId, q],
    enabled: Boolean(companyId),
    queryFn: async () =>
      (
        await getJson<{ data: { can_publish: boolean; articles: ArticleRow[] } }>(
          `desk/articles?company_id=${companyId}${q ? `&q=${encodeURIComponent(q)}` : ''}`,
        )
      ).data,
  });
}

export interface RepeatGroup {
  title: string;
  count: number;
  tickets: { id: string; reference: string; title: string }[];
}

/** Fixed tickets from the last 90 days that ask the same thing and have no article yet (Sprint 26-0). */
export function useRepeats(companyId: string | undefined) {
  return useQuery({
    queryKey: ['article-repeats', companyId],
    enabled: Boolean(companyId),
    queryFn: async () =>
      (await getJson<{ data: RepeatGroup[] }>(`desk/articles/repeats?company_id=${companyId}`))
        .data,
  });
}

export function useArticle(id: string | undefined) {
  return useQuery({
    queryKey: ['article', id],
    enabled: Boolean(id),
    queryFn: async () => (await getJson<{ data: Article }>(`desk/articles/${id}`)).data,
  });
}

export interface TicketArticleState {
  company_id: string;
  fixed: boolean;
  drafted_id: string | null;
  articles: ArticleHit[];
}

export function useTicketArticles(jobId: string | undefined) {
  return useQuery({
    queryKey: ['ticket-articles', jobId],
    enabled: Boolean(jobId),
    queryFn: async () =>
      (await getJson<{ data: TicketArticleState }>(`desk/tickets/${jobId}/articles`)).data,
  });
}

/** The public link to an article on a company's help page. */
export function articleLink(companyId: string, articleId: string): string {
  return `${globalThis.location?.origin ?? ''}/help/${companyId}/a/${articleId}`;
}

export type Block =
  | { kind: 'h'; text: string }
  | { kind: 'ol'; items: string[] }
  | { kind: 'ul'; items: string[] }
  | { kind: 'p'; text: string };

/** A small, safe reading of the article markdown: ## headings, numbered and bulleted lists, paragraphs. Text only, never HTML. */
export function blocks(md: string): Block[] {
  const out: Block[] = [];
  for (const chunk of md.replace(/\r/g, '').split(/\n{2,}/)) {
    const lines = chunk.split('\n').filter((l) => l.trim() !== '');
    if (lines.length === 0) continue;
    let para: string[] = [];
    const flush = () => {
      if (para.length) out.push({ kind: 'p', text: para.join(' ') });
      para = [];
    };
    for (const line of lines) {
      const h = line.match(/^#{1,3}\s+(.*)$/);
      const ol = line.match(/^\s*\d+[.)]\s+(.*)$/);
      const ul = line.match(/^\s*[-*]\s+(.*)$/);
      const last = out[out.length - 1];
      if (h) {
        flush();
        out.push({ kind: 'h', text: h[1]!.trim() });
      } else if (ol) {
        flush();
        if (last?.kind === 'ol') last.items.push(ol[1]!.trim());
        else out.push({ kind: 'ol', items: [ol[1]!.trim()] });
      } else if (ul) {
        flush();
        if (last?.kind === 'ul') last.items.push(ul[1]!.trim());
        else out.push({ kind: 'ul', items: [ul[1]!.trim()] });
      } else para.push(line.trim());
    }
    flush();
  }
  return out;
}

import type { ApiClient } from '@uwh/api-client';

export interface MyDeal {
  id: string;
  company_id: string;
  stage_id: string;
  stage_name: string | null;
  title: string;
  value_minor: number;
  client: { id: string; name: string } | null;
  days_in_stage: number;
  days_quiet: number;
  stuck: boolean;
}

export interface StageOption {
  id: string;
  name: string;
  kind: 'open' | 'won' | 'lost';
}

export interface Tidied {
  kind: 'call' | 'visit' | 'meeting' | 'note';
  body: string;
  next_step: string | null;
  stage_id: string | null;
  from_ai: boolean;
}

/** R 45 000, no cents: easy to read on a phone. */
export function rands(minor: number): string {
  return `R ${Math.round(minor / 100)
    .toString()
    .replace(/\B(?=(\d{3})+(?!\d))/g, ' ')}`;
}

/** My open deals, stuck ones first, then the biggest. */
export function sortDeals(deals: MyDeal[]): MyDeal[] {
  return [...deals].sort(
    (a, b) => Number(b.stuck) - Number(a.stuck) || b.value_minor - a.value_minor,
  );
}

export async function myDeals(
  api: ApiClient,
): Promise<{ deals: MyDeal[]; stages: Record<string, StageOption[]> }> {
  const { data } = await api.GET('/sales/mine').catch(() => ({ data: undefined }));
  const body = (
    data as unknown as
      { data?: { deals: MyDeal[]; stages: Record<string, StageOption[]> } } | undefined
  )?.data;
  return { deals: sortDeals(body?.deals ?? []), stages: body?.stages ?? {} };
}

async function problem(result: { response: Response; error?: unknown }): Promise<string | null> {
  if (result.response.ok) return null;
  return (
    (result.error as { detail?: string } | undefined)?.detail ??
    'That didn’t work. Please try again.'
  );
}

/** Moves a deal to another stage (Won and Lost close it). */
export async function moveDeal(
  api: ApiClient,
  deal: MyDeal,
  stage: StageOption,
  reason?: string,
): Promise<string | null> {
  if (stage.kind === 'lost') {
    return problem(
      await api.POST('/sales/deals/{deal}/lost', {
        params: { path: { deal: deal.id } },
        body: { reason: reason ?? null } as never,
      }),
    );
  }
  return problem(
    await api.PATCH('/sales/deals/{deal}', {
      params: { path: { deal: deal.id } },
      body: { stage_id: stage.id } as never,
    }),
  );
}

/** Tidies a note said into the keyboard's microphone. Nothing is saved. */
export async function tidyNote(
  api: ApiClient,
  text: string,
  stages: StageOption[],
): Promise<Tidied> {
  const { data } = await api
    .POST('/sales/notes/tidy', {
      body: {
        text,
        stages: stages.filter((s) => s.kind === 'open').map((s) => ({ id: s.id, name: s.name })),
      } as never,
    })
    .catch(() => ({ data: undefined }));
  return (
    (data as unknown as { data?: Tidied } | undefined)?.data ?? {
      kind: 'note',
      body: text,
      next_step: null,
      stage_id: null,
      from_ai: false,
    }
  );
}

/** Saves the note on the client's timeline, with the next step at the end. */
export async function logNote(
  api: ApiClient,
  clientId: string,
  note: Tidied,
): Promise<string | null> {
  const body = note.next_step ? `${note.body}\n\nNext: ${note.next_step}` : note.body;
  return problem(
    await api.POST('/clients/{client}/activities', {
      params: { path: { client: clientId } },
      body: { kind: note.kind, body } as never,
    }),
  );
}

import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

export interface Deal {
  id: string;
  company_id: string;
  stage_id: string;
  title: string;
  value_minor: number;
  currency: string;
  status: 'open' | 'won' | 'lost';
  lost_reason: string | null;
  client: { id: string; name: string } | null;
  owner: { id: string; name: string } | null;
  expected_close_on: string | null;
  days_in_stage: number;
  days_quiet: number;
  stuck: boolean;
  source: { module: string; id: string } | null;
}

export interface StageColumn {
  id: string;
  name: string;
  position: number;
  kind: 'open' | 'won' | 'lost';
  probability: number;
  stuck_after_days: number | null;
  remind_after_days: number | null;
  deals: Deal[];
  count: number;
  total_minor: number;
  weighted_minor: number;
}

export interface Board {
  company_id: string;
  stages: StageColumn[];
  summary: {
    open_count: number;
    open_minor: number;
    forecast_minor: number;
    stuck_count: number;
    won_minor_30d: number;
  };
  can_manage: boolean;
  can_change_stages: boolean;
}

export function useBoard(companyId: string | undefined, ownerId?: string) {
  return useQuery({
    queryKey: ['sales-board', companyId, ownerId ?? null],
    queryFn: async () =>
      (
        await getJson<{ data: Board }>(
          `sales/board?company_id=${companyId}${ownerId ? `&owner_id=${ownerId}` : ''}`,
        )
      ).data,
    enabled: Boolean(companyId),
  });
}

/** R 45 000, without cents: big numbers read faster on a board. */
export function rands(minor: number): string {
  return `R ${Math.round(minor / 100)
    .toString()
    .replace(/\B(?=(\d{3})+(?!\d))/g, ' ')}`;
}

/** Moves a deal locally, so the board answers before the server does. */
export function moveLocally(board: Board, dealId: string, stageId: string): Board {
  const deal = board.stages.flatMap((s) => s.deals).find((d) => d.id === dealId);
  if (!deal) return board;
  const target = board.stages.find((s) => s.id === stageId);
  const moved: Deal = {
    ...deal,
    stage_id: stageId,
    days_in_stage: 0,
    days_quiet: 0,
    stuck: false,
    status: target?.kind ?? deal.status,
  };
  const stages = board.stages.map((s) => {
    const deals =
      s.id === stageId
        ? [moved, ...s.deals.filter((d) => d.id !== dealId)]
        : s.deals.filter((d) => d.id !== dealId);
    const total = deals.reduce((sum, d) => sum + d.value_minor, 0);
    return {
      ...s,
      deals,
      count: deals.length,
      total_minor: total,
      weighted_minor: Math.floor((total * s.probability) / 100),
    };
  });
  return { ...board, stages };
}

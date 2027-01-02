import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/** The workspace's AI credits (R2, ADR-0168). */
export interface AiCredits {
  included: number | null;
  used: number;
  bought: number;
  left: number | null;
  resets_on: string;
  packs: { credits: number; price_minor: number; total_minor: number }[];
  can_buy: boolean;
}

export function useAiCredits(enabled = true) {
  return useQuery({
    queryKey: ['ai-credits'],
    queryFn: async () => (await getJson<{ data: AiCredits }>('ai-credits')).data,
    enabled,
    staleTime: 30_000,
  });
}

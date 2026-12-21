import { useQuery } from '@tanstack/react-query';
import { hq, type HqStaff } from './client';

export function useHqMe() {
  return useQuery({
    queryKey: ['hq-me'],
    queryFn: () => hq<{ data: HqStaff; two_factor_setup_required: boolean }>('GET', 'me'),
    retry: false,
  });
}

export function useHqCan(ability: string): boolean {
  return useHqMe().data?.data.abilities.includes(ability) ?? false;
}

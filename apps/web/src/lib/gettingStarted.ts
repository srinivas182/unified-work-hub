import { useQuery } from '@tanstack/react-query';
import { api, unwrap } from './api';

/** Getting started after self sign-up (Sprint 29B). */
export interface GettingStartedData {
  trial: { package: string; ends_on: string; days_left: number } | null;
  description: string | null;
  tips_off: boolean;
  signed_up: boolean;
}

export function useGettingStarted(enabled = true) {
  return useQuery({
    queryKey: ['getting-started'],
    enabled,
    retry: false,
    queryFn: async () => unwrap(await api.GET('/setup/getting-started')).data as GettingStartedData,
  });
}

/** "12 days left" in words, so nobody counts days. */
export function daysLeftText(days: number): string {
  if (days === 0) return 'Last day of your free trial';
  if (days === 1) return '1 day left in your free trial';
  return `${days} days left in your free trial`;
}

import Constants from 'expo-constants';
import { createApiClient } from '@uwh/api-client';

const apiUrl =
  (Constants.expoConfig?.extra?.apiUrl as string | undefined) ?? 'http://localhost:8000';

/**
 * Mobile API client. Uses bearer tokens (Sanctum personal access tokens) held in
 * secure storage once authentication lands in Sprint 3.
 */
export const api = createApiClient({ baseUrl: `${apiUrl}/api/v1` });

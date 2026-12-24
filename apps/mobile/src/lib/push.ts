import { Platform } from 'react-native';
import Constants from 'expo-constants';
import * as Notifications from 'expo-notifications';
import { AndroidImportance } from 'expo-notifications';
import type { ApiClient } from '@uwh/api-client';

/**
 * Push notifications (Sprint 9): ask once, register this phone's Expo push
 * token with the workspace, and forget it on sign-out. Needs an EAS project
 * id in app config (extra.eas.projectId); without one (local development),
 * push is skipped quietly.
 */

let registered: string | null = null;

function projectId(): string | undefined {
  const extra = Constants.expoConfig?.extra as { eas?: { projectId?: string } } | undefined;
  return extra?.eas?.projectId ?? Constants.easConfig?.projectId;
}

export async function registerForPush(api: ApiClient): Promise<string | null> {
  const id = projectId();
  if (!id || Platform.OS === 'web') return null;
  let { status } = await Notifications.getPermissionsAsync();
  if (status !== 'granted') ({ status } = await Notifications.requestPermissionsAsync());
  if (status !== 'granted') return null;
  if (Platform.OS === 'android') {
    await Notifications.setNotificationChannelAsync('default', {
      name: 'Work updates',
      importance: AndroidImportance.HIGH,
    });
  }
  const { data: token } = await Notifications.getExpoPushTokenAsync({ projectId: id });
  const { error } = await api.POST('/me/push-tokens', {
    body: { token, platform: Platform.OS === 'ios' ? 'ios' : 'android' } as never,
  });
  registered = error === undefined ? token : null;
  return registered;
}

export async function forgetPush(api: ApiClient): Promise<void> {
  if (!registered) return;
  await api
    .DELETE('/me/push-tokens', { params: { query: { token: registered } } })
    .catch(() => undefined);
  registered = null;
}

/** Where tapping a notification should go in the app. */
export function routeFor(data: Record<string, unknown> | undefined): string | null {
  if (!data) return null;
  if (data.type === 'chat' && typeof data.room_id === 'string') return `/chat/${data.room_id}`;
  const url = typeof data.url === 'string' ? data.url : '';
  const job = /\/jobs\/([0-9a-f-]{36})/.exec(url);
  if (job) return `/jobs/${job[1]}`;
  const inbox = /\/inbox\/([0-9a-f-]{36})/.exec(url);
  if (inbox) return `/inbox/${inbox[1]}`;
  if (data.type === 'payslip' && /\/my-payslips$/.test(url)) return '/payslips';
  return null;
}

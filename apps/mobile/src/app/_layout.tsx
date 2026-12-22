import { useEffect } from 'react';
import { router, Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import * as Notifications from 'expo-notifications';
import { resolveTheme } from '@/lib/theme';
import { routeFor } from '@/lib/push';
import { useMode } from '@/lib/useMode';

// Show notifications while the app is open too.
Notifications.setNotificationHandler({
  handleNotification: async () => ({
    shouldShowBanner: true,
    shouldShowList: true,
    shouldPlaySound: true,
    shouldSetBadge: false,
  }),
});

/** Root navigator. Tapping a notification opens the job, email or chat it is about. */
export default function RootLayout() {
  const theme = resolveTheme(undefined, useMode().mode);

  useEffect(() => {
    const subscription = Notifications.addNotificationResponseReceivedListener((response) => {
      const to = routeFor(response.notification.request.content.data as Record<string, unknown>);
      if (to) router.push(to as never);
    });
    return () => subscription.remove();
  }, []);

  return (
    <>
      <StatusBar style="light" />
      <Stack
        screenOptions={{
          headerStyle: { backgroundColor: '#0A1424' },
          headerTintColor: theme.colors.brandContrast,
          contentStyle: { backgroundColor: theme.colors.background },
        }}
      >
        <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
      </Stack>
    </>
  );
}

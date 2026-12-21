import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { resolveTheme } from '@/lib/theme';

/** Root navigator. Company branding is applied here once sign-in exists (Sprint 3–4). */
export default function RootLayout() {
  const theme = resolveTheme();
  return (
    <>
      <StatusBar style="light" />
      <Stack
        screenOptions={{
          headerStyle: { backgroundColor: '#0A1424' },
          headerTintColor: theme.colors.brandContrast,
          contentStyle: { backgroundColor: theme.colors.background },
        }}
      />
    </>
  );
}

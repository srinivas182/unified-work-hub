import { Stack } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';
import { t } from '@uwh/i18n';
import { resolveTheme } from '@/lib/theme';
import { StatusBadge } from '@/components/StatusBadge';

/** "My work" home screen. Jobs arrive in Sprint 7; for now it shows the empty state. */
export default function MyWorkScreen() {
  const theme = resolveTheme();
  return (
    <View style={[css.screen, { backgroundColor: theme.colors.background }]}>
      <Stack.Screen options={{ title: t('nav.myWork') }} />
      <View
        style={[
          css.card,
          { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
        ]}
      >
        <Text style={[css.title, { color: theme.colors.text }]}>{"You're all caught up"}</Text>
        <Text style={[css.body, { color: theme.colors.textMuted }]}>{t('empty.myWork')}</Text>
        <StatusBadge status="on_track" />
      </View>
    </View>
  );
}

const css = StyleSheet.create({
  screen: { flex: 1, padding: 16 },
  card: { borderWidth: 1, borderRadius: 14, padding: 20, gap: 10 },
  title: { fontSize: 18, fontWeight: '700' },
  body: { fontSize: 15, lineHeight: 22 },
});

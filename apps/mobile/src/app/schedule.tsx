import { useEffect, useState } from 'react';
import { router, Stack } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text } from 'react-native';
import { resolveTheme } from '@/lib/theme';
import { clientFor, session } from '@/lib/api';
import { mySchedule, type Item } from '@/lib/schedule';

/** My next seven days. Tapping something on a job opens the job. */
export default function ScheduleScreen() {
  const theme = resolveTheme();
  const [items, setItems] = useState<Item[] | null>(null);

  useEffect(() => {
    void (async () => {
      const host = await session.workspaceHost();
      if (host) setItems(await mySchedule(clientFor(host)));
    })();
  }, []);

  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.screen}
    >
      <Stack.Screen options={{ title: 'My schedule' }} />
      {items === null ? <Text style={{ color: theme.colors.textMuted }}>Loading…</Text> : null}
      {items?.length === 0 ? (
        <Text style={{ color: theme.colors.textMuted }}>Nothing booked for the next week.</Text>
      ) : null}
      {items?.map((i) => (
        <Pressable
          key={i.id}
          accessibilityRole="button"
          disabled={!i.jobId}
          onPress={() => i.jobId && router.push(`/jobs/${i.jobId}`)}
          style={[
            css.row,
            { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
          ]}
        >
          <Text style={{ color: theme.colors.textMuted, fontSize: 13 }}>
            {new Date(i.at).toLocaleString('en-ZA', {
              weekday: 'short',
              day: 'numeric',
              month: 'short',
              hour: '2-digit',
              minute: '2-digit',
            })}
          </Text>
          <Text style={[css.title, { color: theme.colors.text }]}>{i.title}</Text>
          {i.detail ? <Text style={{ color: theme.colors.textMuted }}>{i.detail}</Text> : null}
        </Pressable>
      ))}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  screen: { padding: 16, gap: 8 },
  row: { borderWidth: 1, borderRadius: 12, padding: 14, gap: 2, minHeight: 44 },
  title: { fontSize: 16, fontWeight: '600' },
});

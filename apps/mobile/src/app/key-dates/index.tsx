import { useCallback, useState } from 'react';
import { EmptyState } from '@/components/EmptyState';
import { Glance } from '@/components/Glance';
import { Stack, useFocusEffect } from 'expo-router';
import { Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { clientFor, session } from '@/lib/api';
import { markDone, myKeyDates, whenWords, type KeyDateRow } from '@/lib/keyDates';
import { shortDate } from '@/lib/leave';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

/** My key dates on the phone (Sprint 27A): what's due, and done with one tap. */
export default function KeyDatesScreen() {
  const theme = resolveTheme(undefined, useMode().mode);
  const [rows, setRows] = useState<KeyDateRow[]>([]);
  const [loading, setLoading] = useState(true);
  const load = useCallback(async () => {
    const host = await session.workspaceHost();
    if (host) setRows(await myKeyDates(clientFor(host)));
    setLoading(false);
  }, []);
  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );
  async function done(id: string) {
    const host = await session.workspaceHost();
    if (host && (await markDone(clientFor(host), id))) setRows((r) => r.filter((x) => x.id !== id));
  }
  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.page}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={() => void load()} />}
    >
      <Stack.Screen options={{ title: 'Key dates' }} />
      <Glance module="keydates" theme={theme} />
      {rows.length === 0 && !loading ? (
        <EmptyState
          icon="alarm-outline"
          title="Nothing due next month"
          text="Court dates, filings and SARS deadlines on your jobs show here."
          theme={theme}
          good
        />
      ) : null}
      {rows.map((d) => (
        <View
          key={d.id}
          style={[
            css.card,
            {
              backgroundColor: theme.colors.surface,
              borderColor: d.days < 0 ? '#dc2626' : theme.colors.border,
            },
          ]}
        >
          <View style={{ flex: 1 }}>
            <Text style={[css.label, { color: theme.colors.text }]}>{d.label}</Text>
            <Text
              style={{
                color: d.days < 0 ? '#b91c1c' : d.days <= 3 ? '#92400e' : theme.colors.textMuted,
                fontWeight: d.days <= 3 ? '700' : '400',
              }}
            >
              {shortDate(d.due_on)} · {whenWords(d.days)}
            </Text>
            {d.job ? (
              <Text style={{ color: theme.colors.textMuted, fontSize: 13 }}>
                {d.job.reference} {d.job.title}
              </Text>
            ) : null}
          </View>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={`Mark ${d.label} done`}
            onPress={() => void done(d.id)}
            style={[css.button, { borderColor: theme.colors.border }]}
          >
            <Text style={{ color: theme.colors.text, fontWeight: '600' }}>Done</Text>
          </Pressable>
        </View>
      ))}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 10 },
  card: {
    borderWidth: 1,
    borderRadius: 12,
    padding: 14,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  label: { fontSize: 16, fontWeight: '700' },
  button: {
    borderWidth: 1,
    borderRadius: 999,
    minHeight: 44,
    paddingHorizontal: 16,
    justifyContent: 'center',
  },
});

import { useCallback, useState } from 'react';
import { Glance } from '@/components/Glance';
import { Stack, router, useFocusEffect } from 'expo-router';
import { Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import { clientFor, session } from '@/lib/api';
import { expenseCompany } from '@/lib/expenses';
import { checksOffline, type DueCheck } from '@/lib/offline';
import { useOutboxSync } from '@/lib/sync';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

/** Checks due now (Sprint 44A): opens with no signal from the last saved copy. */
export default function ChecksScreen() {
  const theme = resolveTheme(undefined, useMode().mode);
  const [checks, setChecks] = useState<DueCheck[]>([]);
  const [offline, setOffline] = useState(false);
  const [loading, setLoading] = useState(true);
  const sync = useOutboxSync();

  const load = useCallback(async () => {
    const host = await session.workspaceHost();
    if (host) {
      const api = clientFor(host);
      const company = await expenseCompany(api, 'compliance');
      if (company) {
        const r = await checksOffline(api, company.id);
        setChecks(r.checks);
        setOffline(r.offline);
      }
    }
    setLoading(false);
  }, []);

  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );

  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.page}
      refreshControl={
        <RefreshControl
          refreshing={loading}
          onRefresh={() => {
            setLoading(true);
            void load();
          }}
        />
      }
    >
      <Stack.Screen options={{ title: 'Checks' }} />
      <Glance module="compliance" theme={theme} />
      {offline ? (
        <Text
          style={[
            css.banner,
            { backgroundColor: theme.colors.surface, color: theme.colors.textMuted },
          ]}
        >
          No signal. These are the checks saved on your phone; what you do is sent when you’re back
          online.
        </Text>
      ) : null}
      {sync.waiting > 0 ? (
        <Pressable
          accessibilityRole="button"
          onPress={() => void sync.sendNow()}
          style={[css.banner, { backgroundColor: theme.colors.surface }]}
        >
          <Text style={{ color: theme.colors.text }}>
            {sync.waiting} waiting to send. {sync.sending ? 'Sending…' : 'Tap to send now.'}
          </Text>
        </Pressable>
      ) : null}
      {!loading && checks.length === 0 ? (
        <View style={[css.empty, { borderColor: theme.colors.border }]}>
          <Ionicons name="checkmark-circle-outline" size={40} color={theme.colors.success} />
          <Text style={{ color: theme.colors.text, fontWeight: '600' }}>Nothing due right now</Text>
        </View>
      ) : null}
      {checks.map((c) => (
        <Pressable
          key={c.id}
          accessibilityRole="button"
          accessibilityLabel={`${c.name}, ${c.items.length} things to check`}
          onPress={() => router.push({ pathname: '/compliance/[id]', params: { id: c.id } })}
          style={[
            css.card,
            {
              backgroundColor: theme.colors.surface,
              borderColor: c.late ? theme.colors.warning : theme.colors.border,
            },
          ]}
        >
          <View style={{ flex: 1 }}>
            <Text style={[css.title, { color: theme.colors.text }]}>{c.name}</Text>
            <Text style={{ color: theme.colors.textMuted }}>
              {[c.place, `${c.items.length} things`, c.late ? `late, do by ${c.until}` : null]
                .filter(Boolean)
                .join(' · ')}
            </Text>
          </View>
          <Ionicons name="chevron-forward" size={20} color={theme.colors.textMuted} />
        </Pressable>
      ))}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 10 },
  banner: { padding: 12, borderRadius: 10 },
  empty: {
    borderWidth: 1,
    borderStyle: 'dashed',
    borderRadius: 12,
    padding: 24,
    alignItems: 'center',
    gap: 6,
  },
  card: {
    borderWidth: 1,
    borderRadius: 12,
    padding: 14,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    minHeight: 64,
  },
  title: { fontSize: 16, fontWeight: '600' },
});

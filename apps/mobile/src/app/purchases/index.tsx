import { useCallback, useEffect, useState } from 'react';
import { Glance } from '@/components/Glance';
import { Stack, router, useFocusEffect } from 'expo-router';
import { Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import { clientFor, session } from '@/lib/api';
import { askCompanies, myRequests, statusWords, type MyRequest } from '@/lib/purchasing';
import { rands } from '@/lib/sales';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

/** What I asked to buy, and where each one has got to (Sprint 23A). */
export default function MyPurchasesScreen() {
  const theme = resolveTheme(undefined, useMode().mode);
  const [rows, setRows] = useState<MyRequest[]>([]);
  const [loading, setLoading] = useState(true);

  const load = useCallback(async () => {
    const host = await session.workspaceHost();
    if (host) {
      const api = clientFor(host);
      const company = (await askCompanies(api))[0];
      setRows(company ? await myRequests(api, company.id) : []);
    }
    setLoading(false);
  }, []);

  useEffect(() => {
    void (async () => {
      await load();
    })();
  }, [load]);
  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );

  const colour = (s: MyRequest['status']) =>
    s === 'approved' || s === 'ordered'
      ? theme.colors.success
      : s === 'declined'
        ? theme.colors.danger
        : s === 'awaiting_approval'
          ? theme.colors.warning
          : theme.colors.textMuted;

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
      <Stack.Screen options={{ title: 'Purchases' }} />
      <Glance module="purchasing" theme={theme} />
      <Pressable
        accessibilityRole="button"
        onPress={() => router.push('/purchases/new')}
        style={[css.ask, { backgroundColor: theme.colors.brand }]}
      >
        <Ionicons name="camera-outline" size={22} color={theme.colors.brandContrast} />
        <Text style={{ color: theme.colors.brandContrast, fontWeight: '700', fontSize: 16 }}>
          Ask to buy something
        </Text>
      </Pressable>
      {!loading && rows.length === 0 ? (
        <View style={[css.empty, { borderColor: theme.colors.border }]}>
          <Text style={{ color: theme.colors.text, fontWeight: '600' }}>Nothing asked for yet</Text>
          <Text style={{ color: theme.colors.textMuted, textAlign: 'center' }}>
            Take a photo of what you need. It goes to the right person for approval.
          </Text>
        </View>
      ) : null}
      {rows.map((r) => (
        <View
          key={r.id}
          accessible
          accessibilityLabel={`${r.title}, ${rands(r.total_minor)}, ${statusWords[r.status]}`}
          style={[
            css.card,
            { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
          ]}
        >
          <View style={css.row}>
            <Text style={[css.title, { color: theme.colors.text }]} numberOfLines={2}>
              {r.title}
            </Text>
            <Text style={{ color: theme.colors.text, fontWeight: '700' }}>
              {rands(r.total_minor)}
            </Text>
          </View>
          <View style={css.row}>
            <Text style={{ color: colour(r.status), fontWeight: '600' }}>
              {statusWords[r.status]}
              {r.order_number ? ` · ${r.order_number}` : ''}
            </Text>
            <Text style={{ color: theme.colors.textMuted }}>{r.number}</Text>
          </View>
        </View>
      ))}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 10 },
  ask: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    minHeight: 52,
    borderRadius: 12,
  },
  empty: {
    borderWidth: 1,
    borderStyle: 'dashed',
    borderRadius: 12,
    padding: 24,
    alignItems: 'center',
    gap: 6,
  },
  card: { borderWidth: 1, borderRadius: 12, padding: 14, gap: 6 },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  title: { flex: 1, fontSize: 16, fontWeight: '600' },
});

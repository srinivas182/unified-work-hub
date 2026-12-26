import { useCallback, useEffect, useState } from 'react';
import { Glance } from '@/components/Glance';
import { Stack, router } from 'expo-router';
import { Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import { clientFor, session } from '@/lib/api';
import { myDeals, rands, type MyDeal } from '@/lib/sales';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

/**
 * My deals on the phone (Sprint 21E): quiet ones first, each with its value
 * and stage. Tap one to move it or log a visit by voice.
 */
export default function MyDealsScreen() {
  const theme = resolveTheme(undefined, useMode().mode);
  const [deals, setDeals] = useState<MyDeal[]>([]);
  const [loading, setLoading] = useState(true);

  const load = useCallback(async () => {
    const host = await session.workspaceHost();
    if (host) setDeals((await myDeals(clientFor(host))).deals);
    setLoading(false);
  }, []);

  useEffect(() => {
    void (async () => {
      await load();
    })();
  }, [load]);

  const total = deals.reduce((s, d) => s + d.value_minor, 0);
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
      <Stack.Screen options={{ title: 'My deals' }} />
      <Glance module="sales" theme={theme} />
      <Text style={[css.summary, { color: theme.colors.textMuted }]}>
        {deals.length} open · {rands(total)}
      </Text>
      {!loading && deals.length === 0 ? (
        <View style={[css.empty, { borderColor: theme.colors.border }]}>
          <Ionicons name="trending-up-outline" size={36} color={theme.colors.brand} />
          <Text style={{ color: theme.colors.text, fontWeight: '600' }}>No open deals</Text>
          <Text style={{ color: theme.colors.textMuted, textAlign: 'center' }}>
            Deals you own show here. Turn a WhatsApp into a lead from the inbox.
          </Text>
        </View>
      ) : null}
      {deals.map((d) => (
        <Pressable
          key={d.id}
          accessibilityRole="button"
          accessibilityLabel={`${d.title}, ${rands(d.value_minor)}, ${d.stage_name ?? ''}${d.stuck ? `, quiet ${d.days_quiet} days` : ''}`}
          onPress={() => router.push({ pathname: '/sales/[id]', params: { id: d.id } })}
          style={[
            css.card,
            {
              backgroundColor: theme.colors.surface,
              borderColor: d.stuck ? theme.colors.warning : theme.colors.border,
              borderWidth: d.stuck ? 2 : 1,
            },
          ]}
        >
          <View style={css.row}>
            <Text style={[css.title, { color: theme.colors.text }]} numberOfLines={2}>
              {d.title}
            </Text>
            <Text style={[css.value, { color: theme.colors.text }]}>{rands(d.value_minor)}</Text>
          </View>
          {d.client ? <Text style={{ color: theme.colors.textMuted }}>{d.client.name}</Text> : null}
          <View style={css.row}>
            <Text style={[css.stage, { color: theme.colors.brand }]}>{d.stage_name}</Text>
            <Text
              style={{
                color: d.stuck ? theme.colors.warning : theme.colors.textMuted,
                fontWeight: d.stuck ? '700' : '400',
              }}
            >
              {d.stuck ? `▲ Quiet ${d.days_quiet} days` : `${d.days_in_stage} days here`}
            </Text>
          </View>
        </Pressable>
      ))}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 10 },
  summary: { fontSize: 14 },
  empty: {
    borderWidth: 1,
    borderStyle: 'dashed',
    borderRadius: 12,
    padding: 24,
    alignItems: 'center',
    gap: 6,
  },
  card: { borderRadius: 12, padding: 14, gap: 6 },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  title: { flex: 1, fontSize: 16, fontWeight: '600' },
  value: { fontSize: 16, fontWeight: '700' },
  stage: { fontWeight: '600' },
});

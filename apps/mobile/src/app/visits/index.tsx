import { useCallback, useState } from 'react';
import { EmptyState } from '@/components/EmptyState';
import { Glance } from '@/components/Glance';
import { router, Stack, useFocusEffect } from 'expo-router';
import Ionicons from '@expo/vector-icons/Ionicons';
import {
  Linking,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { clientFor, session } from '@/lib/api';
import { clock, stepWords, todayIso, type MyVisit } from '@/lib/field';
import { visitsOffline } from '@/lib/offline';
import { useOutboxSync } from '@/lib/sync';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

const tone = {
  planned: undefined,
  on_the_way: '#0369a1',
  on_site: '#b45309',
  done: '#047857',
  not_done: '#b91c1c',
} as const;

/** My visits for the day, in order (Sprint 42B): where, when, who to ask for, one tap to navigate or call. */
export default function MyVisitsScreen() {
  const theme = resolveTheme(undefined, useMode().mode);
  const c = theme.colors;
  const [day, setDay] = useState(0);
  const [rows, setRows] = useState<MyVisit[]>([]);
  const [loading, setLoading] = useState(true);
  const [savedAt, setSavedAt] = useState<string | null>(null);
  const sync = useOutboxSync();
  const { sendNow } = sync;
  const load = useCallback(async () => {
    setLoading(true);
    const host = await session.workspaceHost();
    if (host) {
      await sendNow();
      const r = await visitsOffline(clientFor(host), todayIso(day));
      setRows(r.visits);
      setSavedAt(r.offline ? r.savedAt : null);
    }
    setLoading(false);
  }, [day, sendNow]);
  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );
  const open = rows.filter((v) => v.status !== 'done' && v.status !== 'not_done');
  const next = open[0];

  return (
    <ScrollView
      style={{ backgroundColor: c.background }}
      contentContainerStyle={css.page}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={() => void load()} />}
    >
      <Stack.Screen options={{ title: 'My visits' }} />
      <Glance module="field" theme={theme} />
      {savedAt !== null ? (
        <View style={[css.banner, { backgroundColor: '#fef3c7', borderColor: '#f59e0b' }]}>
          <Ionicons name="cloud-offline-outline" size={18} color="#92400e" />
          <Text style={{ color: '#92400e', flex: 1 }}>
            No signal. Showing your visits as of {clock(savedAt)}; everything you do is kept and
            sent later.
          </Text>
        </View>
      ) : null}
      {sync.waiting > 0 ? (
        <View style={[css.banner, { backgroundColor: c.surface, borderColor: c.border }]}>
          <Ionicons name="time-outline" size={18} color={c.textMuted} />
          <Text style={{ color: c.text, flex: 1 }}>
            {sync.waiting} {sync.waiting === 1 ? 'change waits' : 'changes wait'} to be sent.
          </Text>
          <Pressable
            accessibilityRole="button"
            disabled={sync.sending}
            onPress={() => void sync.sendNow()}
            hitSlop={8}
          >
            <Text style={{ color: c.brand, fontWeight: '700' }}>
              {sync.sending ? 'Sending…' : 'Send now'}
            </Text>
          </Pressable>
        </View>
      ) : null}
      {sync.message ? (
        <Text accessibilityRole="alert" style={{ color: c.text }}>
          {sync.message}
        </Text>
      ) : null}
      <View style={css.toggle}>
        {[0, 1].map((d) => (
          <Pressable
            key={d}
            accessibilityRole="tab"
            accessibilityState={{ selected: day === d }}
            onPress={() => setDay(d)}
            style={[
              css.tab,
              {
                backgroundColor: day === d ? c.brand : c.surface,
                borderColor: day === d ? c.brand : c.border,
              },
            ]}
          >
            <Text style={{ color: day === d ? c.brandContrast : c.text, fontWeight: '700' }}>
              {d === 0 ? 'Today' : 'Tomorrow'}
            </Text>
          </Pressable>
        ))}
      </View>
      {rows.length === 0 && !loading ? (
        <EmptyState
          icon="location-outline"
          title={`No visits ${day === 0 ? 'today' : 'tomorrow'}`}
          text="New ones show here as soon as they’re booked."
          theme={theme}
        />
      ) : null}
      {rows.length > 0 ? (
        <Text style={{ color: c.textMuted }}>
          {open.length === 0
            ? 'All done for the day.'
            : `${open.length} to go${next?.starts_at ? `, next at ${clock(next.starts_at)}` : ''}`}
        </Text>
      ) : null}
      {rows.map((v) => (
        <Pressable
          key={v.id}
          accessibilityRole="button"
          onPress={() => router.push(`/visits/${v.id}`)}
          style={[
            css.card,
            {
              backgroundColor: c.surface,
              borderColor: v.late ? '#dc2626' : v.id === next?.id ? c.brand : c.border,
              borderWidth: v.id === next?.id ? 2 : 1,
            },
          ]}
        >
          <View style={css.row}>
            <Text style={{ color: c.text, fontSize: 20, fontWeight: '700', width: 64 }}>
              {v.starts_at ? clock(v.starts_at) : '—'}
            </Text>
            <View style={{ flex: 1, gap: 2 }}>
              <Text style={{ color: c.text, fontWeight: '700' }}>
                {v.job?.reference} {v.job?.title}
              </Text>
              {v.address ? <Text style={{ color: c.textMuted }}>{v.address}</Text> : null}
              <Text
                style={{
                  color: v.late ? '#b91c1c' : (tone[v.status] ?? c.textMuted),
                  fontWeight: v.status === 'planned' && !v.late ? '400' : '700',
                }}
              >
                {v.late ? 'Running late' : stepWords[v.status]}
                {v.contact_name ? `  ·  Ask for ${v.contact_name}` : ''}
              </Text>
            </View>
          </View>
          {v.status !== 'done' && v.status !== 'not_done' ? (
            <View style={css.row}>
              {v.maps_url ? (
                <Pressable
                  accessibilityRole="link"
                  accessibilityLabel={`Navigate to ${v.address ?? 'the site'}`}
                  onPress={() => void Linking.openURL(v.maps_url!)}
                  style={[css.small, { borderColor: c.border }]}
                >
                  <Ionicons name="navigate-outline" size={18} color={c.text} />
                  <Text style={{ color: c.text, fontWeight: '600' }}>Navigate</Text>
                </Pressable>
              ) : null}
              {v.contact_phone ? (
                <Pressable
                  accessibilityRole="link"
                  accessibilityLabel={`Call ${v.contact_name ?? 'the client'}`}
                  onPress={() =>
                    void Linking.openURL(`tel:${v.contact_phone!.replace(/[^+0-9]/g, '')}`)
                  }
                  style={[css.small, { borderColor: c.border }]}
                >
                  <Ionicons name="call-outline" size={18} color={c.text} />
                  <Text style={{ color: c.text, fontWeight: '600' }}>Call</Text>
                </Pressable>
              ) : null}
            </View>
          ) : null}
        </Pressable>
      ))}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 10 },
  toggle: { flexDirection: 'row', gap: 8 },
  banner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    borderWidth: 1,
    borderRadius: 10,
    padding: 10,
  },
  tab: {
    flex: 1,
    minHeight: 44,
    borderWidth: 1,
    borderRadius: 22,
    alignItems: 'center',
    justifyContent: 'center',
  },
  card: { borderRadius: 12, padding: 14, gap: 10 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  small: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    minHeight: 44,
    paddingHorizontal: 14,
    borderWidth: 1,
    borderRadius: 10,
  },
});

import { useCallback, useState } from 'react';
import { EmptyState } from '@/components/EmptyState';
import { Glance } from '@/components/Glance';
import { Stack, router, useFocusEffect } from 'expo-router';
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
import { flush, myRunOffline, type RunStop } from '@/lib/offline';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

function time(iso: string | null): string {
  return iso
    ? new Date(iso).toLocaleTimeString('en-ZA', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: 'Africa/Johannesburg',
      })
    : '';
}

/**
 * My run today (Sprint 28B): stops in order, navigate and call with one tap,
 * proof at each stop. Saved on the phone, so it opens with no signal.
 */
export default function RunScreen() {
  const theme = resolveTheme(undefined, useMode().mode);
  const [stops, setStops] = useState<RunStop[]>([]);
  const [offline, setOffline] = useState(false);
  const [loading, setLoading] = useState(true);
  const load = useCallback(async () => {
    const host = await session.workspaceHost();
    if (host) {
      const api = clientFor(host);
      await flush(api);
      const r = await myRunOffline(api);
      setStops(r.run?.stops ?? []);
      setOffline(r.offline);
    }
    setLoading(false);
  }, []);
  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );
  const next = stops.find((s) => s.status === 'pending' || s.status === 'arrived');
  const done = stops.filter((s) => s.status === 'done').length;
  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.page}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={() => void load()} />}
    >
      <Stack.Screen options={{ title: 'My run' }} />
      <Glance module="delivery" theme={theme} title="Today at a glance" />
      {stops.length > 0 || offline ? (
        <Text style={{ color: theme.colors.textMuted }}>
          {done} of {stops.length} done{offline ? ' · no signal: showing the saved run' : ''}
        </Text>
      ) : null}
      {stops.length === 0 && !loading ? (
        <EmptyState
          icon="car-outline"
          title="No stops for you today"
          text="Your dispatcher adds them; they show here, also with no signal."
          theme={theme}
        />
      ) : null}
      {stops.map((s, i) => {
        const isNext = s.id === next?.id;
        const window = s.window_from
          ? `${time(s.window_from)}${s.window_to ? `–${time(s.window_to)}` : ''}`
          : '';
        return (
          <View
            key={s.id}
            style={[
              css.card,
              {
                backgroundColor: theme.colors.surface,
                borderColor: isNext ? theme.colors.brand : theme.colors.border,
                opacity: s.status === 'done' ? 0.6 : 1,
              },
            ]}
          >
            <View style={css.row}>
              <Text
                style={[
                  css.num,
                  { backgroundColor: s.status === 'done' ? '#059669' : theme.colors.brand },
                ]}
              >
                {s.status === 'done' ? '✓' : i + 1}
              </Text>
              <View style={{ flex: 1 }}>
                <Text style={[css.title, { color: theme.colors.text }]}>
                  {s.kind === 'collect' ? 'Collect' : 'Deliver'}
                  {s.place ? ` · ${s.place}` : ''}
                </Text>
                <Text style={{ color: theme.colors.text }}>{s.address}</Text>
                <Text style={{ color: theme.colors.textMuted }}>
                  {[window, s.contact_name, s.status === 'failed' ? 'Couldn’t do' : null]
                    .filter(Boolean)
                    .join(' · ')}
                </Text>
              </View>
            </View>
            {s.status !== 'done' && s.status !== 'failed' ? (
              <View style={css.row}>
                <Pressable
                  accessibilityRole="button"
                  accessibilityLabel={`Navigate to ${s.address}`}
                  style={[css.button, { borderColor: theme.colors.border }]}
                  onPress={() =>
                    void Linking.openURL(
                      `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(s.address)}`,
                    )
                  }
                >
                  <Text style={{ color: theme.colors.text, fontWeight: '600' }}>Navigate</Text>
                </Pressable>
                {s.contact_phone ? (
                  <Pressable
                    accessibilityRole="button"
                    accessibilityLabel={`Call ${s.contact_name ?? 'the contact'}`}
                    style={[css.button, { borderColor: theme.colors.border }]}
                    onPress={() => void Linking.openURL(`tel:${s.contact_phone}`)}
                  >
                    <Text style={{ color: theme.colors.text, fontWeight: '600' }}>Call</Text>
                  </Pressable>
                ) : null}
                <Pressable
                  accessibilityRole="button"
                  style={[
                    css.button,
                    { backgroundColor: theme.colors.brand, borderColor: theme.colors.brand },
                  ]}
                  onPress={() =>
                    router.push({
                      pathname: '/run/[id]',
                      params: {
                        id: s.id,
                        kind: s.kind,
                        address: s.address,
                        company: s.company_id ?? '',
                      },
                    })
                  }
                >
                  <Text style={{ color: '#fff', fontWeight: '700' }}>
                    {s.kind === 'collect' ? 'Collected' : 'Delivered'}
                  </Text>
                </Pressable>
              </View>
            ) : null}
          </View>
        );
      })}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 12 },
  card: { borderWidth: 1.5, borderRadius: 12, padding: 12, gap: 10 },
  row: { flexDirection: 'row', gap: 8, alignItems: 'flex-start' },
  num: {
    width: 28,
    height: 28,
    borderRadius: 14,
    color: '#fff',
    textAlign: 'center',
    lineHeight: 28,
    fontWeight: '700',
    overflow: 'hidden',
  },
  title: { fontSize: 16, fontWeight: '700' },
  button: {
    flex: 1,
    minHeight: 44,
    borderWidth: 1,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
  },
});

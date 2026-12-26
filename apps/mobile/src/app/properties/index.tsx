import { useCallback, useState } from 'react';
import { EmptyState } from '@/components/EmptyState';
import { Glance } from '@/components/Glance';
import { Stack, router, useFocusEffect } from 'expo-router';
import { Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { clientFor, session } from '@/lib/api';
import { inspectionTemplate } from '@/lib/offline';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

interface Unit {
  id: string;
  name: string;
  lease: { id: string; tenant_name: string; ends_on: string } | null;
  open_repairs: number;
}

/**
 * Units on the phone (Sprint 28A): start an ingoing or outgoing inspection.
 * Opening one here saves it on the phone, so it works in a unit with no signal.
 */
export default function PropertiesScreen() {
  const theme = resolveTheme(undefined, useMode().mode);
  const [units, setUnits] = useState<Unit[]>([]);
  const [loading, setLoading] = useState(true);
  const [note, setNote] = useState<string | null>(null);
  const load = useCallback(async () => {
    const host = await session.workspaceHost();
    if (host) {
      try {
        const r = await clientFor(host).GET('/property/units' as never, {} as never);
        const data = (r as { data?: { data: { units: Unit[] } } }).data;
        if (data) setUnits(data.data.units);
      } catch {
        setNote('No signal: open a unit you opened before, or try again when you’re online.');
      }
    }
    setLoading(false);
  }, []);
  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );
  async function start(unit: Unit, kind: 'ingoing' | 'outgoing') {
    const host = await session.workspaceHost();
    if (!host || !unit.lease) return;
    const r = await inspectionTemplate(clientFor(host), unit.lease.id, kind);
    if (!r.template) {
      setNote('Open this inspection once with signal; then it works anywhere.');
      return;
    }
    router.push({ pathname: '/inspection/[lease]', params: { lease: unit.lease.id, kind } });
  }
  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.page}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={() => void load()} />}
    >
      <Stack.Screen options={{ title: 'Properties' }} />
      <Glance module="property" theme={theme} />
      {note ? <Text style={{ color: '#92400e' }}>{note}</Text> : null}
      {units.map((u) => (
        <View
          key={u.id}
          style={[
            css.card,
            { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
          ]}
        >
          <Text style={[css.title, { color: theme.colors.text }]}>{u.name}</Text>
          <Text style={{ color: theme.colors.textMuted }}>
            {u.lease ? `${u.lease.tenant_name} · lease ends ${u.lease.ends_on}` : 'Vacant'}
          </Text>
          {u.lease ? (
            <View style={css.row}>
              {(['ingoing', 'outgoing'] as const).map((k) => (
                <Pressable
                  key={k}
                  accessibilityRole="button"
                  accessibilityLabel={`${k === 'ingoing' ? 'Ingoing' : 'Outgoing'} inspection of ${u.name}`}
                  onPress={() => void start(u, k)}
                  style={[css.button, { borderColor: theme.colors.brand }]}
                >
                  <Text style={{ color: theme.colors.brand, fontWeight: '700' }}>
                    {k === 'ingoing' ? 'Ingoing' : 'Outgoing'}
                  </Text>
                </Pressable>
              ))}
            </View>
          ) : null}
        </View>
      ))}
      {units.length === 0 && !loading ? (
        <EmptyState
          icon="business-outline"
          title="No units yet"
          text="Add your buildings and units on the web; inspections then work here."
          theme={theme}
        />
      ) : null}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 12 },
  card: { borderWidth: 1, borderRadius: 12, padding: 14, gap: 6 },
  title: { fontSize: 17, fontWeight: '700' },
  row: { flexDirection: 'row', gap: 8, marginTop: 6 },
  button: {
    flex: 1,
    minHeight: 44,
    borderWidth: 1.5,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
  },
});

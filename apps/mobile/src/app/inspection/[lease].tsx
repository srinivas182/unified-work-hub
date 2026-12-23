import { useEffect, useState } from 'react';
import { Stack, router, useLocalSearchParams } from 'expo-router';
import * as ImagePicker from 'expo-image-picker';
import {
  Image,
  Pressable,
  ScrollView,
  StyleSheet,
  Switch,
  Text,
  TextInput,
  View,
} from 'react-native';
import { clientFor, session } from '@/lib/api';
import {
  inspectionTemplate,
  saveInspection,
  type InspectionDraft,
  type InspectionTemplate,
} from '@/lib/offline';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

const CONDITIONS = [
  ['good', 'Good', '#059669'],
  ['fair', 'Fair', '#0284c7'],
  ['poor', 'Poor', '#d97706'],
  ['broken', 'Broken', '#dc2626'],
] as const;

const label = (c: string | null | undefined) =>
  CONDITIONS.find((x) => x[0] === c)?.[1] ?? 'Not checked';

/**
 * An inspection on the phone, in one visit (Sprint 28A): a room at a time, a
 * tap per item, a note and a photo where it isn't good; at move-out each item
 * shows the move-in finding. The agent and the tenant sign on this phone.
 * With no signal it's kept and sent once when there is.
 */
export default function InspectionScreen() {
  const { lease, kind } = useLocalSearchParams<{ lease: string; kind: 'ingoing' | 'outgoing' }>();
  const theme = resolveTheme(undefined, useMode().mode);
  const [t, setT] = useState<InspectionTemplate | null>(null);
  const [rooms, setRooms] = useState<InspectionDraft['rooms']>([]);
  const [ix, setIx] = useState(0);
  const [signing, setSigning] = useState(false);
  const [tenant, setTenant] = useState('');
  const [agree, setAgree] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    void (async () => {
      const host = await session.workspaceHost();
      if (!host || !lease) return;
      const r = await inspectionTemplate(clientFor(host), lease, kind ?? 'ingoing');
      if (r.template) {
        setT(r.template);
        setTenant(r.template.lease.tenant_name);
        setRooms(
          r.template.rooms.map((room) => ({
            name: room.name,
            items: room.items.map((i) => ({
              name: i.name,
              condition: null,
              note: null,
              photos: [],
            })),
          })),
        );
      }
    })();
  }, [lease, kind]);

  function set(ii: number, patch: Partial<InspectionDraft['rooms'][number]['items'][number]>) {
    setRooms((rs) =>
      rs.map((r, ri) =>
        ri === ix
          ? { ...r, items: r.items.map((it, j) => (j === ii ? { ...it, ...patch } : it)) }
          : r,
      ),
    );
  }
  async function snap(ii: number) {
    const allowed = await ImagePicker.requestCameraPermissionsAsync();
    const picked = allowed.granted
      ? await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 0.6 })
      : await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.6 });
    const a = picked.canceled ? undefined : picked.assets[0];
    const item = rooms[ix]?.items[ii];
    if (a && item)
      set(ii, {
        photos: [
          ...item.photos,
          {
            uri: a.uri,
            name: a.fileName ?? `photo-${Date.now()}.jpg`,
            type: a.mimeType ?? 'image/jpeg',
          },
        ].slice(0, 8),
      });
  }
  async function save() {
    const host = await session.workspaceHost();
    if (!host || !lease || !t) return;
    setBusy(true);
    const r = await saveInspection(clientFor(host), lease, {
      kind: kind ?? 'ingoing',
      unit: t.unit ?? 'the unit',
      rooms,
      sign: true,
      tenantName: tenant.trim() || null,
    });
    setBusy(false);
    if (r.error) {
      setMessage(r.error);
      return;
    }
    setMessage(
      r.queued
        ? 'No signal: saved and signed on your phone. It sends by itself when you’re back online.'
        : 'Signed by you both. The report is on the unit.',
    );
    setTimeout(() => router.back(), 1500);
  }

  if (!t) return <Text style={{ padding: 16, color: theme.colors.textMuted }}>Opening…</Text>;
  const room = rooms[ix];
  const done = rooms.reduce((n, r) => n + r.items.filter((i) => i.condition).length, 0);
  const total = rooms.reduce((n, r) => n + r.items.length, 0);
  const wasOf = (item: string) => t.rooms[ix]?.items.find((i) => i.name === item)?.was ?? null;
  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.page}
    >
      <Stack.Screen
        options={{ title: `${kind === 'outgoing' ? 'Outgoing' : 'Ingoing'} · ${t.unit ?? ''}` }}
      />
      <Text style={{ color: theme.colors.textMuted }}>
        {done} of {total} checked
      </Text>
      {signing ? (
        <View
          style={[
            css.card,
            { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
          ]}
        >
          <Text style={[css.h, { color: theme.colors.text }]}>Sign</Text>
          {done < total ? (
            <Text style={{ color: '#b91c1c' }}>{total - done} items have no condition yet.</Text>
          ) : null}
          <Text style={{ color: theme.colors.text }}>
            You sign as the agent. The tenant signs here:
          </Text>
          <TextInput
            accessibilityLabel="Tenant’s full name"
            value={tenant}
            onChangeText={setTenant}
            style={[css.input, { borderColor: theme.colors.border, color: theme.colors.text }]}
          />
          <View style={css.row}>
            <Switch accessibilityLabel="The tenant agrees" value={agree} onValueChange={setAgree} />
            <Text style={{ flex: 1, color: theme.colors.text }}>
              The tenant checked this report and agrees it’s a true record of the unit today.
            </Text>
          </View>
          <Pressable
            accessibilityRole="button"
            disabled={busy || done < total || !agree || tenant.trim().length < 2}
            onPress={() => void save()}
            style={[
              css.primary,
              {
                backgroundColor: theme.colors.brand,
                opacity: busy || done < total || !agree ? 0.5 : 1,
              },
            ]}
          >
            <Text style={css.primaryText}>We both sign</Text>
          </Pressable>
          <Pressable accessibilityRole="button" onPress={() => setSigning(false)}>
            <Text style={{ color: theme.colors.brand, textAlign: 'center', padding: 8 }}>
              Back to the rooms
            </Text>
          </Pressable>
          {message ? <Text style={{ color: theme.colors.text }}>{message}</Text> : null}
        </View>
      ) : room ? (
        <>
          <ScrollView
            horizontal
            showsHorizontalScrollIndicator={false}
            contentContainerStyle={css.row}
          >
            {rooms.map((r, i) => (
              <Pressable
                key={r.name}
                accessibilityRole="tab"
                accessibilityState={{ selected: i === ix }}
                onPress={() => setIx(i)}
                style={[
                  css.chip,
                  { backgroundColor: i === ix ? theme.colors.brand : theme.colors.surface },
                ]}
              >
                <Text style={{ color: i === ix ? '#fff' : theme.colors.text, fontWeight: '600' }}>
                  {r.items.every((it) => it.condition) ? '✓ ' : ''}
                  {r.name}
                </Text>
              </Pressable>
            ))}
          </ScrollView>
          <Pressable
            accessibilityRole="button"
            onPress={() =>
              setRooms((rs) =>
                rs.map((r, ri) =>
                  ri === ix
                    ? {
                        ...r,
                        items: r.items.map((it) =>
                          it.condition ? it : { ...it, condition: 'good' },
                        ),
                      }
                    : r,
                ),
              )
            }
          >
            <Text style={{ color: theme.colors.brand, fontWeight: '700' }}>Mark the rest good</Text>
          </Pressable>
          {room.items.map((item, ii) => {
            const was = wasOf(item.name);
            const bad = item.condition !== null && item.condition !== 'good';
            return (
              <View
                key={item.name}
                style={[
                  css.card,
                  { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
                ]}
              >
                <Text style={[css.h, { color: theme.colors.text }]}>{item.name}</Text>
                {was ? (
                  <Text style={{ color: theme.colors.textMuted }}>
                    At move-in: {label(was.condition)}
                    {was.note ? ` · ${was.note}` : ''}
                  </Text>
                ) : null}
                <View style={css.row}>
                  {CONDITIONS.map(([key, text, color]) => (
                    <Pressable
                      key={key}
                      accessibilityRole="radio"
                      accessibilityLabel={`${item.name}: ${text}`}
                      accessibilityState={{ checked: item.condition === key }}
                      onPress={() => set(ii, { condition: key })}
                      style={[
                        css.cond,
                        {
                          backgroundColor: item.condition === key ? color : theme.colors.background,
                        },
                      ]}
                    >
                      <Text
                        style={{
                          color: item.condition === key ? '#fff' : color,
                          fontWeight: '700',
                        }}
                      >
                        {text}
                      </Text>
                    </Pressable>
                  ))}
                </View>
                {bad || item.note ? (
                  <TextInput
                    accessibilityLabel={`${item.name} note`}
                    placeholder="What’s wrong?"
                    value={item.note ?? ''}
                    onChangeText={(v) => set(ii, { note: v })}
                    style={[
                      css.input,
                      { borderColor: theme.colors.border, color: theme.colors.text },
                    ]}
                  />
                ) : null}
                <View style={css.row}>
                  {item.photos.map((p) => (
                    <Image key={p.uri} source={{ uri: p.uri }} style={css.thumb} />
                  ))}
                  <Pressable
                    accessibilityRole="button"
                    accessibilityLabel={`Photo of ${item.name}`}
                    onPress={() => void snap(ii)}
                    style={[
                      css.photo,
                      { borderColor: bad && !item.photos.length ? '#d97706' : theme.colors.border },
                    ]}
                  >
                    <Text style={{ color: theme.colors.textMuted }}>📷</Text>
                  </Pressable>
                </View>
              </View>
            );
          })}
          <Pressable
            accessibilityRole="button"
            onPress={() => (ix < rooms.length - 1 ? setIx(ix + 1) : setSigning(true))}
            style={[css.primary, { backgroundColor: theme.colors.brand }]}
          >
            <Text style={css.primaryText}>
              {ix < rooms.length - 1 ? `Next: ${rooms[ix + 1]!.name}` : 'Check and sign'}
            </Text>
          </Pressable>
        </>
      ) : null}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 12, paddingBottom: 48 },
  card: { borderWidth: 1, borderRadius: 12, padding: 12, gap: 8 },
  h: { fontSize: 16, fontWeight: '700' },
  row: { flexDirection: 'row', gap: 6, alignItems: 'center', flexWrap: 'wrap' },
  chip: { paddingHorizontal: 14, minHeight: 40, borderRadius: 20, justifyContent: 'center' },
  cond: {
    flex: 1,
    minHeight: 44,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
  },
  input: { borderWidth: 1, borderRadius: 8, minHeight: 44, paddingHorizontal: 10 },
  thumb: { width: 52, height: 52, borderRadius: 8 },
  photo: {
    width: 52,
    height: 52,
    borderRadius: 8,
    borderWidth: 1.5,
    borderStyle: 'dashed',
    alignItems: 'center',
    justifyContent: 'center',
  },
  primary: { minHeight: 52, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
  primaryText: { color: '#fff', fontWeight: '700', fontSize: 16 },
});

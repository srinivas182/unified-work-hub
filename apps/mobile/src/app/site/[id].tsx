import { useState } from 'react';
import { Stack, router, useLocalSearchParams } from 'expo-router';
import * as ImagePicker from 'expo-image-picker';
import { Image, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { clientFor, session } from '@/lib/api';
import { saveSiteLog, type PhotoFile } from '@/lib/offline';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

const WEATHER = [
  ['sunny', '☀️ Sunny'],
  ['cloudy', '☁️ Cloudy'],
  ['rain', '🌧️ Rain'],
  ['storm', '⛈️ Storm'],
  ['wind', '💨 Windy'],
  ['hot', '🥵 Hot'],
  ['cold', '🥶 Cold'],
] as const;

function today(): string {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/**
 * Today's site log on the phone (Sprint 27B): tap the weather, say what was
 * done, add photos. With no signal it's kept and sent when there is; the crew
 * comes from timesheets on the server.
 */
export default function SiteLogScreen() {
  const { id, title } = useLocalSearchParams<{ id: string; title?: string }>();
  const theme = resolveTheme(undefined, useMode().mode);
  const [weather, setWeather] = useState<string | null>(null);
  const [work, setWork] = useState('');
  const [deliveries, setDeliveries] = useState('');
  const [issues, setIssues] = useState('');
  const [photos, setPhotos] = useState<PhotoFile[]>([]);
  const [message, setMessage] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function snap() {
    const allowed = await ImagePicker.requestCameraPermissionsAsync();
    const picked = allowed.granted
      ? await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 0.6 })
      : await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.6 });
    const a = picked.canceled ? undefined : picked.assets[0];
    if (a)
      setPhotos((p) =>
        [
          ...p,
          {
            uri: a.uri,
            name: a.fileName ?? `site-${p.length + 1}.jpg`,
            type: a.mimeType ?? 'image/jpeg',
          },
        ].slice(0, 10),
      );
  }

  async function save() {
    const host = await session.workspaceHost();
    if (!host || !id) return;
    setBusy(true);
    const r = await saveSiteLog(
      clientFor(host),
      id,
      { weather, work_done: work, deliveries, issues, log_date: today() },
      photos,
    );
    setBusy(false);
    if (r.error) {
      setMessage(r.error);
      return;
    }
    setMessage(
      r.queued
        ? 'No signal: saved on your phone. It sends by itself when you’re back online.'
        : 'Saved. Thank you.',
    );
    setTimeout(() => router.back(), 1200);
  }

  const input = [
    css.input,
    {
      borderColor: theme.colors.border,
      color: theme.colors.text,
      backgroundColor: theme.colors.surface,
    },
  ];
  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.page}
      keyboardShouldPersistTaps="handled"
    >
      <Stack.Screen options={{ title: 'Site log' }} />
      {title ? <Text style={{ color: theme.colors.textMuted }}>{title}</Text> : null}
      <Text style={[css.heading, { color: theme.colors.text }]}>Weather</Text>
      <View style={css.chips}>
        {WEATHER.map(([k, label]) => (
          <Pressable
            key={k}
            accessibilityRole="radio"
            accessibilityState={{ selected: weather === k }}
            onPress={() => setWeather(k)}
            style={[
              css.chip,
              {
                borderColor: weather === k ? theme.colors.brand : theme.colors.border,
                backgroundColor: weather === k ? theme.colors.surface : 'transparent',
              },
            ]}
          >
            <Text style={{ color: theme.colors.text, fontWeight: weather === k ? '700' : '400' }}>
              {label}
            </Text>
          </Pressable>
        ))}
      </View>
      <TextInput
        value={work}
        onChangeText={setWork}
        placeholder="What was done today"
        accessibilityLabel="Work done"
        multiline
        style={[...input, { minHeight: 90 }]}
      />
      <TextInput
        value={deliveries}
        onChangeText={setDeliveries}
        placeholder="Deliveries (optional)"
        accessibilityLabel="Deliveries"
        style={input}
      />
      <TextInput
        value={issues}
        onChangeText={setIssues}
        placeholder="Problems or delays (optional)"
        accessibilityLabel="Problems or delays"
        style={input}
      />
      <View style={css.chips}>
        {photos.map((p) => (
          <Image key={p.uri} source={{ uri: p.uri }} style={css.thumb} accessibilityLabel="Photo" />
        ))}
        <Pressable
          accessibilityRole="button"
          onPress={() => void snap()}
          style={[css.chip, { borderColor: theme.colors.border }]}
        >
          <Text style={{ color: theme.colors.text }}>📷 Add a photo</Text>
        </Pressable>
      </View>
      <Pressable
        accessibilityRole="button"
        disabled={busy}
        onPress={() => void save()}
        style={[css.button, { backgroundColor: theme.colors.brand, opacity: busy ? 0.6 : 1 }]}
      >
        <Text style={css.buttonText}>{busy ? 'Saving…' : 'Save today’s log'}</Text>
      </Pressable>
      {message ? (
        <Text
          accessibilityLiveRegion="polite"
          style={{ color: theme.colors.text, fontWeight: '600' }}
        >
          {message}
        </Text>
      ) : null}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 12 },
  heading: { fontSize: 16, fontWeight: '700' },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: {
    borderWidth: 1,
    borderRadius: 999,
    paddingHorizontal: 12,
    minHeight: 44,
    justifyContent: 'center',
  },
  input: { borderWidth: 1, borderRadius: 8, minHeight: 48, paddingHorizontal: 12, fontSize: 16 },
  thumb: { width: 64, height: 64, borderRadius: 8 },
  button: { minHeight: 54, borderRadius: 10, alignItems: 'center', justifyContent: 'center' },
  buttonText: { color: '#fff', fontWeight: '700', fontSize: 17 },
});

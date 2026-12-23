import { useEffect, useState } from 'react';
import { Stack, router, useLocalSearchParams } from 'expo-router';
import * as ImagePicker from 'expo-image-picker';
import { Image, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { SignaturePad } from '@/components/SignaturePad';
import { clientFor, session } from '@/lib/api';
import { myRunOffline, saveStopProof, type PhotoFile } from '@/lib/offline';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

/**
 * Proof at a stop (Sprint 28B): a photo, the receiver's signature and name, and
 * their one-time code when the company asks for it. With no signal it's kept
 * and sent once when there is.
 */
export default function StopProofScreen() {
  const { id, kind, address, company } = useLocalSearchParams<{
    id: string;
    kind: 'collect' | 'deliver';
    address: string;
    company: string;
  }>();
  const theme = resolveTheme(undefined, useMode().mode);
  const [rules, setRules] = useState({ photo: true, signature: kind === 'deliver', code: false });
  const [photos, setPhotos] = useState<PhotoFile[]>([]);
  const [signature, setSignature] = useState('');
  const [name, setName] = useState('');
  const [code, setCode] = useState('');
  const [note, setNote] = useState('');
  const [message, setMessage] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    void (async () => {
      const host = await session.workspaceHost();
      if (!host) return;
      const r = await myRunOffline(clientFor(host));
      const rule = company ? r.run?.rules[company] : undefined;
      if (rule) setRules(rule);
    })();
  }, [company]);
  const deliver = kind === 'deliver';
  const needSign = deliver && rules.signature;
  const needCode = deliver && rules.code;
  const ready =
    (!rules.photo || photos.length > 0) &&
    (!needSign || (signature !== '' && name.trim().length > 1)) &&
    (!needCode || code.length === 4);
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
            name: a.fileName ?? `proof-${p.length + 1}.jpg`,
            type: a.mimeType ?? 'image/jpeg',
          },
        ].slice(0, 6),
      );
  }
  async function save() {
    const host = await session.workspaceHost();
    if (!host || !id) return;
    setBusy(true);
    const r = await saveStopProof(clientFor(host), id, address ?? 'a stop', {
      photos,
      signature: signature || null,
      signed_by: name.trim() || null,
      code: code || null,
      note: note.trim() || null,
    });
    setBusy(false);
    if (r.error) {
      setMessage(r.error);
      return;
    }
    setMessage(
      r.queued
        ? 'No signal: saved on your phone. It sends by itself when you’re back online.'
        : 'Done. On to the next stop.',
    );
    setTimeout(() => router.back(), 1200);
  }
  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.page}
      keyboardShouldPersistTaps="handled"
    >
      <Stack.Screen options={{ title: deliver ? 'Delivered' : 'Collected' }} />
      <Text style={[css.h, { color: theme.colors.text }]}>{address}</Text>
      <Text style={[css.label, { color: theme.colors.text }]}>
        {deliver ? 'Photo of the goods where you left them' : 'Photo of the load'}
      </Text>
      <View style={css.row}>
        {photos.map((p) => (
          <Image key={p.uri} source={{ uri: p.uri }} style={css.thumb} />
        ))}
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Take a photo"
          onPress={() => void snap()}
          style={[css.photo, { borderColor: theme.colors.border }]}
        >
          <Text style={{ fontSize: 22 }}>📷</Text>
        </Pressable>
      </View>
      {deliver ? (
        <>
          <Text style={[css.label, { color: theme.colors.text }]}>
            Receiver signs{needSign ? '' : ' (optional)'}
          </Text>
          <SignaturePad value={signature} onChange={setSignature} />
          <TextInput
            accessibilityLabel="Receiver’s name"
            placeholder="Receiver’s name"
            value={name}
            onChangeText={setName}
            style={[css.input, { borderColor: theme.colors.border, color: theme.colors.text }]}
          />
          {needCode ? (
            <TextInput
              accessibilityLabel="Receiver’s 4-digit code"
              placeholder="Their 4-digit code"
              keyboardType="number-pad"
              maxLength={4}
              value={code}
              onChangeText={(v) => setCode(v.replace(/\D/g, ''))}
              style={[
                css.input,
                css.code,
                { borderColor: theme.colors.border, color: theme.colors.text },
              ]}
            />
          ) : null}
        </>
      ) : null}
      <TextInput
        accessibilityLabel="Note"
        placeholder="Anything to add? (optional)"
        value={note}
        onChangeText={setNote}
        style={[css.input, { borderColor: theme.colors.border, color: theme.colors.text }]}
      />
      {message ? (
        <Text
          style={{
            color:
              message.startsWith('Done') || message.startsWith('No signal')
                ? theme.colors.text
                : '#b91c1c',
          }}
        >
          {message}
        </Text>
      ) : null}
      <Pressable
        accessibilityRole="button"
        disabled={!ready || busy}
        onPress={() => void save()}
        style={[
          css.primary,
          { backgroundColor: theme.colors.brand, opacity: !ready || busy ? 0.5 : 1 },
        ]}
      >
        <Text style={css.primaryText}>{deliver ? 'Delivered' : 'Collected'}</Text>
      </Pressable>
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 12, paddingBottom: 48 },
  h: { fontSize: 17, fontWeight: '700' },
  label: { fontWeight: '600' },
  row: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
  thumb: { width: 64, height: 64, borderRadius: 8 },
  photo: {
    width: 64,
    height: 64,
    borderRadius: 8,
    borderWidth: 1.5,
    borderStyle: 'dashed',
    alignItems: 'center',
    justifyContent: 'center',
  },
  input: { borderWidth: 1, borderRadius: 8, minHeight: 48, paddingHorizontal: 12, fontSize: 16 },
  code: { fontSize: 24, letterSpacing: 8, textAlign: 'center' },
  primary: { minHeight: 54, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
  primaryText: { color: '#fff', fontWeight: '700', fontSize: 17 },
});

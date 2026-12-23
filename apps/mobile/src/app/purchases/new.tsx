import { useEffect, useState } from 'react';
import { Stack, router } from 'expo-router';
import * as ImagePicker from 'expo-image-picker';
import { Image, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import { clientFor, session } from '@/lib/api';
import { Field, Message, PrimaryButton } from '@/components/Form';
import {
  askCompanies,
  askToBuy,
  linesFor,
  parseRand,
  photoTotal,
  readPhoto,
  uploadPhoto,
  type Photo,
  type Suggestion,
} from '@/lib/purchasing';
import { rands } from '@/lib/sales';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

/**
 * Ask to buy something (Sprint 23A): take a photo, let the AI fill in what
 * it can, check the amount, and send it for approval in one tap.
 */
export default function AskToBuyScreen() {
  const theme = resolveTheme(undefined, useMode().mode);
  const [company, setCompany] = useState<{ id: string; name: string } | null>(null);
  const [photos, setPhotos] = useState<(Photo & { local: string })[]>([]);
  const [suggested, setSuggested] = useState<Suggestion['lines']>([]);
  const [title, setTitle] = useState('');
  const [amount, setAmount] = useState('');
  const [supplier, setSupplier] = useState('');
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState<'photo' | 'read' | 'send' | null>(null);
  const [message, setMessage] = useState<string>();

  useEffect(() => {
    void (async () => {
      const host = await session.workspaceHost();
      if (host) setCompany((await askCompanies(clientFor(host)))[0] ?? null);
    })();
  }, []);

  async function snap(fromCamera: boolean) {
    if (!company) return;
    if (fromCamera) {
      const allowed = await ImagePicker.requestCameraPermissionsAsync();
      if (!allowed.granted) {
        setMessage('Allow the camera in your phone’s settings, or pick a photo instead.');
        return;
      }
    }
    const picked = fromCamera
      ? await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 0.6 })
      : await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.6 });
    const asset = picked.canceled ? undefined : picked.assets[0];
    if (!asset) return;
    setBusy('photo');
    const host = await session.workspaceHost();
    const photo = host ? await uploadPhoto(clientFor(host), company.id, asset) : null;
    setBusy(null);
    if (!photo) {
      setMessage('The photo didn’t upload. Check your signal and try again.');
      return;
    }
    setMessage(undefined);
    setPhotos((now) => [...now, { ...photo, local: asset.uri }]);
  }

  async function fill() {
    const first = photos[0];
    const host = await session.workspaceHost();
    if (!first || !host) return;
    setBusy('read');
    const s = await readPhoto(clientFor(host), first.id);
    setBusy(null);
    if (!s) {
      setMessage('The photo couldn’t be read. Type what you need instead.');
      return;
    }
    if (s.title && !title) setTitle(s.title);
    if (s.supplier_name && !supplier) setSupplier(s.supplier_name);
    setSuggested(s.lines);
    const total = photoTotal(s.lines);
    if (total !== null) setAmount((total / 100).toFixed(2));
    setMessage(
      total === null
        ? 'Filled in from the photo. Add the amount: the photo doesn’t show every price.'
        : undefined,
    );
  }

  async function send() {
    const host = await session.workspaceHost();
    if (!company || !host) return;
    const typed = amount.trim() === '' ? null : parseRand(amount);
    const fromPhoto = photoTotal(suggested);
    const lines = linesFor(
      title.trim() || 'Purchase',
      typed !== null && typed === fromPhoto ? null : typed,
      suggested,
    );
    setBusy('send');
    const problem = await askToBuy(clientFor(host), {
      company_id: company.id,
      title: title.trim() || suggested[0]?.description || 'Purchase',
      supplier_name: supplier.trim() || null,
      reason: reason.trim() || null,
      lines,
      photo_ids: photos.map((p) => p.id),
    });
    setBusy(null);
    if (problem) {
      setMessage(problem);
      return;
    }
    router.replace('/purchases');
  }

  const typed = parseRand(amount);
  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.page}
      keyboardShouldPersistTaps="handled"
    >
      <Stack.Screen options={{ title: 'Ask to buy' }} />
      {company ? <Text style={{ color: theme.colors.textMuted }}>For {company.name}</Text> : null}
      {photos.length === 0 ? (
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Take a photo"
          onPress={() => void snap(true)}
          disabled={!company || busy !== null}
          style={[
            css.camera,
            { borderColor: theme.colors.brand, backgroundColor: theme.colors.surface },
          ]}
        >
          <Ionicons name="camera-outline" size={40} color={theme.colors.brand} />
          <Text style={[css.cameraText, { color: theme.colors.brand }]}>
            {busy === 'photo' ? 'Adding…' : 'Take a photo'}
          </Text>
          <Text style={{ color: theme.colors.textMuted, textAlign: 'center' }}>
            The item, the shelf price or the supplier’s quote
          </Text>
        </Pressable>
      ) : (
        <View style={css.row}>
          {photos.map((p) => (
            <Image
              key={p.id}
              source={{ uri: p.local }}
              style={css.thumb}
              accessibilityLabel="Photo"
            />
          ))}
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Add another photo"
            onPress={() => void snap(true)}
            style={[css.thumb, css.add, { borderColor: theme.colors.border }]}
          >
            <Ionicons name="add" size={28} color={theme.colors.textMuted} />
          </Pressable>
        </View>
      )}
      <Pressable accessibilityRole="button" onPress={() => void snap(false)} disabled={!company}>
        <Text style={{ color: theme.colors.brand, fontWeight: '600' }}>Pick a photo instead</Text>
      </Pressable>
      {photos.length > 0 ? (
        <Pressable
          accessibilityRole="button"
          onPress={() => void fill()}
          disabled={busy !== null}
          style={[
            css.ai,
            { backgroundColor: theme.colors.surface, borderColor: theme.colors.brand },
          ]}
        >
          <Ionicons name="sparkles-outline" size={18} color={theme.colors.brand} />
          <Text style={{ color: theme.colors.brand, fontWeight: '700' }}>
            {busy === 'read' ? 'Reading the photo…' : 'Fill in from the photo'}
          </Text>
        </Pressable>
      ) : null}
      <Field
        label="What do you need?"
        value={title}
        onChangeText={setTitle}
        placeholder="e.g. Cable for block B"
        maxLength={160}
      />
      <Field
        label="About how much? (with VAT)"
        value={amount}
        onChangeText={setAmount}
        keyboardType="decimal-pad"
        placeholder="R 0.00"
      />
      {suggested.length > 1 ? (
        <Text style={{ color: theme.colors.textMuted }}>
          {suggested.length} things from the photo{typed ? ` · ${rands(typed)}` : ''}
        </Text>
      ) : null}
      <Field
        label="From which shop or supplier? (optional)"
        value={supplier}
        onChangeText={setSupplier}
        maxLength={160}
      />
      <Field
        label="Why? (helps the approver)"
        value={reason}
        onChangeText={setReason}
        multiline
        maxLength={2000}
      />
      <Message text={message} />
      <PrimaryButton title="Ask for approval" busy={busy === 'send'} onPress={() => void send()} />
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 14 },
  camera: {
    borderWidth: 2,
    borderStyle: 'dashed',
    borderRadius: 16,
    padding: 24,
    alignItems: 'center',
    gap: 6,
  },
  cameraText: { fontSize: 18, fontWeight: '700' },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  thumb: { width: 88, height: 88, borderRadius: 10 },
  add: { borderWidth: 1, borderStyle: 'dashed', alignItems: 'center', justifyContent: 'center' },
  ai: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    borderWidth: 1,
    borderRadius: 10,
    minHeight: 48,
  },
});

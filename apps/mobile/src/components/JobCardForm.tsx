import { useState } from 'react';
import Ionicons from '@expo/vector-icons/Ionicons';
import * as ImagePicker from 'expo-image-picker';
import { Image, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import type { Theme } from '@uwh/design-tokens';
import { missing, type Card, type CardDraft } from '@/lib/field';
import { SignaturePad } from './SignaturePad';

/** The job card on site (Sprint 42B): each question in its own control, photos, and the client's sign-off. */
export function JobCardForm({
  card,
  theme,
  busy,
  onSend,
}: {
  card: Card;
  theme: Theme;
  busy: boolean;
  onSend: (draft: CardDraft) => void;
}) {
  const c = theme.colors;
  const [d, setD] = useState<CardDraft>({ answers: {}, photos: [], signature: '', signed_by: '' });
  const [tried, setTried] = useState(false);
  const gaps = missing(card, d);
  const answer = (key: string, value: CardDraft['answers'][string]) =>
    setD((x) => ({ ...x, answers: { ...x.answers, [key]: value } }));
  async function snap(field: string) {
    const allowed = await ImagePicker.requestCameraPermissionsAsync();
    const picked = allowed.granted
      ? await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 0.6 })
      : await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.6 });
    const a = picked.canceled ? undefined : picked.assets[0];
    if (a)
      setD((x) => ({
        ...x,
        photos: [
          ...x.photos,
          {
            field,
            photo: {
              uri: a.uri,
              name: a.fileName ?? `photo-${Date.now()}.jpg`,
              type: a.mimeType ?? 'image/jpeg',
            },
          },
        ].slice(0, 20),
      }));
  }
  const pill = (on: boolean) => [
    css.pill,
    { borderColor: on ? c.brand : c.border, backgroundColor: on ? `${c.brand}1A` : c.surface },
  ];

  return (
    <View style={{ gap: 16 }}>
      {card.fields.map((f) => (
        <View key={f.key} style={{ gap: 6 }}>
          <Text style={{ color: c.text, fontWeight: '700' }}>
            {f.label}
            {f.required ? <Text style={{ color: c.danger }}> *</Text> : null}
          </Text>
          {f.type === 'text' || f.type === 'longtext' || f.type === 'number' ? (
            <TextInput
              accessibilityLabel={f.label}
              value={typeof d.answers[f.key] === 'string' ? (d.answers[f.key] as string) : ''}
              onChangeText={(t) => answer(f.key, t)}
              multiline={f.type === 'longtext'}
              keyboardType={f.type === 'number' ? 'decimal-pad' : 'default'}
              placeholderTextColor={c.textMuted}
              style={[
                css.input,
                f.type === 'longtext' ? css.multi : null,
                { borderColor: c.border, color: c.text, backgroundColor: c.surface },
              ]}
            />
          ) : null}
          {f.type === 'yes_no' ? (
            <View style={css.pills}>
              {[true, false].map((v) => (
                <Pressable
                  key={String(v)}
                  accessibilityRole="radio"
                  accessibilityState={{ selected: d.answers[f.key] === v }}
                  onPress={() => answer(f.key, v)}
                  style={pill(d.answers[f.key] === v)}
                >
                  <Text
                    style={{ color: c.text, fontWeight: d.answers[f.key] === v ? '700' : '400' }}
                  >
                    {v ? 'Yes' : 'No'}
                  </Text>
                </Pressable>
              ))}
            </View>
          ) : null}
          {f.type === 'choice' ? (
            <View style={css.pills}>
              {(f.options ?? []).map((o) => (
                <Pressable
                  key={o}
                  accessibilityRole="radio"
                  accessibilityState={{ selected: d.answers[f.key] === o }}
                  onPress={() => answer(f.key, o)}
                  style={pill(d.answers[f.key] === o)}
                >
                  <Text
                    style={{ color: c.text, fontWeight: d.answers[f.key] === o ? '700' : '400' }}
                  >
                    {o}
                  </Text>
                </Pressable>
              ))}
            </View>
          ) : null}
          {f.type === 'checklist'
            ? (f.options ?? []).map((o) => {
                const list = Array.isArray(d.answers[f.key]) ? (d.answers[f.key] as string[]) : [];
                const on = list.includes(o);
                return (
                  <Pressable
                    key={o}
                    accessibilityRole="checkbox"
                    accessibilityState={{ checked: on }}
                    onPress={() => answer(f.key, on ? list.filter((x) => x !== o) : [...list, o])}
                    style={css.check}
                  >
                    <Ionicons
                      name={on ? 'checkbox' : 'square-outline'}
                      size={24}
                      color={on ? c.brand : c.textMuted}
                    />
                    <Text style={{ color: c.text, flex: 1 }}>{o}</Text>
                  </Pressable>
                );
              })
            : null}
          {f.type === 'photo' ? (
            <View style={css.pills}>
              {d.photos
                .map((p, i) => ({ p, i }))
                .filter(({ p }) => p.field === f.key)
                .map(({ p, i }) => (
                  <Pressable
                    key={p.photo.uri}
                    accessibilityLabel="Remove this photo"
                    onLongPress={() =>
                      setD((x) => ({ ...x, photos: x.photos.filter((_, j) => j !== i) }))
                    }
                  >
                    <Image source={{ uri: p.photo.uri }} style={css.thumb} />
                  </Pressable>
                ))}
              <Pressable
                accessibilityRole="button"
                accessibilityLabel={`Take a photo for ${f.label}`}
                onPress={() => void snap(f.key)}
                style={[css.thumb, css.add, { borderColor: c.border }]}
              >
                <Ionicons name="camera-outline" size={26} color={c.textMuted} />
                <Text style={{ color: c.textMuted, fontSize: 12 }}>Photo</Text>
              </Pressable>
            </View>
          ) : null}
        </View>
      ))}

      {card.signature !== 'off' ? (
        <View style={{ gap: 8 }}>
          <Text style={{ color: c.text, fontWeight: '700' }}>
            Client sign-off
            {card.signature === 'required' ? (
              <Text style={{ color: c.danger }}> *</Text>
            ) : (
              <Text style={{ color: c.textMuted, fontWeight: '400' }}> (if they can)</Text>
            )}
          </Text>
          <SignaturePad
            value={d.signature}
            onChange={(signature) => setD((x) => ({ ...x, signature }))}
            label="Signature box: the client signs here with a finger"
          />
          <TextInput
            accessibilityLabel="Client’s name"
            placeholder="Their name"
            placeholderTextColor={c.textMuted}
            value={d.signed_by}
            onChangeText={(signed_by) => setD((x) => ({ ...x, signed_by }))}
            style={[
              css.input,
              { borderColor: c.border, color: c.text, backgroundColor: c.surface },
            ]}
          />
        </View>
      ) : null}

      {tried && gaps.length > 0 ? (
        <Text accessibilityRole="alert" style={{ color: c.danger }}>
          Still needed: {gaps.join(', ')}.
        </Text>
      ) : null}
      <Pressable
        accessibilityRole="button"
        disabled={busy}
        onPress={() => {
          setTried(true);
          if (gaps.length === 0) onSend(d);
        }}
        style={[css.send, { backgroundColor: c.brand, opacity: busy ? 0.6 : 1 }]}
      >
        <Text style={{ color: c.brandContrast, fontWeight: '700', fontSize: 16 }}>
          Send job card
        </Text>
      </Pressable>
    </View>
  );
}

const css = StyleSheet.create({
  input: { minHeight: 48, borderWidth: 1, borderRadius: 10, paddingHorizontal: 12, fontSize: 16 },
  multi: { minHeight: 100, paddingTop: 12, textAlignVertical: 'top' },
  pills: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  pill: {
    minHeight: 44,
    minWidth: 72,
    paddingHorizontal: 16,
    borderWidth: 1,
    borderRadius: 22,
    alignItems: 'center',
    justifyContent: 'center',
  },
  check: { flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 44 },
  thumb: { width: 84, height: 84, borderRadius: 10 },
  add: {
    borderWidth: 1,
    borderStyle: 'dashed',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 2,
  },
  send: { minHeight: 52, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
});

import { useEffect, useState } from 'react';
import { Modal, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import type { ApiClient } from '@uwh/api-client';
import type { Theme } from '@uwh/design-tokens';
import { rands } from '@/lib/payslips';
import { sendParts } from '@/lib/offline';
import {
  findByCode,
  jobParts,
  placeItems,
  qty,
  search,
  type JobPartsData,
  type PlaceItem,
} from '@/lib/stock';

/**
 * Parts used on a job, on the phone (Sprint 40C): what's been used, and
 * "Use parts" from my van, by scanning the barcode or typing. With no signal
 * they're saved and sent later, once.
 */
export function JobParts({
  api,
  jobId,
  theme,
  onMessage,
}: {
  api: ApiClient;
  jobId: string;
  theme: Theme;
  onMessage: (m: string) => void;
}) {
  const [parts, setParts] = useState<JobPartsData | null>(null);
  const [open, setOpen] = useState(false);
  const [reload, setReload] = useState(0);
  useEffect(() => {
    void jobParts(api, jobId).then(setParts);
  }, [api, jobId, reload]);

  if (!parts || (parts.places.length === 0 && parts.lines.length === 0)) return null;
  const c = theme.colors;

  return (
    <View style={[css.box, { borderColor: c.border, backgroundColor: c.surface }]}>
      <View style={css.head}>
        <Text style={{ color: c.text, fontWeight: '700', fontSize: 16 }}>Parts used</Text>
        {parts.can_use ? (
          <Pressable
            accessibilityRole="button"
            onPress={() => setOpen(true)}
            style={[css.small, { backgroundColor: c.brand }]}
          >
            <Text style={{ color: c.brandContrast, fontWeight: '700' }}>Use parts</Text>
          </Pressable>
        ) : null}
      </View>
      {parts.lines.length === 0 ? (
        <Text style={{ color: c.textMuted }}>
          None yet. They come off {parts.my_place?.name ?? 'stock'}.
        </Text>
      ) : (
        <>
          {parts.lines.map((l) => (
            <View key={l.item_id} style={css.row}>
              <Text style={{ color: c.text, flex: 1 }}>{l.name}</Text>
              <Text style={{ color: c.text }}>
                {qty(l.used_milli)} {l.unit}
              </Text>
            </View>
          ))}
          <Text style={{ color: c.textMuted, fontSize: 12 }}>
            {rands(parts.total_minor)} at cost
          </Text>
        </>
      )}
      {open ? (
        <UseParts
          api={api}
          parts={parts}
          theme={theme}
          onClose={(message) => {
            setOpen(false);
            if (message) onMessage(message);
            setReload((r) => r + 1);
          }}
        />
      ) : null}
    </View>
  );
}

function UseParts({
  api,
  parts,
  theme,
  onClose,
}: {
  api: ApiClient;
  parts: JobPartsData;
  theme: Theme;
  onClose: (message?: string) => void;
}) {
  const c = theme.colors;
  const place = parts.my_place ?? parts.places[0] ?? null;
  const [items, setItems] = useState<PlaceItem[]>([]);
  const [text, setText] = useState('');
  const [picked, setPicked] = useState<{ item: PlaceItem; milli: number }[]>([]);
  const [scanning, setScanning] = useState(false);
  const [permission, ask] = useCameraPermissions();
  const [error, setError] = useState<string>();
  useEffect(() => {
    if (place) void placeItems(api, parts.company_id, place.id).then(setItems);
  }, [api, parts.company_id, place]);

  function add(item: PlaceItem) {
    setPicked((ps) =>
      ps.some((p) => p.item.id === item.id)
        ? ps.map((p) => (p.item.id === item.id ? { ...p, milli: p.milli + 1000 } : p))
        : [...ps, { item, milli: 1000 }],
    );
    setText('');
  }

  async function save() {
    const r = await sendParts(
      api,
      parts.job_id,
      place?.id ?? null,
      picked.map((p) => ({ item_id: p.item.id, name: p.item.name, quantity_milli: p.milli })),
    );
    if (r.error) return setError(r.error);
    onClose(
      r.queued
        ? 'No signal: the parts are saved and will be sent when you’re back online.'
        : undefined,
    );
  }

  return (
    <Modal animationType="slide" onRequestClose={() => onClose()}>
      <View style={[css.sheet, { backgroundColor: c.background }]}>
        <Text style={{ color: c.text, fontSize: 20, fontWeight: '700' }}>Use parts</Text>
        <Text style={{ color: c.textMuted }}>From {place?.name ?? 'stock'}</Text>
        {scanning ? (
          <View style={css.camera}>
            <CameraView
              style={{ flex: 1 }}
              barcodeScannerSettings={{
                barcodeTypes: ['ean13', 'ean8', 'upc_a', 'upc_e', 'code128', 'code39', 'qr'],
              }}
              onBarcodeScanned={({ data }) => {
                const found = findByCode(items, data);
                setScanning(false);
                if (found) add(found);
                else setError(`Nothing in ${place?.name ?? 'stock'} has barcode ${data}.`);
              }}
            />
          </View>
        ) : (
          <View style={css.find}>
            <TextInput
              accessibilityLabel="Find a part"
              placeholder="Type a name or code"
              value={text}
              onChangeText={setText}
              onSubmitEditing={() => {
                const found = findByCode(items, text) ?? search(items, text)[0];
                if (found) add(found);
              }}
              style={[css.input, { borderColor: c.border, color: c.text, flex: 1 }]}
            />
            <Pressable
              accessibilityRole="button"
              accessibilityLabel="Scan a barcode"
              onPress={() =>
                void (async () => {
                  if (!permission?.granted && !(await ask()).granted)
                    return setError('Allow the camera to scan barcodes, or type the code.');
                  setScanning(true);
                })()
              }
              style={[css.small, { borderColor: c.border, borderWidth: 1 }]}
            >
              <Text style={{ color: c.text, fontWeight: '600' }}>Scan</Text>
            </Pressable>
          </View>
        )}
        {search(items, text).map((i) => (
          <Pressable
            key={i.id}
            accessibilityRole="button"
            onPress={() => add(i)}
            style={[css.row, css.match]}
          >
            <Text style={{ color: c.text, flex: 1 }}>{i.name}</Text>
            <Text style={{ color: c.textMuted }}>
              {qty(i.here_milli ?? 0)} {i.unit}
            </Text>
          </Pressable>
        ))}
        {picked.map((p) => (
          <View key={p.item.id} style={[css.row, css.picked, { borderColor: c.border }]}>
            <Text style={{ color: c.text, flex: 1 }}>{p.item.name}</Text>
            <Pressable
              accessibilityRole="button"
              accessibilityLabel={`Less ${p.item.name}`}
              onPress={() =>
                setPicked((ps) =>
                  ps.flatMap((x) =>
                    x.item.id !== p.item.id
                      ? [x]
                      : x.milli > 1000
                        ? [{ ...x, milli: x.milli - 1000 }]
                        : [],
                  ),
                )
              }
              style={css.step}
            >
              <Text style={{ color: c.text, fontSize: 20 }}>−</Text>
            </Pressable>
            <Text style={{ color: c.text, minWidth: 28, textAlign: 'center' }}>{qty(p.milli)}</Text>
            <Pressable
              accessibilityRole="button"
              accessibilityLabel={`More ${p.item.name}`}
              onPress={() => add(p.item)}
              style={css.step}
            >
              <Text style={{ color: c.text, fontSize: 20 }}>+</Text>
            </Pressable>
          </View>
        ))}
        {error ? <Text style={{ color: c.danger }}>{error}</Text> : null}
        <View style={{ flexDirection: 'row', gap: 8, marginTop: 'auto' }}>
          <Pressable
            accessibilityRole="button"
            onPress={() => onClose()}
            style={[css.big, { borderColor: c.border, borderWidth: 1 }]}
          >
            <Text style={{ color: c.text, fontWeight: '600' }}>Cancel</Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            disabled={picked.length === 0}
            onPress={() => void save()}
            style={[css.big, { backgroundColor: c.brand, opacity: picked.length === 0 ? 0.5 : 1 }]}
          >
            <Text style={{ color: c.brandContrast, fontWeight: '700' }}>
              Use {picked.length === 1 ? 'it' : `these ${picked.length}`}
            </Text>
          </Pressable>
        </View>
      </View>
    </Modal>
  );
}

const css = StyleSheet.create({
  box: { borderWidth: 1, borderRadius: 14, padding: 14, gap: 8 },
  head: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  row: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  small: { borderRadius: 10, paddingHorizontal: 14, minHeight: 44, justifyContent: 'center' },
  sheet: { flex: 1, padding: 20, paddingTop: 56, gap: 12 },
  find: { flexDirection: 'row', gap: 8 },
  input: { borderWidth: 1, borderRadius: 10, paddingHorizontal: 12, minHeight: 48 },
  camera: { height: 260, borderRadius: 14, overflow: 'hidden' },
  match: { paddingVertical: 10 },
  picked: { borderWidth: 1, borderRadius: 10, paddingLeft: 12 },
  step: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  big: { flex: 1, borderRadius: 12, alignItems: 'center', justifyContent: 'center', minHeight: 52 },
});

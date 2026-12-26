import { useCallback, useState } from 'react';
import { EmptyState } from '@/components/EmptyState';
import { Glance } from '@/components/Glance';
import { router, Stack, useFocusEffect } from 'expo-router';
import Ionicons from '@expo/vector-icons/Ionicons';
import { CameraView, useCameraPermissions } from 'expo-camera';
import {
  Modal,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { clientFor, session } from '@/lib/api';
import { findAsset, km, myAssets, standingWords, type MyAsset } from '@/lib/assets';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

const icon = {
  vehicle: 'car-outline',
  equipment: 'flash-outline',
  tool: 'hammer-outline',
  it: 'laptop-outline',
} as const;
const tone = { overdue: '#b91c1c', due: '#92400e', ok: undefined } as const;

/** What I have, and any asset by scanning its label (Sprint 41C). */
export default function EquipmentScreen() {
  const theme = resolveTheme(undefined, useMode().mode);
  const c = theme.colors;
  const [rows, setRows] = useState<MyAsset[]>([]);
  const [loading, setLoading] = useState(true);
  const [scanning, setScanning] = useState(false);
  const [code, setCode] = useState('');
  const [error, setError] = useState<string>();
  const [permission, ask] = useCameraPermissions();
  const load = useCallback(async () => {
    const host = await session.workspaceHost();
    if (host) setRows((await myAssets(clientFor(host))) ?? []);
    setLoading(false);
  }, []);
  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );

  async function open(text: string) {
    setScanning(false);
    setError(undefined);
    const host = await session.workspaceHost();
    if (!host || text.trim() === '') return;
    const found = await findAsset(clientFor(host), text.trim());
    if ('id' in found) {
      setCode('');
      router.push(`/equipment/${found.id}`);
    } else setError(found.error);
  }

  return (
    <ScrollView
      style={{ backgroundColor: c.background }}
      contentContainerStyle={css.page}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={() => void load()} />}
      keyboardShouldPersistTaps="handled"
    >
      <Stack.Screen options={{ title: 'Equipment' }} />
      <Glance module="assets" theme={theme} />
      <View style={css.find}>
        <TextInput
          accessibilityLabel="Tag or registration"
          placeholder="Tag (A-0012) or registration"
          placeholderTextColor={c.textMuted}
          autoCapitalize="characters"
          value={code}
          onChangeText={setCode}
          onSubmitEditing={() => void open(code)}
          returnKeyType="go"
          style={[css.input, { borderColor: c.border, color: c.text, backgroundColor: c.surface }]}
        />
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Scan a label"
          onPress={() =>
            void (async () => {
              if (!permission?.granted && !(await ask()).granted)
                return setError('Allow the camera to scan labels, or type the tag.');
              setScanning(true);
            })()
          }
          style={[css.scan, { backgroundColor: c.brand }]}
        >
          <Ionicons name="qr-code-outline" size={20} color={c.brandContrast} />
          <Text style={{ color: c.brandContrast, fontWeight: '700' }}>Scan</Text>
        </Pressable>
      </View>
      {error ? (
        <Text accessibilityRole="alert" style={{ color: c.danger }}>
          {error}
        </Text>
      ) : null}

      <Text style={[css.heading, { color: c.text }]}>What you have</Text>
      {rows.length === 0 && !loading ? (
        <EmptyState
          icon="construct-outline"
          title="Nothing is with you"
          text="Scan a label to open any equipment or vehicle."
          theme={theme}
        />
      ) : null}
      {rows.map((a) => (
        <Pressable
          key={a.id}
          accessibilityRole="button"
          onPress={() => router.push(`/equipment/${a.id}`)}
          style={[css.card, { backgroundColor: c.surface, borderColor: c.border }]}
        >
          <Ionicons name={icon[a.kind]} size={24} color={c.textMuted} />
          <View style={{ flex: 1, gap: 2 }}>
            <Text style={{ color: c.text, fontWeight: '700', fontSize: 16 }}>{a.name}</Text>
            <Text style={{ color: c.textMuted, fontSize: 13 }}>
              {a.tag}
              {a.registration && !a.name.includes(a.registration) ? ` · ${a.registration}` : ''}
              {a.meter_reading !== null ? ` · ${km(a.meter_reading, a.meter_unit)}` : ''}
            </Text>
            {a.next ? (
              <Text
                style={{
                  color: tone[a.next.state] ?? c.textMuted,
                  fontWeight: a.next.state === 'ok' ? '400' : '700',
                  fontSize: 13,
                }}
              >
                {standingWords(a.next, a.meter_unit)}
              </Text>
            ) : null}
          </View>
          <Ionicons name="chevron-forward" size={18} color={c.textMuted} />
        </Pressable>
      ))}

      <Modal visible={scanning} animationType="slide" onRequestClose={() => setScanning(false)}>
        <View style={{ flex: 1, backgroundColor: '#000' }}>
          <CameraView
            style={{ flex: 1 }}
            barcodeScannerSettings={{ barcodeTypes: ['qr', 'code128', 'code39'] }}
            onBarcodeScanned={({ data }) => void open(data)}
          />
          <Text style={css.hint}>Point at the QR code on the label</Text>
          <Pressable
            accessibilityRole="button"
            onPress={() => setScanning(false)}
            style={css.close}
          >
            <Text style={{ color: '#fff', fontWeight: '700', fontSize: 16 }}>Cancel</Text>
          </Pressable>
        </View>
      </Modal>
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 10 },
  find: { flexDirection: 'row', gap: 8 },
  input: {
    flex: 1,
    minHeight: 48,
    borderWidth: 1,
    borderRadius: 10,
    paddingHorizontal: 12,
    fontSize: 16,
  },
  scan: {
    minHeight: 48,
    borderRadius: 10,
    paddingHorizontal: 14,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  heading: { fontSize: 18, fontWeight: '700', marginTop: 8 },
  card: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    borderWidth: 1,
    borderRadius: 12,
    padding: 14,
  },
  hint: {
    position: 'absolute',
    top: 64,
    alignSelf: 'center',
    color: '#fff',
    fontSize: 16,
    fontWeight: '600',
  },
  close: {
    position: 'absolute',
    bottom: 48,
    alignSelf: 'center',
    paddingVertical: 12,
    paddingHorizontal: 28,
    borderRadius: 24,
    backgroundColor: 'rgba(0,0,0,0.6)',
  },
});

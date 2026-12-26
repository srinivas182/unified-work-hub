import { useCallback, useState } from 'react';
import { EmptyState } from '@/components/EmptyState';
import { Stack, useFocusEffect } from 'expo-router';
import {
  ActivityIndicator,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import * as FileSystem from 'expo-file-system/legacy';
import * as Sharing from 'expo-sharing';
import { baseUrlFor, clientFor, session } from '@/lib/api';
import { shortDate } from '@/lib/leave';
import {
  deductionLines,
  myPayslips,
  payslip,
  payslipFile,
  rands,
  type PayslipDetail,
  type PayslipRow,
} from '@/lib/payslips';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

/**
 * My payslips on the phone (Sprint 37C): newest first, the full breakdown
 * with one tap, and the PDF to save or send (for a loan or a lease).
 */
export default function PayslipsScreen() {
  const theme = resolveTheme(undefined, useMode().mode);
  const c = theme.colors;
  const [rows, setRows] = useState<PayslipRow[]>([]);
  const [open, setOpen] = useState<PayslipDetail | null>(null);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  const load = useCallback(async () => {
    const host = await session.workspaceHost();
    if (host) setRows(await myPayslips(clientFor(host)));
    setLoading(false);
  }, []);
  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );

  async function show(id: string) {
    const host = await session.workspaceHost();
    if (host) setOpen(await payslip(clientFor(host), id));
  }

  async function share(d: PayslipDetail) {
    setProblem(null);
    setSaving(true);
    try {
      const host = await session.workspaceHost();
      const token = await session.accessToken();
      if (!host || !token || !FileSystem.cacheDirectory) throw new Error('signed out');
      const file = `${FileSystem.cacheDirectory}${payslipFile(d.label)}`;
      const r = await FileSystem.downloadAsync(
        `${baseUrlFor(host)}/payroll/payslips/${d.id}/pdf`,
        file,
        {
          headers: { Authorization: `Bearer ${token}`, Accept: 'application/pdf' },
        },
      );
      if (r.status !== 200) throw new Error('not saved');
      await Sharing.shareAsync(r.uri, { mimeType: 'application/pdf', dialogTitle: d.label });
    } catch {
      setProblem('We couldn’t get the PDF. Check your connection and try again.');
    } finally {
      setSaving(false);
    }
  }

  if (open) {
    const s = open.payslip;
    return (
      <ScrollView style={{ backgroundColor: c.background }} contentContainerStyle={css.page}>
        <Stack.Screen options={{ title: open.label }} />
        <Pressable accessibilityRole="button" onPress={() => setOpen(null)}>
          <Text style={{ color: theme.colors.brand, fontWeight: '600' }}>‹ All payslips</Text>
        </Pressable>
        <View style={[css.net, { backgroundColor: c.surface, borderColor: c.border }]}>
          <Text style={{ color: c.textMuted }}>Take-home on {shortDate(open.pay_date)}</Text>
          <Text style={[css.big, { color: c.text }]}>{rands(s.net_minor)}</Text>
        </View>
        <Section title="Earnings" lines={s.earnings} total={['Gross pay', s.gross_minor]} c={c} />
        <Section
          title="Deductions"
          lines={deductionLines(s)}
          total={['Total', s.paye_minor + s.uif_employee_minor + s.deductions_minor]}
          c={c}
        />
        <Section
          title="The company also pays"
          lines={[
            { name: 'UIF', amount_minor: s.uif_employer_minor },
            ...(s.sdl_minor > 0 ? [{ name: 'SDL', amount_minor: s.sdl_minor }] : []),
            ...s.employer,
          ]}
          c={c}
        />
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Save or send the PDF"
          onPress={() => void share(open)}
          disabled={saving}
          style={[css.button, { backgroundColor: theme.colors.brand }]}
        >
          {saving ? (
            <ActivityIndicator color={theme.colors.brandContrast} />
          ) : (
            <Text style={[css.buttonText, { color: theme.colors.brandContrast }]}>
              Save or send the PDF
            </Text>
          )}
        </Pressable>
        {problem ? <Text style={{ color: '#b91c1c' }}>{problem}</Text> : null}
      </ScrollView>
    );
  }

  return (
    <ScrollView
      style={{ backgroundColor: c.background }}
      contentContainerStyle={css.page}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={() => void load()} />}
    >
      <Stack.Screen options={{ title: 'My payslips' }} />
      {rows.length === 0 && !loading ? (
        <EmptyState
          icon="document-text-outline"
          title="No payslips yet"
          text="They show here once your company finalises a pay run, and we’ll let you know."
          theme={theme}
        />
      ) : null}
      {rows.map((p) => (
        <Pressable
          key={p.id}
          accessibilityRole="button"
          accessibilityLabel={`${p.label}, take-home ${rands(p.net_minor)}`}
          onPress={() => void show(p.id)}
          style={[css.card, { backgroundColor: c.surface, borderColor: c.border }]}
        >
          <View style={{ flex: 1 }}>
            <Text style={[css.label, { color: c.text }]}>{p.label}</Text>
            <Text style={{ color: c.textMuted }}>
              {shortDate(p.pay_date)} · {p.company}
            </Text>
          </View>
          <Text style={[css.label, { color: c.text }]}>{rands(p.net_minor)}</Text>
        </Pressable>
      ))}
    </ScrollView>
  );
}

function Section({
  title,
  lines,
  total,
  c,
}: {
  title: string;
  lines: { name: string; amount_minor: number }[];
  total?: [string, number];
  c: { text: string; textMuted: string; surface: string; border: string };
}) {
  return (
    <View style={[css.card, css.column, { backgroundColor: c.surface, borderColor: c.border }]}>
      <Text style={[css.heading, { color: c.textMuted }]}>{title.toUpperCase()}</Text>
      {lines.map((l, i) => (
        <View key={i} style={css.row}>
          <Text style={{ color: c.text, flex: 1 }}>{l.name}</Text>
          <Text style={{ color: c.text }}>{rands(l.amount_minor)}</Text>
        </View>
      ))}
      {total ? (
        <View style={[css.row, { borderTopWidth: 1, borderTopColor: c.border, paddingTop: 6 }]}>
          <Text style={{ color: c.text, flex: 1, fontWeight: '700' }}>{total[0]}</Text>
          <Text style={{ color: c.text, fontWeight: '700' }}>{rands(total[1])}</Text>
        </View>
      ) : null}
    </View>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 10 },
  card: {
    borderWidth: 1,
    borderRadius: 12,
    padding: 14,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  column: { flexDirection: 'column', alignItems: 'stretch', gap: 6 },
  row: { flexDirection: 'row', gap: 8 },
  label: { fontSize: 16, fontWeight: '700' },
  heading: { fontSize: 12, fontWeight: '700', letterSpacing: 0.5 },
  net: { borderWidth: 1, borderRadius: 12, padding: 16 },
  big: { fontSize: 32, fontWeight: '800' },
  button: {
    borderRadius: 999,
    minHeight: 48,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 20,
  },
  buttonText: { color: '#fff', fontWeight: '700', fontSize: 16 },
});

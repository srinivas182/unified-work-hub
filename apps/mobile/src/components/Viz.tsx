import { StyleSheet, Text, View } from 'react-native';
import Svg, { Circle, Path, Rect } from 'react-native-svg';
import type { Theme } from '@uwh/design-tokens';
import { Avatar } from './Avatar';
import { formatRands, weekLabel, type Insights, type Kpi } from '@/lib/insights';

/**
 * The right visual for each kind of number on the phone (Sprint 53H, ADR-0147), matching
 * the web: meters for shares, segmented bars for one whole, funnels for steps, a line for
 * money, a timeline for dates coming up and a heatmap for busy times. Colour follows
 * meaning, and every visual also says its values in words.
 */

/** The validated categorical slots (light), in fixed order: a part keeps its colour. */
export const SLOTS = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17'];
const SLOTS_DARK = ['#338ced', '#e76624', '#00a888', '#d28e05', '#e24d8b', '#0aac23'];
const SEQ = ['#e8f1fd', '#b6d5f8', '#84b9f3', '#519ced', '#2370cd', '#0f4a96'];

function isDark(theme: Theme): boolean {
  const hex = theme.colors.background.replace('#', '');
  const n = parseInt(hex.length === 3 ? hex.replace(/./g, (c) => c + c) : hex, 16);
  return ((n >> 16) & 255) * 0.299 + ((n >> 8) & 255) * 0.587 + (n & 255) * 0.114 < 100;
}

export function slot(theme: Theme, i: number): string {
  return (isDark(theme) ? SLOTS_DARK : SLOTS)[i % 6] ?? theme.colors.brand;
}

export function toneFill(theme: Theme, tone: Kpi['tone']): string {
  return tone === 'good'
    ? theme.colors.success
    : tone === 'warn'
      ? theme.colors.warning
      : tone === 'bad'
        ? theme.colors.danger
        : slot(theme, 0);
}

export function Meter({
  value,
  target,
  tone,
  theme,
}: {
  value: number;
  target?: number;
  tone: Kpi['tone'];
  theme: Theme;
}) {
  const pct = Math.max(0, Math.min(100, value));
  return (
    <View
      accessible
      accessibilityRole="progressbar"
      accessibilityValue={{
        min: 0,
        max: 100,
        now: pct,
        text: `${pct}%${target !== undefined ? `, target ${target}%` : ''}`,
      }}
      style={[styles.track, { backgroundColor: theme.colors.border }]}
    >
      <View style={[styles.fill, { width: `${pct}%`, backgroundColor: toneFill(theme, tone) }]} />
      {target !== undefined ? (
        <View
          style={[
            styles.target,
            { left: `${Math.min(100, target)}%`, backgroundColor: theme.colors.text },
          ]}
        />
      ) : null}
    </View>
  );
}

export function Sparkline({ values, theme }: { values: number[]; theme: Theme }) {
  if (values.length < 2) return null;
  const w = 72;
  const h = 24;
  const max = Math.max(...values);
  const min = Math.min(...values);
  const span = max - min || 1;
  const x = (i: number) => (i / (values.length - 1)) * (w - 4) + 2;
  const y = (v: number) => h - 3 - ((v - min) / span) * (h - 6);
  const d = values
    .map((v, i) => `${i === 0 ? 'M' : 'L'}${x(i).toFixed(1)},${y(v).toFixed(1)}`)
    .join(' ');
  return (
    <Svg width={w} height={h} viewBox={`0 0 ${w} ${h}`}>
      <Path d={d} fill="none" stroke={theme.colors.textMuted} strokeWidth={1.5} opacity={0.6} />
      <Circle
        cx={x(values.length - 1)}
        cy={y(values[values.length - 1] ?? 0)}
        r={3}
        fill={slot(theme, 0)}
      />
    </Svg>
  );
}

export function Delta({ delta, theme }: { delta: number | null | undefined; theme: Theme }) {
  if (delta === null || delta === undefined) return null;
  if (delta === 0)
    return <Text style={[styles.small, { color: theme.colors.textMuted }]}>Same as last week</Text>;
  return (
    <Text
      style={[
        styles.small,
        { color: delta > 0 ? theme.colors.success : theme.colors.danger, fontWeight: '700' },
      ]}
    >
      {delta > 0 ? '▲' : '▼'} {Math.abs(delta)}%
    </Text>
  );
}

type Split = NonNullable<Insights['breakdown']>;

function fmt(split: Split, v: number): string {
  return split.format === 'rands' ? formatRands(v) : v.toLocaleString('en-ZA');
}

function segmentRects(parts: { label: string; value: number }[], total: number, colours: string[]) {
  let x = 0;
  return parts.map((p, i) => {
    const w = (p.value / total) * 100;
    const el =
      w > 0 ? (
        <Rect
          key={p.label}
          x={x}
          y={0}
          width={Math.max(0, w - 0.6)}
          height={22}
          rx={1.5}
          fill={colours[i]}
        />
      ) : null;
    x += w;
    return el;
  });
}

export function SegmentedBar({ split, theme }: { split: Split; theme: Theme }) {
  const parts = split.items.slice(0, 6);
  const total = parts.reduce((t, p) => t + p.value, 0) || 1;
  const colours = parts.map((p, i) => (p.tone ? toneFill(theme, p.tone) : slot(theme, i)));
  return (
    <View style={{ gap: 10 }}>
      <Svg width="100%" height={22} viewBox="0 0 100 22" preserveAspectRatio="none">
        {segmentRects(parts, total, colours)}
      </Svg>
      {parts.map((p, i) => (
        <View
          key={p.label}
          style={styles.legendRow}
          accessible
          accessibilityLabel={`${p.label}: ${fmt(split, p.value)}, ${Math.round((p.value / total) * 100)}%`}
        >
          <View style={[styles.swatch, { backgroundColor: colours[i] }]} />
          <Text style={[styles.legendLabel, { color: theme.colors.text }]} numberOfLines={1}>
            {p.label}
          </Text>
          <Text style={[styles.legendValue, { color: theme.colors.text }]}>
            {fmt(split, p.value)}
          </Text>
          <Text
            style={[styles.small, { color: theme.colors.textMuted, width: 36, textAlign: 'right' }]}
          >
            {Math.round((p.value / total) * 100)}%
          </Text>
        </View>
      ))}
    </View>
  );
}

export function Funnel({ split, theme }: { split: Split; theme: Theme }) {
  const max = Math.max(1, ...split.items.map((s) => s.value));
  return (
    <View style={{ gap: 8 }}>
      {split.items.map((s, i) => {
        const prev = i > 0 ? split.items[i - 1]?.value : undefined;
        return (
          <View
            key={s.label}
            style={{ gap: 3 }}
            accessible
            accessibilityLabel={`${s.label}: ${fmt(split, s.value)}${prev ? `, ${Math.round((s.value / prev) * 100)}% of the step before` : ''}`}
          >
            <View style={styles.legendRow}>
              <Text style={[styles.legendLabel, { color: theme.colors.text }]}>{s.label}</Text>
              <Text style={[styles.legendValue, { color: theme.colors.text }]}>
                {fmt(split, s.value)}
              </Text>
              {prev ? (
                <Text style={[styles.small, { color: theme.colors.textMuted }]}>
                  {Math.round((s.value / prev) * 100)}%
                </Text>
              ) : null}
            </View>
            <View style={{ alignItems: 'center' }}>
              <View
                style={{
                  height: 10,
                  borderRadius: 5,
                  width: `${Math.max(4, (s.value / max) * 100)}%`,
                  backgroundColor: slot(theme, 0),
                  opacity: 1 - (i / Math.max(1, split.items.length)) * 0.45,
                }}
              />
            </View>
          </View>
        );
      })}
    </View>
  );
}

export function Ranked({ split, theme }: { split: Split; theme: Theme }) {
  const max = Math.max(1, ...split.items.map((r) => r.value));
  return (
    <View style={{ gap: 10 }}>
      {split.items.slice(0, 6).map((r, i) => (
        <View
          key={r.label}
          style={[styles.legendRow, { gap: 10 }]}
          accessible
          accessibilityLabel={`${i + 1}. ${r.label}: ${fmt(split, r.value)}`}
        >
          {split.people ? <Avatar name={r.label} size={28} /> : null}
          <View style={{ flex: 1, gap: 3 }}>
            <View style={styles.legendRow}>
              <Text style={[styles.legendLabel, { color: theme.colors.text }]} numberOfLines={1}>
                {r.label}
              </Text>
              <Text style={[styles.legendValue, { color: theme.colors.text }]}>
                {fmt(split, r.value)}
              </Text>
            </View>
            <View style={[styles.track, { backgroundColor: theme.colors.border, height: 5 }]}>
              <View
                style={{
                  height: 5,
                  borderRadius: 3,
                  width: `${(r.value / max) * 100}%`,
                  backgroundColor: i === 0 ? slot(theme, 0) : theme.colors.textMuted,
                  opacity: i === 0 ? 1 : 0.45,
                }}
              />
            </View>
          </View>
        </View>
      ))}
    </View>
  );
}

export function MeterRows({ split, theme }: { split: Split; theme: Theme }) {
  return (
    <View style={{ gap: 10 }}>
      {split.items.map((r) => (
        <View
          key={r.label}
          style={{ gap: 3 }}
          accessible
          accessibilityLabel={`${r.label}: ${r.value}% done`}
        >
          <View style={styles.legendRow}>
            <Text style={[styles.legendLabel, { color: theme.colors.text }]} numberOfLines={1}>
              {r.label}
            </Text>
            <Text style={[styles.legendValue, { color: theme.colors.text }]}>{r.value}%</Text>
          </View>
          <Meter value={r.value} tone={r.value >= 100 ? 'good' : 'neutral'} theme={theme} />
        </View>
      ))}
    </View>
  );
}

/** Money over time: a line with a soft area and the current week marked. */
export function MoneyLine({
  series,
  theme,
}: {
  series: NonNullable<Insights['series']>;
  theme: Theme;
}) {
  const w = 320;
  const h = 90;
  const pts = series.points;
  const max = Math.max(1, ...pts.map((p) => p.value));
  const x = (i: number) => (pts.length > 1 ? (i / (pts.length - 1)) * (w - 8) + 4 : w / 2);
  const y = (v: number) => h - 4 - (v / max) * (h - 10);
  const line = pts.map((p, i) => `${i === 0 ? 'M' : 'L'}${x(i)},${y(p.value)}`).join(' ');
  const last = pts[pts.length - 1];
  return (
    <Svg
      width="100%"
      height={h}
      viewBox={`0 0 ${w} ${h}`}
      preserveAspectRatio="none"
      accessibilityLabel={`${series.title}: ${pts.map((p) => `${weekLabel(p.key)} ${formatRands(p.value)}`).join(', ')}`}
    >
      <Path
        d={`${line} L${x(pts.length - 1)},${h} L${x(0)},${h} Z`}
        fill={slot(theme, 0)}
        opacity={0.12}
      />
      <Path d={line} fill="none" stroke={slot(theme, 0)} strokeWidth={2.5} strokeLinejoin="round" />
      {last ? (
        <Circle
          cx={x(pts.length - 1)}
          cy={y(last.value)}
          r={4}
          fill={slot(theme, 0)}
          stroke={theme.colors.surface}
          strokeWidth={2}
        />
      ) : null}
    </Svg>
  );
}

export function Timeline({
  data,
  theme,
}: {
  data: NonNullable<Insights['timeline']>;
  theme: Theme;
}) {
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  return (
    <View
      style={{
        gap: 10,
        borderLeftWidth: 2,
        borderColor: theme.colors.border,
        paddingLeft: 14,
        marginLeft: 4,
      }}
    >
      {data.items.map((it) => {
        const days = Math.round(
          (new Date(`${it.date}T00:00:00`).getTime() - today.getTime()) / 86_400_000,
        );
        const when =
          days < 0
            ? `${-days} days ago`
            : days === 0
              ? 'Today'
              : `in ${days} ${days === 1 ? 'day' : 'days'}`;
        const colour =
          it.tone === 'bad'
            ? theme.colors.danger
            : it.tone === 'warn'
              ? theme.colors.warning
              : theme.colors.textMuted;
        return (
          <View
            key={`${it.date}${it.label}`}
            style={styles.legendRow}
            accessible
            accessibilityLabel={`${it.label}, ${when}`}
          >
            <View
              style={[styles.dot, { backgroundColor: colour, borderColor: theme.colors.surface }]}
            />
            <Text style={[styles.legendLabel, { color: theme.colors.text }]} numberOfLines={1}>
              {it.label}
            </Text>
            <Text
              style={[
                styles.small,
                { color: colour, fontWeight: it.tone === 'neutral' ? '400' : '700' },
              ]}
            >
              {when}
            </Text>
          </View>
        );
      })}
    </View>
  );
}

export function HeatGrid({
  data,
  theme,
}: {
  data: NonNullable<Insights['heatmap']>;
  theme: Theme;
}) {
  const max = Math.max(1, ...data.values.flat());
  const step = (v: number) => (v === 0 ? -1 : Math.min(5, Math.floor((v / max) * 5.999)));
  return (
    <View style={{ gap: 3 }} accessibilityLabel={data.title}>
      <View style={styles.heatRow}>
        <Text style={[styles.heatHead, { color: theme.colors.textMuted }]} />
        {data.cols.map((c, j) => (
          <Text key={c} style={[styles.heatCol, { color: theme.colors.textMuted }]}>
            {j % 2 === 0 ? c : ''}
          </Text>
        ))}
      </View>
      {data.rows.map((r, i) => (
        <View key={r} style={styles.heatRow}>
          <Text style={[styles.heatHead, { color: theme.colors.textMuted }]}>{r}</Text>
          {data.cols.map((c, j) => {
            const v = data.values[i]?.[j] ?? 0;
            const s = step(v);
            return (
              <View
                key={c}
                accessible
                accessibilityLabel={`${r} ${c}:00, ${v}`}
                style={[
                  styles.heatCell,
                  {
                    backgroundColor: s < 0 ? theme.colors.background : SEQ[s],
                    borderColor: theme.colors.border,
                    borderWidth: s < 0 ? StyleSheet.hairlineWidth : 0,
                  },
                ]}
              />
            );
          })}
        </View>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  track: { height: 7, borderRadius: 4, marginTop: 6, overflow: 'visible' },
  fill: { height: 7, borderRadius: 4 },
  target: { position: 'absolute', top: -4, width: 2, height: 15, borderRadius: 1, marginLeft: -1 },
  small: { fontSize: 12 },
  legendRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  swatch: { width: 10, height: 10, borderRadius: 2 },
  legendLabel: { flex: 1, fontSize: 14 },
  legendValue: { fontSize: 14, fontWeight: '700', fontVariant: ['tabular-nums'] },
  dot: { width: 12, height: 12, borderRadius: 6, borderWidth: 2, marginLeft: -21 },
  heatRow: { flexDirection: 'row', alignItems: 'center', gap: 3 },
  heatHead: { width: 30, fontSize: 11 },
  heatCol: { width: 20, fontSize: 10, textAlign: 'center' },
  heatCell: { width: 20, height: 18, borderRadius: 3 },
});

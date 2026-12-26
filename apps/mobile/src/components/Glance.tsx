import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { router } from 'expo-router';
import Svg, { Path } from 'react-native-svg';
import type { Theme } from '@uwh/design-tokens';
import { clientFor, session } from '@/lib/api';
import {
  Delta,
  Funnel,
  HeatGrid,
  Meter,
  MeterRows,
  MoneyLine,
  Ranked,
  SegmentedBar,
  Sparkline,
  Timeline,
} from './Viz';
import {
  formatKpi,
  formatRands,
  loadInsights,
  weekLabel,
  type Insights,
  type Kpi,
} from '@/lib/insights';

/**
 * "At a glance" on a phone screen (Sprint 53F, ADR-0146): two tiles a row, an
 * eight-week bar chart and the biggest few of a split. The person's own access
 * decides the numbers; without access the section isn't shown at all.
 */
export function toneColour(theme: Theme, tone: Kpi['tone']): string {
  return tone === 'good'
    ? theme.colors.success
    : tone === 'warn'
      ? theme.colors.warning
      : tone === 'bad'
        ? theme.colors.danger
        : theme.colors.text;
}

const toneWords: Record<Kpi['tone'], string> = {
  good: 'looking good',
  warn: 'worth a look',
  bad: 'needs attention',
  neutral: '',
};

export function KpiTile({ kpi, theme }: { kpi: Kpi; theme: Theme }) {
  const body = (
    <View
      style={[
        styles.tile,
        { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
      ]}
      accessible
      accessibilityLabel={`${kpi.label}: ${formatKpi(kpi.value, kpi.format)}${toneWords[kpi.tone] ? `, ${toneWords[kpi.tone]}` : ''}`}
    >
      <View
        style={[
          styles.stripe,
          {
            backgroundColor:
              kpi.tone === 'neutral' ? theme.colors.border : toneColour(theme, kpi.tone),
          },
        ]}
      />
      <Text
        style={[styles.value, { color: toneColour(theme, kpi.tone) }]}
        numberOfLines={1}
        adjustsFontSizeToFit
      >
        {formatKpi(kpi.value, kpi.format)}
      </Text>
      <Text style={[styles.label, { color: theme.colors.textMuted }]} numberOfLines={2}>
        {kpi.label}
      </Text>
      {kpi.format === 'percent' && kpi.value !== null ? (
        <Meter value={kpi.value} target={kpi.target} tone={kpi.tone} theme={theme} />
      ) : null}
      {kpi.spark && kpi.spark.length > 1 ? (
        <View style={styles.sparkRow}>
          <Delta delta={kpi.delta} theme={theme} />
          <Sparkline values={kpi.spark} theme={theme} />
        </View>
      ) : null}
      {kpi.hint ? (
        <Text style={[styles.hint, { color: theme.colors.textMuted }]} numberOfLines={1}>
          {kpi.hint}
        </Text>
      ) : null}
    </View>
  );
  return kpi.link ? (
    <Pressable
      style={styles.cell}
      accessibilityRole="link"
      onPress={() => router.push(kpi.link as never)}
    >
      {body}
    </Pressable>
  ) : (
    <View style={styles.cell}>{body}</View>
  );
}

/** Eight bars with the first and last week under them; the total sits on the right. */
export function TrendBars({
  series,
  theme,
}: {
  series: NonNullable<Insights['series']>;
  theme: Theme;
}) {
  const w = 320;
  const h = 90;
  const max = Math.max(1, ...series.points.map((p) => p.value));
  const slot = w / Math.max(1, series.points.length);
  const bar = Math.min(22, slot - 8);
  const total = series.points.reduce((t, p) => t + p.value, 0);
  const money = series.unit === 'rands';
  const last = series.points[series.points.length - 1];
  return (
    <View
      style={[
        styles.card,
        { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
      ]}
      accessible
      accessibilityLabel={`${series.title}. ${series.points.map((p) => `${weekLabel(p.key)}: ${money ? formatRands(p.value) : p.value}`).join(', ')}`}
    >
      <View style={styles.cardHead}>
        <Text style={[styles.cardTitle, { color: theme.colors.text }]}>{series.title}</Text>
        <Text style={[styles.hint, { color: theme.colors.textMuted }]}>
          Total {money ? formatRands(total) : total.toLocaleString('en-ZA')}
        </Text>
      </View>
      {money ? <MoneyLine series={series} theme={theme} /> : null}
      <Svg width="100%" height={money ? 0 : h} viewBox={`0 0 ${w} ${h}`} preserveAspectRatio="none">
        {money
          ? null
          : series.points.map((p, i) => {
              const bh = Math.max(p.value > 0 ? 3 : 0, (p.value / max) * (h - 4));
              const x = i * slot + (slot - bar) / 2;
              const y = h - bh;
              const r = Math.min(4, bar / 2, bh);
              const d = `M${x},${h} V${y + r} Q${x},${y} ${x + r},${y} H${x + bar - r} Q${x + bar},${y} ${x + bar},${y + r} V${h} Z`;
              return (
                <Path
                  key={p.key}
                  d={d}
                  fill={
                    i === series.points.length - 1 ? theme.colors.brand : `${theme.colors.brand}99`
                  }
                />
              );
            })}
      </Svg>
      <View style={styles.axis}>
        <Text style={[styles.hint, { color: theme.colors.textMuted }]}>
          {series.points[0] ? weekLabel(series.points[0].key) : ''}
        </Text>
        <Text style={[styles.hint, { color: theme.colors.textMuted }]}>
          {last ? `This week: ${money ? formatRands(last.value) : last.value}` : ''}
        </Text>
      </View>
    </View>
  );
}

export function SplitBars({
  breakdown,
  theme,
}: {
  breakdown: NonNullable<Insights['breakdown']>;
  theme: Theme;
}) {
  const kind = breakdown.kind;
  if (kind && kind !== 'bars') {
    return (
      <View
        style={[
          styles.card,
          { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
        ]}
      >
        <Text style={[styles.cardTitle, { color: theme.colors.text }]}>{breakdown.title}</Text>
        {kind === 'segments' ? <SegmentedBar split={breakdown} theme={theme} /> : null}
        {kind === 'funnel' ? <Funnel split={breakdown} theme={theme} /> : null}
        {kind === 'ranked' ? <Ranked split={breakdown} theme={theme} /> : null}
        {kind === 'meters' ? <MeterRows split={breakdown} theme={theme} /> : null}
      </View>
    );
  }
  const items = breakdown.items.slice(0, 5);
  const max = Math.max(1, ...items.map((i) => i.value));
  return (
    <View
      style={[
        styles.card,
        { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
      ]}
    >
      <Text style={[styles.cardTitle, { color: theme.colors.text }]}>{breakdown.title}</Text>
      {items.map((i) => (
        <View
          key={i.label}
          style={styles.splitRow}
          accessible
          accessibilityLabel={`${i.label}: ${breakdown.format === 'rands' ? formatRands(i.value) : i.value}`}
        >
          <View style={styles.splitHead}>
            <Text style={[styles.splitLabel, { color: theme.colors.text }]} numberOfLines={1}>
              {i.label}
            </Text>
            <Text style={[styles.splitValue, { color: theme.colors.text }]}>
              {breakdown.format === 'rands'
                ? formatRands(i.value)
                : i.value.toLocaleString('en-ZA')}
            </Text>
          </View>
          <View style={[styles.track, { backgroundColor: theme.colors.border }]}>
            <View
              style={[
                styles.fill,
                {
                  width: `${Math.max(2, (i.value / max) * 100)}%`,
                  backgroundColor: theme.colors.brand,
                },
              ]}
            />
          </View>
        </View>
      ))}
    </View>
  );
}

export function Glance({
  module,
  theme,
  companyId,
  title = 'At a glance',
  compact = true,
  tiles = true,
}: {
  module: string;
  theme: Theme;
  companyId?: string | null;
  title?: string;
  /**
   * Tiles only, with the charts one tap away (the default on a phone, so the day's work
   * stays above the fold). Pass false to open the charts straight away.
   */
  compact?: boolean;
  /** Leave out the tiles where the screen already shows its own numbers. */
  tiles?: boolean;
}) {
  const [data, setData] = useState<Insights | null | undefined>(undefined);
  const [open, setOpen] = useState(!compact);
  useEffect(() => {
    let live = true;
    void (async () => {
      const host = await session.workspaceHost();
      if (!host) return live && setData(null);
      const answer = await loadInsights(clientFor(host), module, companyId);
      if (live) setData(answer);
    })();
    return () => {
      live = false;
    };
  }, [module, companyId]);

  if (data === null) return null;
  const hasSeries = !!data?.series && data.series.points.some((p) => p.value > 0);
  const hasSplit = !!data?.breakdown && data.breakdown.items.length > 0;
  const hasHeat = !!data?.heatmap && data.heatmap.values.some((r) => r.some((v) => v > 0));
  const hasTimeline = !!data?.timeline && data.timeline.items.length > 0;
  if (data && !tiles && !hasSeries && !hasSplit && !hasHeat && !hasTimeline) return null;
  return (
    <View style={styles.section} accessibilityLabel={title}>
      <View style={styles.sectionHead}>
        <Text style={[styles.sectionTitle, { color: theme.colors.textMuted }]}>
          {title.toUpperCase()}
        </Text>
        {compact && (hasSeries || hasSplit || hasHeat || hasTimeline) ? (
          <Pressable onPress={() => setOpen((o) => !o)} accessibilityRole="button" hitSlop={10}>
            <Text style={[styles.toggle, { color: theme.colors.brand }]}>
              {open ? 'Hide trends' : 'Show trends'}
            </Text>
          </Pressable>
        ) : null}
      </View>
      {data === undefined ? (
        <View style={styles.grid}>
          {[0, 1, 2, 3].map((i) => (
            <View key={i} style={styles.cell}>
              <View
                style={[
                  styles.tile,
                  styles.skeleton,
                  { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
                ]}
              />
            </View>
          ))}
        </View>
      ) : (
        <>
          {tiles ? (
            <View style={styles.grid}>
              {data.kpis.map((k) => (
                <KpiTile key={k.key} kpi={k} theme={theme} />
              ))}
            </View>
          ) : null}
          {open && hasSeries && data.series ? (
            <TrendBars series={data.series} theme={theme} />
          ) : null}
          {open && hasSplit && data.breakdown ? (
            <SplitBars breakdown={data.breakdown} theme={theme} />
          ) : null}
          {open && hasTimeline && data.timeline ? (
            <View
              style={[
                styles.card,
                { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
              ]}
            >
              <Text style={[styles.cardTitle, { color: theme.colors.text }]}>
                {data.timeline.title}
              </Text>
              <Timeline data={data.timeline} theme={theme} />
            </View>
          ) : null}
          {open && hasHeat && data.heatmap ? (
            <View
              style={[
                styles.card,
                { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
              ]}
            >
              <Text style={[styles.cardTitle, { color: theme.colors.text }]}>
                {data.heatmap.title}
              </Text>
              <HeatGrid data={data.heatmap} theme={theme} />
            </View>
          ) : null}
        </>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  section: { gap: 10, marginBottom: 16 },
  sectionHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  sectionTitle: { fontSize: 12, fontWeight: '700', letterSpacing: 0.6 },
  toggle: { fontSize: 14, fontWeight: '600' },
  grid: { flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -5 },
  cell: { width: '50%', padding: 5 },
  tile: {
    borderWidth: 1,
    borderRadius: 12,
    paddingVertical: 12,
    paddingLeft: 16,
    paddingRight: 10,
    minHeight: 76,
    overflow: 'hidden',
  },
  skeleton: { opacity: 0.6 },
  stripe: {
    position: 'absolute',
    left: 0,
    top: 12,
    bottom: 12,
    width: 4,
    borderTopRightRadius: 4,
    borderBottomRightRadius: 4,
  },
  value: { fontSize: 21, fontWeight: '800', fontVariant: ['tabular-nums'] },
  label: { fontSize: 13, marginTop: 2 },
  hint: { fontSize: 12 },
  sparkRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'flex-end',
    marginTop: 4,
  },
  card: { borderWidth: 1, borderRadius: 12, padding: 14, gap: 10 },
  cardHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'baseline' },
  cardTitle: { fontSize: 15, fontWeight: '700' },
  axis: { flexDirection: 'row', justifyContent: 'space-between' },
  splitRow: { gap: 4 },
  splitHead: { flexDirection: 'row', justifyContent: 'space-between', gap: 8 },
  splitLabel: { fontSize: 14, flexShrink: 1 },
  splitValue: { fontSize: 14, fontWeight: '700', fontVariant: ['tabular-nums'] },
  track: { height: 6, borderRadius: 3, overflow: 'hidden' },
  fill: { height: 6, borderRadius: 3 },
});

import { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import type { Theme } from '@uwh/design-tokens';
import { clientFor, session } from '@/lib/api';
import { formatKpi, loadSummary, type Kpi } from '@/lib/insights';
import { toneColour } from './Glance';

/** A record's key figures on its phone screen (Sprint 53E–F, ADR-0146). Hidden without access. */
export function Summary({
  subject,
  id,
  theme,
}: {
  subject: string;
  id: string | undefined;
  theme: Theme;
}) {
  const [figures, setFigures] = useState<Kpi[] | null | undefined>(undefined);
  useEffect(() => {
    let live = true;
    void (async () => {
      const host = await session.workspaceHost();
      if (!host || !id) return live && setFigures(null);
      const answer = await loadSummary(clientFor(host), subject, id);
      if (live) setFigures(answer);
    })();
    return () => {
      live = false;
    };
  }, [subject, id]);
  if (!figures || figures.length === 0) return null;
  return (
    <View
      style={[
        styles.strip,
        { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
      ]}
      accessibilityLabel="Summary"
    >
      {figures.map((k) => (
        <View
          key={k.key}
          style={[styles.item, { borderColor: theme.colors.border }]}
          accessible
          accessibilityLabel={`${k.label}: ${formatKpi(k.value, k.format)}`}
        >
          <Text style={[styles.label, { color: theme.colors.textMuted }]} numberOfLines={2}>
            {k.label}
          </Text>
          <Text
            style={[styles.value, { color: toneColour(theme, k.tone) }]}
            numberOfLines={1}
            adjustsFontSizeToFit
          >
            {formatKpi(k.value, k.format)}
          </Text>
          {k.hint ? (
            <Text style={[styles.hint, { color: theme.colors.textMuted }]} numberOfLines={1}>
              {k.hint}
            </Text>
          ) : null}
        </View>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  strip: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    borderWidth: 1,
    borderRadius: 12,
    overflow: 'hidden',
    marginBottom: 14,
  },
  item: {
    width: '50%',
    paddingVertical: 10,
    paddingHorizontal: 14,
    borderTopWidth: StyleSheet.hairlineWidth,
    borderLeftWidth: StyleSheet.hairlineWidth,
    marginTop: -StyleSheet.hairlineWidth,
    marginLeft: -StyleSheet.hairlineWidth,
  },
  label: { fontSize: 12 },
  value: { fontSize: 18, fontWeight: '800', fontVariant: ['tabular-nums'] },
  hint: { fontSize: 11 },
});

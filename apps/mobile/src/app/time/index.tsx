import { useCallback, useEffect, useState } from 'react';
import { Glance } from '@/components/Glance';
import { Stack, useFocusEffect } from 'expo-router';
import {
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import { clientFor, session } from '@/lib/api';
import { myJobs, type Job } from '@/lib/jobs';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';
import {
  addTime,
  clock,
  elapsed,
  hours,
  logCompanies,
  parseDuration,
  running as getRunning,
  start,
  stop,
  stoppedAt,
  week,
  type Running,
  type WeekSummary,
} from '@/lib/time';

/**
 * The timesheet on the phone (Sprint 24B): one tap starts a timer on one of
 * my jobs, Stop saves it, and forgotten time can be added with a note.
 */
export default function TimeScreen() {
  const theme = resolveTheme(undefined, useMode().mode);
  const [company, setCompany] = useState<string | null>(null);
  const [run, setRun] = useState<Running | null>(null);
  const [jobs, setJobs] = useState<Job[]>([]);
  const [summary, setSummary] = useState<WeekSummary | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [now, setNow] = useState(() => Date.now());
  const [stopAt, setStopAt] = useState('');
  const [adding, setAdding] = useState<{ job: Job | null; text: string; note: string } | null>(
    null,
  );

  const load = useCallback(async () => {
    const host = await session.workspaceHost();
    if (host) {
      const api = clientFor(host);
      const c = (await logCompanies(api))[0]?.id ?? null;
      setCompany(c);
      setRun(await getRunning(api));
      setJobs((await myJobs(api)).filter((j) => j.company_id === c));
      setSummary(c ? await week(api, c) : null);
    }
    setLoading(false);
  }, []);

  useEffect(() => {
    void (async () => {
      await load();
    })();
  }, [load]);
  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );
  useEffect(() => {
    if (!run) return;
    const t = setInterval(() => setNow(Date.now()), 15_000);
    return () => clearInterval(t);
  }, [run]);

  async function act(
    fn: (api: ReturnType<typeof clientFor>) => Promise<string | null>,
    done: string,
  ) {
    const host = await session.workspaceHost();
    if (!host) return;
    setBusy(true);
    const error = await fn(clientFor(host));
    setBusy(false);
    setMessage(error ?? done);
    if (!error) await load();
  }

  const todayIndex = summary
    ? Math.round(
        (Date.parse(`${summary.today}T00:00:00Z`) - Date.parse(`${summary.week_start}T00:00:00Z`)) /
          86_400_000,
      )
    : 0;
  const card = [
    css.card,
    { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
  ];

  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.page}
      keyboardShouldPersistTaps="handled"
      refreshControl={
        <RefreshControl refreshing={loading} onRefresh={() => (setLoading(true), void load())} />
      }
    >
      <Stack.Screen options={{ title: 'Timesheet' }} />
      <Glance module="time" theme={theme} companyId={company} />
      {summary ? (
        <Text style={{ color: theme.colors.textMuted }} accessibilityRole="summary">
          Today {hours(summary.totals[todayIndex] ?? 0)} · this week {hours(summary.total)}
          {summary.locked ? ' · sent for approval' : ''}
        </Text>
      ) : null}
      {message ? (
        <Text
          accessibilityLiveRegion="polite"
          style={{ color: theme.colors.text, fontWeight: '600' }}
        >
          {message}
        </Text>
      ) : null}

      {run ? (
        <View
          style={[
            card,
            { borderColor: run.long ? theme.colors.warning : theme.colors.brand, borderWidth: 2 },
          ]}
        >
          <Text
            style={[css.clock, { color: theme.colors.text }]}
            accessibilityLabel={`Running for ${hours(elapsed(run, now))}`}
          >
            {clock(elapsed(run, now))}
          </Text>
          <Text style={{ color: theme.colors.text, fontWeight: '700', fontSize: 16 }}>
            {run.job ? `${run.job.reference} ${run.job.title}` : 'General time'}
          </Text>
          {run.long ? (
            <>
              <Text style={{ color: theme.colors.text }}>
                Still going? Type when you stopped (like 17:00).
              </Text>
              <TextInput
                value={stopAt}
                onChangeText={setStopAt}
                placeholder="17:00"
                accessibilityLabel="When you stopped"
                keyboardType="numbers-and-punctuation"
                style={[css.input, { borderColor: theme.colors.border, color: theme.colors.text }]}
              />
            </>
          ) : null}
          <Pressable
            accessibilityRole="button"
            disabled={busy || (run.long && !stoppedAt(run.started_at, stopAt))}
            onPress={() =>
              void act(
                (api) => stop(api, run.long ? stoppedAt(run.started_at, stopAt) : null),
                `Saved${run.job ? ` on ${run.job.reference}` : ''}.`,
              )
            }
            style={[
              css.big,
              {
                backgroundColor: theme.colors.danger,
                opacity: busy || (run.long && !stoppedAt(run.started_at, stopAt)) ? 0.5 : 1,
              },
            ]}
          >
            <Ionicons name="pause" size={22} color="#fff" />
            <Text style={css.bigText}>Stop</Text>
          </Pressable>
        </View>
      ) : null}

      {company && !summary?.locked ? (
        <>
          <Text style={[css.heading, { color: theme.colors.text }]}>
            {run ? 'Switch the timer to' : 'Start the timer on'}
          </Text>
          {[null, ...jobs]
            .filter((j) => (j?.id ?? null) !== (run?.job?.id ?? 'none'))
            .map((j) => (
              <Pressable
                key={j?.id ?? 'general'}
                accessibilityRole="button"
                accessibilityLabel={`Start the timer on ${j ? `${j.reference} ${j.title}` : 'general time'}`}
                disabled={busy}
                onPress={() =>
                  void act(
                    (api) => start(api, company, j?.id ?? null),
                    `Timer started${j ? ` on ${j.reference}` : ''}.`,
                  )
                }
                style={[card, css.row]}
              >
                <Ionicons name="play-circle" size={30} color={theme.colors.brand} />
                <View style={{ flex: 1 }}>
                  <Text style={{ color: theme.colors.text, fontWeight: '600' }} numberOfLines={1}>
                    {j ? j.title : 'General time'}
                  </Text>
                  <Text style={{ color: theme.colors.textMuted, fontSize: 12 }}>
                    {j ? j.reference : 'Not on a job'}
                  </Text>
                </View>
              </Pressable>
            ))}

          {adding ? (
            <View style={card}>
              <Text style={{ color: theme.colors.text, fontWeight: '700' }}>
                Add time from today{adding.job ? ` on ${adding.job.reference}` : ''}
              </Text>
              <TextInput
                value={adding.text}
                onChangeText={(text) => setAdding({ ...adding, text })}
                placeholder="How long? 1:30 or 1.5"
                accessibilityLabel="How long"
                style={[css.input, { borderColor: theme.colors.border, color: theme.colors.text }]}
              />
              <TextInput
                value={adding.note}
                onChangeText={(note) => setAdding({ ...adding, note })}
                placeholder="What you did (optional)"
                accessibilityLabel="What you did"
                maxLength={500}
                style={[css.input, { borderColor: theme.colors.border, color: theme.colors.text }]}
              />
              <View style={css.row}>
                {[null, ...jobs.slice(0, 4)].map((j) => (
                  <Pressable
                    key={j?.id ?? 'g'}
                    accessibilityRole="button"
                    accessibilityState={{ selected: adding.job?.id === j?.id }}
                    onPress={() => setAdding({ ...adding, job: j })}
                    style={[
                      css.chip,
                      {
                        borderColor:
                          adding.job?.id === j?.id ? theme.colors.brand : theme.colors.border,
                      },
                    ]}
                  >
                    <Text style={{ color: theme.colors.text, fontSize: 12 }}>
                      {j ? j.reference : 'General'}
                    </Text>
                  </Pressable>
                ))}
              </View>
              <Pressable
                accessibilityRole="button"
                disabled={busy || !parseDuration(adding.text)}
                onPress={() => {
                  const minutes = parseDuration(adding.text) ?? 0;
                  void act(
                    (api) =>
                      addTime(
                        api,
                        company,
                        adding.job?.id ?? null,
                        summary?.today ?? new Date().toISOString().slice(0, 10),
                        minutes,
                        adding.note,
                      ),
                    `Added ${hours(minutes)}.`,
                  ).then(() => setAdding(null));
                }}
                style={[
                  css.big,
                  {
                    backgroundColor: theme.colors.brand,
                    opacity: busy || !parseDuration(adding.text) ? 0.5 : 1,
                  },
                ]}
              >
                <Text style={[css.bigText, { color: theme.colors.brandContrast }]}>Save</Text>
              </Pressable>
            </View>
          ) : (
            <Pressable
              accessibilityRole="button"
              onPress={() => setAdding({ job: jobs[0] ?? null, text: '', note: '' })}
              style={[card, css.row]}
            >
              <Ionicons name="add-circle-outline" size={26} color={theme.colors.brand} />
              <Text style={{ color: theme.colors.text, fontWeight: '600' }}>
                Add time I forgot to time
              </Text>
            </Pressable>
          )}
          <Text style={{ color: theme.colors.textMuted, fontSize: 12 }}>
            Fix hours and send the week from the web timesheet.
          </Text>
        </>
      ) : null}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 12 },
  card: { borderWidth: 1, borderRadius: 12, padding: 14, gap: 8 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12, flexWrap: 'wrap' },
  clock: { fontSize: 44, fontWeight: '800', fontVariant: ['tabular-nums'] },
  heading: { fontSize: 15, fontWeight: '700', marginTop: 8 },
  big: {
    minHeight: 52,
    borderRadius: 10,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
  },
  bigText: { color: '#fff', fontWeight: '700', fontSize: 17 },
  input: { borderWidth: 1, borderRadius: 8, minHeight: 48, paddingHorizontal: 12, fontSize: 16 },
  chip: {
    borderWidth: 1,
    borderRadius: 999,
    paddingHorizontal: 12,
    minHeight: 36,
    justifyContent: 'center',
  },
});

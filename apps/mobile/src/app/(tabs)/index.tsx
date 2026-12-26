import { useEffect, useState } from 'react';
import { Redirect, router } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { asProblem, problemCode } from '@uwh/api-client';
import { t } from '@uwh/i18n';
import { resolveTheme } from '@/lib/theme';
import { StatusBadge } from '@/components/StatusBadge';
import { CompanyHeader } from '@/components/CompanyHeader';
import { Avatar, priorityColour } from '@/components/Avatar';
import { clientFor, session } from '@/lib/api';
import { companies as loadCompanies, type CompanyBranding } from '@/lib/branding';
import { dueLabel, myTasks, statusesLookup, type Job, type JobTask } from '@/lib/jobs';
import { TaskRow } from '@/components/TaskRow';
import { flush, keepForOffline, myJobsOffline } from '@/lib/offline';
import { registerForPush } from '@/lib/push';
import { dueMessage } from '@/lib/twoFactor';
import { useMode } from '@/lib/useMode';
import { Glance } from '@/components/Glance';
import { greeting } from '@/lib/greeting';

/**
 * The trade's own numbers on Home (Sprint 53F): an industry pack switches on its modules,
 * and a module that's off for the company answers "not found", so only the trade's show.
 */
const INDUSTRY = [
  { key: 'property', title: 'Properties at a glance' },
  { key: 'delivery', title: 'Deliveries at a glance' },
  { key: 'field', title: 'Visits at a glance' },
  { key: 'bookings', title: 'Bookings at a glance' },
];

function today(): string {
  return new Date().toLocaleDateString('en-ZA', { weekday: 'long', day: 'numeric', month: 'long' });
}

type State =
  | { kind: 'loading' }
  | { kind: 'signed-out'; to: '/workspace' | '/sign-in' | '/two-factor-setup' }
  | {
      kind: 'ready';
      name: string;
      workspace: string;
      companies: CompanyBranding[];
      active: CompanyBranding | null;
      twoFactorDueAt: string | null;
      jobs: Job[];
      tasks: JobTask[];
      offlineSince: string | null;
      notice: string | null;
    };

/** "My work" home screen, branded with the active company. Jobs arrive in Sprint 7. */
export default function MyWorkScreen() {
  const [state, setState] = useState<State>({ kind: 'loading' });
  const { mode } = useMode();

  useEffect(() => {
    void (async () => {
      const host = await session.workspaceHost();
      if (!host) return setState({ kind: 'signed-out', to: '/workspace' });
      if (!(await session.accessToken())) return setState({ kind: 'signed-out', to: '/sign-in' });
      const api = clientFor(host);
      const meResult = await api.GET('/me').catch(() => null);
      if (meResult === null) {
        // No signal: show the work saved on this phone.
        const saved = await myJobsOffline(api);
        return setState({
          kind: 'ready',
          name: '',
          workspace: host,
          companies: [],
          active: null,
          twoFactorDueAt: null,
          jobs: saved.jobs,
          tasks: [],
          offlineSince: saved.savedAt ?? new Date(0).toISOString(),
          notice: null,
        });
      }
      const { data, error } = meResult;
      if (!data) {
        const setup = problemCode(asProblem(error)) === 'two-factor-setup-required';
        return setState({ kind: 'signed-out', to: setup ? '/two-factor-setup' : '/sign-in' });
      }
      const me = (
        data as unknown as {
          data: {
            user: { name: string };
            workspace: { name: string } | null;
            two_factor_due_at?: string | null;
          };
        }
      ).data;
      const [list, mine, sent, tasks] = await Promise.all([
        loadCompanies(api),
        myJobsOffline(api),
        flush(api),
        myTasks(api),
      ]);
      const jobs = mine.jobs;
      void keepForOffline(api, jobs, statusesLookup(api)).catch(() => 0);
      void registerForPush(api).catch(() => null);
      const activeId = await session.activeCompanyId();
      setState({
        kind: 'ready',
        name: me.user.name,
        workspace: me.workspace?.name ?? host,
        companies: list,
        active: list.find((c) => c.id === activeId) ?? list[0] ?? null,
        twoFactorDueAt: me.two_factor_due_at ?? null,
        jobs,
        tasks,
        offlineSince: mine.offline ? mine.savedAt : null,
        notice:
          sent.sent > 0 || sent.refused.length > 0
            ? [
                sent.sent > 0
                  ? `${sent.sent} change${sent.sent === 1 ? '' : 's'} made offline ${sent.sent === 1 ? 'was' : 'were'} sent.`
                  : '',
                ...sent.refused,
              ]
                .filter(Boolean)
                .join(' ')
            : null,
      });
    })();
  }, []);

  if (state.kind === 'signed-out') return <Redirect href={state.to} />;

  const active = state.kind === 'ready' ? state.active : null;
  const theme = resolveTheme(
    active?.brand_color ? { primaryColor: active.brand_color } : undefined,
    mode,
  );

  async function tickMine(task: JobTask) {
    const host = await session.workspaceHost();
    if (!host) return;
    setState((st) =>
      st.kind === 'ready' ? { ...st, tasks: st.tasks.filter((t) => t.id !== task.id) } : st,
    );
    const result = await clientFor(host)
      .PATCH('/job-tasks/{task}', {
        params: { path: { task: task.id } },
        body: { done: true } as never,
      })
      .catch(() => null);
    if (result === null || result.error)
      setState((st) =>
        st.kind === 'ready'
          ? {
              ...st,
              tasks: [task, ...st.tasks],
              notice:
                result === null
                  ? 'No signal: open the job to tick it off offline.'
                  : 'That didn’t work. Try again.',
            }
          : st,
      );
  }

  async function choose(company: CompanyBranding) {
    // Mobile switches in place: tokens belong to the group (ADR-0018).
    await session.setActiveCompanyId(company.id);
    setState((s) => (s.kind === 'ready' ? { ...s, active: company } : s));
  }

  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.screen}
    >
      {state.kind === 'ready' && state.offlineSince ? (
        <Text
          accessibilityRole="alert"
          style={[css.offline, { borderColor: theme.colors.warning, color: theme.colors.text }]}
        >
          No signal. Showing your work as saved at{' '}
          {new Date(state.offlineSince).toLocaleTimeString('en-ZA', {
            hour: '2-digit',
            minute: '2-digit',
          })}
          . Changes you make are sent when you’re back online.
        </Text>
      ) : null}
      {state.kind === 'ready' && state.notice ? (
        <Text accessibilityRole="alert" style={{ color: theme.colors.text }}>
          {state.notice}
        </Text>
      ) : null}
      {state.kind === 'ready' ? (
        <>
          <CompanyHeader company={active} fallbackName={state.workspace} theme={theme} />
          <Text style={[css.greeting, { color: theme.colors.text }]}>{greeting(state.name)}</Text>
          <Text style={[css.hello, { color: theme.colors.textMuted }]}>{today()}</Text>
          {state.twoFactorDueAt ? (
            <Pressable
              accessibilityRole="button"
              onPress={() => router.push('/two-factor-setup')}
              style={[
                css.notice,
                { borderColor: theme.colors.warning, backgroundColor: theme.colors.surface },
              ]}
            >
              <Text style={[css.body, { color: theme.colors.text }]}>
                {dueMessage(state.twoFactorDueAt)}
              </Text>
              <Text style={[css.body, { color: theme.colors.text, fontWeight: '700' }]}>
                Set it up now
              </Text>
            </Pressable>
          ) : null}
          {state.companies.length > 1 ? (
            <View style={css.switcher} accessibilityLabel="Company">
              {state.companies.map((c) => (
                <Pressable
                  key={c.id}
                  accessibilityRole="button"
                  accessibilityState={{ selected: c.id === active?.id }}
                  onPress={() => void choose(c)}
                  style={[
                    css.chip,
                    { borderColor: theme.colors.border },
                    c.id === active?.id ? { backgroundColor: theme.colors.brand } : null,
                  ]}
                >
                  <Text
                    style={{
                      color: c.id === active?.id ? theme.colors.brandContrast : theme.colors.text,
                      fontWeight: '600',
                    }}
                  >
                    {c.name}
                  </Text>
                </Pressable>
              ))}
            </View>
          ) : null}
          <Glance
            module="my-work"
            theme={theme}
            companyId={active?.id}
            title="My week at a glance"
          />
          {INDUSTRY.map((m) => (
            <Glance
              key={m.key}
              module={m.key}
              theme={theme}
              companyId={active?.id}
              title={m.title}
            />
          ))}
        </>
      ) : null}
      {state.kind === 'ready' && state.tasks.length > 0 ? (
        <View
          style={[
            css.card,
            {
              backgroundColor: theme.colors.surface,
              borderColor: theme.colors.border,
              paddingVertical: 12,
            },
          ]}
          accessibilityLabel="My tasks"
        >
          <Text style={[css.rowTitle, { color: theme.colors.text }]}>
            My tasks ({state.tasks.length})
          </Text>
          {state.tasks.map((t) => (
            <TaskRow
              key={t.id}
              task={t}
              theme={theme}
              canTick
              showJob
              onTick={() => void tickMine(t)}
            />
          ))}
        </View>
      ) : null}
      {state.kind === 'ready' && state.jobs.length > 0 ? (
        <View style={css.list} accessibilityLabel="My jobs">
          {state.jobs.map((job) => (
            <Pressable
              key={job.id}
              accessibilityRole="button"
              accessibilityLabel={`${job.title}, ${job.reference}, ${job.status_name}, ${job.priority} priority`}
              onPress={() => router.push(`/jobs/${job.id}`)}
              style={[
                css.row,
                css.jobRow,
                {
                  backgroundColor: theme.colors.surface,
                  borderColor: theme.colors.border,
                  borderLeftColor: priorityColour[job.priority] ?? theme.colors.border,
                },
              ]}
            >
              <View style={{ flex: 1, gap: 4 }}>
                <Text style={[css.rowTitle, { color: theme.colors.text }]}>{job.title}</Text>
                <Text style={{ color: theme.colors.textMuted, fontSize: 13 }}>
                  {job.reference} · {job.status_name}
                </Text>
                <Text
                  style={{
                    color: job.overdue ? theme.colors.danger : theme.colors.textMuted,
                    fontSize: 13,
                    fontWeight: job.overdue ? '700' : '400',
                  }}
                >
                  {dueLabel(job)}
                </Text>
              </View>
              <Avatar name={job.owner?.name ?? null} />
            </Pressable>
          ))}
        </View>
      ) : (
        <View
          style={[
            css.card,
            { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
          ]}
        >
          <Text style={[css.title, { color: theme.colors.text }]}>{"You're all caught up"}</Text>
          <Text style={[css.body, { color: theme.colors.textMuted }]}>
            {t('empty.myWork', { wording: active?.wording ?? {} })}
          </Text>
          <StatusBadge status="on_track" />
        </View>
      )}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  offline: { borderWidth: 1, borderRadius: 10, padding: 10 },
  screen: { flexGrow: 1, padding: 16, gap: 16 },
  greeting: { fontSize: 22, fontWeight: '800' },
  hello: { fontSize: 14 },
  switcher: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: { borderWidth: 1, borderRadius: 20, paddingHorizontal: 14, paddingVertical: 8 },
  notice: { borderWidth: 1, borderRadius: 12, padding: 14, gap: 6 },
  list: { gap: 8 },
  row: { borderWidth: 1, borderRadius: 12, padding: 14, gap: 4, minHeight: 44 },
  rowTitle: { fontSize: 16, fontWeight: '600' },
  jobRow: { flexDirection: 'row', alignItems: 'center', gap: 12, borderLeftWidth: 5 },
  card: { borderWidth: 1, borderRadius: 14, padding: 20, gap: 10 },
  title: { fontSize: 18, fontWeight: '700' },
  body: { fontSize: 15, lineHeight: 22 },
});

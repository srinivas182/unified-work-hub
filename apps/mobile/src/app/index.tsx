import { useEffect, useState } from 'react';
import { Redirect, router, Stack } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { asProblem, problemCode } from '@uwh/api-client';
import { t } from '@uwh/i18n';
import { resolveTheme } from '@/lib/theme';
import { StatusBadge } from '@/components/StatusBadge';
import { CompanyHeader } from '@/components/CompanyHeader';
import { clientFor, session } from '@/lib/api';
import { signOut } from '@/lib/auth';
import { companies as loadCompanies, type CompanyBranding } from '@/lib/branding';
import { dueLabel, statusesFor, type Job } from '@/lib/jobs';
import { flush, keepForOffline, myJobsOffline } from '@/lib/offline';
import { forgetPush, registerForPush } from '@/lib/push';
import { dueMessage } from '@/lib/twoFactor';
import { useMode } from '@/lib/useMode';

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
      const [list, mine, sent] = await Promise.all([
        loadCompanies(api),
        myJobsOffline(api),
        flush(api),
      ]);
      const jobs = mine.jobs;
      void keepForOffline(api, jobs, (j) => statusesFor(api, j)).catch(() => 0);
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

  async function onSignOut() {
    const host = await session.workspaceHost();
    if (host) {
      await forgetPush(clientFor(host));
      await signOut(clientFor(host), session);
    }
    router.replace('/sign-in');
  }

  async function choose(company: CompanyBranding) {
    // Mobile switches in place: tokens belong to the group (ADR-0018).
    await session.setActiveCompanyId(company.id);
    setState((s) => (s.kind === 'ready' ? { ...s, active: company } : s));
  }

  return (
    <View style={[css.screen, { backgroundColor: theme.colors.background }]}>
      <Stack.Screen options={{ title: t('nav.myWork') }} />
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
          <Text style={[css.hello, { color: theme.colors.textMuted }]}>
            Signed in as {state.name}
          </Text>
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
        </>
      ) : null}
      {state.kind === 'ready' && state.jobs.length > 0 ? (
        <View style={css.list} accessibilityLabel="My jobs">
          {state.jobs.map((job) => (
            <Pressable
              key={job.id}
              accessibilityRole="button"
              onPress={() => router.push(`/jobs/${job.id}`)}
              style={[
                css.row,
                { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
              ]}
            >
              <Text style={[css.rowTitle, { color: theme.colors.text }]}>{job.title}</Text>
              <Text style={{ color: theme.colors.textMuted, fontSize: 13 }}>
                {job.reference} · {job.status_name}
              </Text>
              <Text
                style={{
                  color: job.overdue ? theme.colors.danger : theme.colors.textMuted,
                  fontSize: 13,
                }}
              >
                {dueLabel(job)}
              </Text>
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
      {state.kind === 'ready' ? (
        <Pressable
          accessibilityRole="button"
          onPress={() => router.push('/inbox')}
          style={[
            css.row,
            { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
          ]}
        >
          <Text style={[css.rowTitle, { color: theme.colors.text }]}>Inbox</Text>
          <Text style={{ color: theme.colors.textMuted, fontSize: 13 }}>
            Customer emails that are yours or nobody’s yet
          </Text>
        </Pressable>
      ) : null}
      {state.kind === 'ready' ? (
        <Pressable
          accessibilityRole="button"
          onPress={() => router.push('/approvals')}
          style={[
            css.row,
            { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
          ]}
        >
          <Text style={[css.rowTitle, { color: theme.colors.text }]}>Approvals</Text>
          <Text style={{ color: theme.colors.textMuted, fontSize: 13 }}>
            Approve or reject what’s waiting for you
          </Text>
        </Pressable>
      ) : null}
      {state.kind === 'ready' ? (
        <Pressable
          accessibilityRole="button"
          onPress={() => router.push('/schedule')}
          style={[
            css.row,
            { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
          ]}
        >
          <Text style={[css.rowTitle, { color: theme.colors.text }]}>My schedule</Text>
          <Text style={{ color: theme.colors.textMuted, fontSize: 13 }}>
            Site visits, meetings and deadlines this week
          </Text>
        </Pressable>
      ) : null}
      {state.kind === 'ready' ? (
        <Pressable
          accessibilityRole="button"
          onPress={() => router.push('/ideas')}
          style={[
            css.row,
            { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
          ]}
        >
          <Text style={[css.rowTitle, { color: theme.colors.text }]}>Ideas and issues</Text>
          <Text style={{ color: theme.colors.textMuted, fontSize: 13 }}>
            Suggest an idea, report a problem, or choose light or dark
          </Text>
        </Pressable>
      ) : null}
      {state.kind === 'ready' ? (
        <Pressable
          accessibilityRole="button"
          onPress={() => router.push('/chat')}
          style={[
            css.row,
            { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
          ]}
        >
          <Text style={[css.rowTitle, { color: theme.colors.text }]}>Chat</Text>
          <Text style={{ color: theme.colors.textMuted, fontSize: 13 }}>
            Messages with your team
          </Text>
        </Pressable>
      ) : null}
      {state.kind === 'ready' ? (
        <Pressable accessibilityRole="button" onPress={() => void onSignOut()}>
          <Text style={[css.body, { color: theme.colors.text, fontWeight: '600' }]}>Sign out</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

const css = StyleSheet.create({
  offline: { borderWidth: 1, borderRadius: 10, padding: 10 },
  screen: { flex: 1, padding: 16, gap: 16 },
  hello: { fontSize: 14 },
  switcher: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: { borderWidth: 1, borderRadius: 20, paddingHorizontal: 14, paddingVertical: 8 },
  notice: { borderWidth: 1, borderRadius: 12, padding: 14, gap: 6 },
  list: { gap: 8 },
  row: { borderWidth: 1, borderRadius: 12, padding: 14, gap: 4, minHeight: 44 },
  rowTitle: { fontSize: 16, fontWeight: '600' },
  card: { borderWidth: 1, borderRadius: 14, padding: 20, gap: 10 },
  title: { fontSize: 18, fontWeight: '700' },
  body: { fontSize: 15, lineHeight: 22 },
});

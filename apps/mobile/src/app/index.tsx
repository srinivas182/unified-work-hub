import { useEffect, useState } from 'react';
import { Redirect, router, Stack } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { asProblem, problemCode } from '@uwh/api-client';
import { t } from '@uwh/i18n';
import { resolveTheme } from '@/lib/theme';
import { StatusBadge } from '@/components/StatusBadge';
import { clientFor, session } from '@/lib/api';
import { signOut } from '@/lib/auth';

type State =
  | { kind: 'loading' }
  | { kind: 'signed-out'; to: '/workspace' | '/sign-in' | '/two-factor-setup' }
  | { kind: 'ready'; name: string; workspace: string };

/** "My work" home screen. Jobs arrive in Sprint 7; for now it shows the empty state. */
export default function MyWorkScreen() {
  const theme = resolveTheme();
  const [state, setState] = useState<State>({ kind: 'loading' });

  useEffect(() => {
    void (async () => {
      const host = await session.workspaceHost();
      if (!host) return setState({ kind: 'signed-out', to: '/workspace' });
      if (!(await session.accessToken())) return setState({ kind: 'signed-out', to: '/sign-in' });
      const { data, error } = await clientFor(host).GET('/me');
      if (!data) {
        const setup = problemCode(asProblem(error)) === 'two-factor-setup-required';
        return setState({ kind: 'signed-out', to: setup ? '/two-factor-setup' : '/sign-in' });
      }
      const me = (
        data as unknown as { data: { user: { name: string }; workspace: { name: string } | null } }
      ).data;
      setState({ kind: 'ready', name: me.user.name, workspace: me.workspace?.name ?? host });
    })();
  }, []);

  if (state.kind === 'signed-out') return <Redirect href={state.to} />;

  async function onSignOut() {
    const host = await session.workspaceHost();
    if (host) await signOut(clientFor(host), session);
    router.replace('/sign-in');
  }

  return (
    <View style={[css.screen, { backgroundColor: theme.colors.background }]}>
      <Stack.Screen options={{ title: t('nav.myWork') }} />
      {state.kind === 'ready' ? (
        <Text style={[css.hello, { color: theme.colors.textMuted }]}>
          {state.name} · {state.workspace}
        </Text>
      ) : null}
      <View
        style={[
          css.card,
          { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
        ]}
      >
        <Text style={[css.title, { color: theme.colors.text }]}>{"You're all caught up"}</Text>
        <Text style={[css.body, { color: theme.colors.textMuted }]}>{t('empty.myWork')}</Text>
        <StatusBadge status="on_track" />
      </View>
      {state.kind === 'ready' ? (
        <Pressable accessibilityRole="button" onPress={() => void onSignOut()}>
          <Text style={[css.body, { color: theme.colors.text, fontWeight: '600' }]}>Sign out</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

const css = StyleSheet.create({
  screen: { flex: 1, padding: 16, gap: 16 },
  hello: { fontSize: 14 },
  card: { borderWidth: 1, borderRadius: 14, padding: 20, gap: 10 },
  title: { fontSize: 18, fontWeight: '700' },
  body: { fontSize: 15, lineHeight: 22 },
});

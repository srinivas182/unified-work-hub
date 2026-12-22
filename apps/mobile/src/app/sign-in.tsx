import { useEffect, useState } from 'react';
import { router, Stack } from 'expo-router';
import { Pressable, Text, View } from 'react-native';
import { problemCode, type ApiProblem } from '@uwh/api-client';
import { Field, Message, PrimaryButton, screen } from '@/components/Form';
import { clientFor, session } from '@/lib/api';
import * as WebBrowser from 'expo-web-browser';
import {
  completeTwoFactor,
  signIn,
  signInWithProvider,
  socialProviders,
  type Provider,
  type SignInResult,
} from '@/lib/auth';
import { workspaceBranding, type CompanyBranding } from '@/lib/branding';
import { CompanyHeader } from '@/components/CompanyHeader';
import { resolveTheme } from '@/lib/theme';

export default function SignInScreen() {
  const [host, setHost] = useState<string | null>(null);
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [code, setCode] = useState('');
  const [challenge, setChallenge] = useState<string>();
  const [problem, setProblem] = useState<ApiProblem>();
  const [busy, setBusy] = useState(false);
  const [company, setCompany] = useState<CompanyBranding | null>(null);
  const [providers, setProviders] = useState<Provider[]>([]);

  useEffect(() => {
    void session.workspaceHost().then(async (h) => {
      setHost(h);
      if (!h) return;
      setCompany((await workspaceBranding(clientFor(h)))?.company ?? null);
      setProviders(await socialProviders(clientFor(h)).catch(() => []));
    });
  }, []);
  const theme = resolveTheme(
    company?.brand_color ? { primaryColor: company.brand_color } : undefined,
  );

  async function run(action: () => Promise<void>) {
    setBusy(true);
    setProblem(undefined);
    try {
      await action();
    } catch (error) {
      setProblem(error as ApiProblem);
      if (problemCode(error as ApiProblem) === 'two-factor-expired') setChallenge(undefined);
    } finally {
      setBusy(false);
    }
  }

  const api = host ? clientFor(host) : undefined;

  function after(result: SignInResult | null) {
    if (!result) return;
    if (result.status === 'two_factor_required') setChallenge(result.challengeToken);
    else router.replace(result.status === 'two_factor_setup_required' ? '/two-factor-setup' : '/');
  }

  const onPassword = () =>
    run(async () => {
      if (!api) return;
      after(await signIn(api, session, identifier.trim(), password));
    });

  const onProvider = (provider: Provider) =>
    run(async () => {
      if (!api) return;
      after(
        await signInWithProvider(api, session, provider, async (url, returnUrl) => {
          const result = await WebBrowser.openAuthSessionAsync(url, returnUrl);
          return result.type === 'success' ? result.url : null;
        }),
      );
    });

  const onCode = () =>
    run(async () => {
      if (!api || !challenge) return;
      await completeTwoFactor(api, session, challenge, code.trim());
      router.replace('/');
    });

  return (
    <View style={screen.root}>
      <Stack.Screen options={{ title: 'Sign in' }} />
      <CompanyHeader company={company} fallbackName={host ?? ''} theme={theme} />
      <Message text={problem?.errors ? Object.values(problem.errors)[0]?.[0] : problem?.detail} />
      {challenge ? (
        <>
          <Text style={screen.title}>Enter your code</Text>
          <Text style={screen.intro}>
            Type the 6-digit code from your authenticator app, or one of your recovery codes.
          </Text>
          <Field
            label="Code"
            value={code}
            onChangeText={setCode}
            autoCapitalize="characters"
            textContentType="oneTimeCode"
          />
          <PrimaryButton title="Sign in" busy={busy} onPress={() => void onCode()} />
        </>
      ) : (
        <>
          {providers.map((p) => (
            <Pressable
              key={p}
              accessibilityRole="button"
              onPress={() => void onProvider(p)}
              disabled={busy}
              style={{
                minHeight: 48,
                borderRadius: 8,
                borderWidth: 1,
                borderColor: '#cbd5e1',
                alignItems: 'center',
                justifyContent: 'center',
                marginBottom: 10,
              }}
            >
              <Text style={{ fontSize: 16, fontWeight: '600' }}>
                Continue with {p === 'google' ? 'Google' : 'Microsoft'}
              </Text>
            </Pressable>
          ))}
          {providers.length > 0 ? (
            <Text style={[screen.intro, { textAlign: 'center' }]}>or with your password</Text>
          ) : null}
          <Field
            label="Email or cell number"
            value={identifier}
            onChangeText={setIdentifier}
            autoCapitalize="none"
            autoCorrect={false}
            textContentType="username"
          />
          <Field
            label="Password"
            value={password}
            onChangeText={setPassword}
            secureTextEntry
            textContentType="password"
          />
          <PrimaryButton title="Continue" busy={busy} onPress={() => void onPassword()} />
          <Pressable accessibilityRole="link" onPress={() => router.replace('/workspace')}>
            <Text style={screen.intro}>Use another workspace</Text>
          </Pressable>
        </>
      )}
    </View>
  );
}

import { useEffect, useState } from 'react';
import { router, Stack } from 'expo-router';
import { Pressable, Text, View } from 'react-native';
import { problemCode, type ApiProblem } from '@uwh/api-client';
import { Field, Message, PrimaryButton, screen } from '@/components/Form';
import { clientFor, session } from '@/lib/api';
import { completeTwoFactor, signIn } from '@/lib/auth';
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

  useEffect(() => {
    void session.workspaceHost().then(async (h) => {
      setHost(h);
      if (h) setCompany((await workspaceBranding(clientFor(h)))?.company ?? null);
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

  const onPassword = () =>
    run(async () => {
      if (!api) return;
      const result = await signIn(api, session, identifier.trim(), password);
      if (result.status === 'two_factor_required') setChallenge(result.challengeToken);
      else
        router.replace(result.status === 'two_factor_setup_required' ? '/two-factor-setup' : '/');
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

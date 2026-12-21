import { useEffect, useState } from 'react';
import { Linking, ScrollView, Text, View } from 'react-native';
import { router, Stack } from 'expo-router';
import { asProblem } from '@uwh/api-client';
import { Field, Message, PrimaryButton, screen } from '@/components/Form';
import { clientFor, session } from '@/lib/api';

interface Enrolment {
  secret: string;
  otpauth_uri: string;
}

/** Two-step set-up on the phone: open the authenticator app, confirm, save recovery codes. */
export default function TwoFactorSetupScreen() {
  const [enrolment, setEnrolment] = useState<Enrolment>();
  const [code, setCode] = useState('');
  const [codes, setCodes] = useState<string[]>();
  const [message, setMessage] = useState<string>();
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    void session.workspaceHost().then(async (host) => {
      if (!host) return;
      const { data, error } = await clientFor(host).POST('/me/two-factor');
      if (data) setEnrolment((data as unknown as { data: Enrolment }).data);
      else setMessage(asProblem(error)?.detail ?? 'Something went wrong.');
    });
  }, []);

  async function confirm() {
    const host = await session.workspaceHost();
    if (!host) return;
    setBusy(true);
    const { data, error } = await clientFor(host).POST('/me/two-factor/confirm', {
      body: { code: code.trim() },
    });
    setBusy(false);
    if (data)
      setCodes((data as unknown as { data: { recovery_codes: string[] } }).data.recovery_codes);
    else setMessage(asProblem(error)?.detail ?? 'That code didn’t work.');
  }

  return (
    <ScrollView contentContainerStyle={screen.root}>
      <Stack.Screen options={{ title: 'Two-step sign-in' }} />
      {codes ? (
        <>
          <Text style={screen.title}>Save your recovery codes</Text>
          <Text style={screen.intro}>
            Each one signs you in once if you lose your phone. You won’t see them again.
          </Text>
          <View accessibilityLabel="Recovery codes">
            {codes.map((c) => (
              <Text key={c} selectable style={{ fontFamily: 'monospace', fontSize: 16 }}>
                {c}
              </Text>
            ))}
          </View>
          <PrimaryButton title="I’ve saved my codes" onPress={() => router.replace('/')} />
        </>
      ) : (
        <>
          <Text style={screen.title}>Set up two-step sign-in</Text>
          <Text style={screen.intro}>
            Your workspace asks for a code from an authenticator app each time you sign in.
          </Text>
          <Message text={message} />
          {enrolment ? (
            <>
              <PrimaryButton
                title="Add to my authenticator app"
                onPress={() => void Linking.openURL(enrolment.otpauth_uri)}
              />
              <Text style={screen.intro} selectable>
                Or type this key in the app: {enrolment.secret}
              </Text>
              <Field
                label="6-digit code from the app"
                value={code}
                onChangeText={setCode}
                keyboardType="number-pad"
              />
              <PrimaryButton title="Turn on" busy={busy} onPress={() => void confirm()} />
            </>
          ) : null}
        </>
      )}
    </ScrollView>
  );
}

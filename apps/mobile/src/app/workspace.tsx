import { useState } from 'react';
import { router, Stack } from 'expo-router';
import { Text, View } from 'react-native';
import { Field, Message, PrimaryButton, screen } from '@/components/Form';
import { clientFor, platformDomain, session } from '@/lib/api';
import { normaliseWorkspace } from '@/lib/workspace';

/** First run: which workspace to sign in to. */
export default function WorkspaceScreen() {
  const [value, setValue] = useState('');
  const [error, setError] = useState<string>();
  const [busy, setBusy] = useState(false);

  async function next() {
    const host = normaliseWorkspace(value, platformDomain);
    if (!host) {
      setError('Type your workspace name, like ekasi-it-solutions, or its full web address.');
      return;
    }
    setBusy(true);
    setError(undefined);
    const { data } = await clientFor(host)
      .GET('/workspace')
      .catch(() => ({ data: undefined }));
    setBusy(false);
    if (!data) {
      setError('We couldn’t find that workspace. Check the name and try again.');
      return;
    }
    await session.setWorkspaceHost(host);
    router.replace('/sign-in');
  }

  return (
    <View style={screen.root}>
      <Stack.Screen options={{ title: 'Your workspace' }} />
      <Text style={screen.title}>Which workspace?</Text>
      <Text style={screen.intro}>
        It’s the first part of the web address you use, for example ekasi-it-solutions.
      </Text>
      <Message text={error} />
      <Field
        label="Workspace"
        value={value}
        onChangeText={setValue}
        autoCapitalize="none"
        autoCorrect={false}
      />
      <PrimaryButton title="Next" busy={busy} onPress={() => void next()} />
    </View>
  );
}

import { useEffect, useState } from 'react';
import { Stack, useLocalSearchParams } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { resolveTheme } from '@/lib/theme';
import { clientFor, session } from '@/lib/api';
import {
  dueLabel,
  jobDetail,
  plainMentions,
  statusesFor,
  type JobDetail,
  type Status,
} from '@/lib/jobs';
import {
  changeStatus as changeStatusOffline,
  comment as commentOffline,
  savedJob,
} from '@/lib/offline';

/** One job on the phone: status in one tap, and the conversation. */
export default function JobScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const [job, setJob] = useState<JobDetail | null>(null);
  const [statuses, setStatuses] = useState<Status[]>([]);
  const [comment, setComment] = useState('');
  const [message, setMessage] = useState<string>();
  const theme = resolveTheme();

  const [reload, setReload] = useState(0);

  useEffect(() => {
    void (async () => {
      const host = await session.workspaceHost();
      if (!host || !id) return;
      const api = clientFor(host);
      const detail = await jobDetail(api, id).catch(() => null);
      if (detail) {
        setJob(detail);
        setStatuses(await statusesFor(api, detail).catch(() => []));
        return;
      }
      // No signal: the copy saved on this phone.
      const saved = await savedJob(id);
      setJob(saved.job);
      setStatuses(saved.statuses);
      if (saved.job)
        setMessage('No signal: this is the saved copy. Changes are sent when you’re back online.');
    })();
  }, [id, reload]);

  async function changeStatus(key: string) {
    const host = await session.workspaceHost();
    const status = statuses.find((s) => s.key === key);
    if (!host || !job || !status) return;
    const result = await changeStatusOffline(clientFor(host), job, status);
    setJob(result.job);
    if (result.queued)
      setMessage(`Saved on this phone: “${status.name}” is sent when you’re back online.`);
    else if (result.error)
      setMessage('That didn’t work. You may not be allowed to change this job.');
  }

  async function send() {
    const host = await session.workspaceHost();
    if (!host || !job || comment.trim() === '') return;
    const result = await commentOffline(clientFor(host), job, comment.trim());
    if (result.queued) {
      setComment('');
      setMessage('No signal: your comment is saved and sent when you’re back online.');
    } else if (result.ok) {
      setComment('');
      setReload((n) => n + 1);
    } else {
      setMessage('Your comment wasn’t sent. Try again.');
    }
  }

  if (!job) {
    return (
      <View style={[css.screen, { backgroundColor: theme.colors.background }]}>
        <Text style={{ color: theme.colors.textMuted }}>Loading…</Text>
      </View>
    );
  }

  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.screen}
    >
      <Stack.Screen options={{ title: job.reference }} />
      <Text style={[css.title, { color: theme.colors.text }]}>{job.title}</Text>
      <Text style={{ color: job.overdue ? theme.colors.danger : theme.colors.textMuted }}>
        {dueLabel(job)}
      </Text>
      {job.description ? (
        <Text style={[css.body, { color: theme.colors.text }]}>{job.description}</Text>
      ) : null}
      {message ? (
        <Text accessibilityRole="alert" style={{ color: theme.colors.danger }}>
          {message}
        </Text>
      ) : null}

      <Text style={[css.label, { color: theme.colors.textMuted }]}>Status</Text>
      <View style={css.chips}>
        {(statuses.length > 0
          ? statuses
          : [{ key: job.status, name: job.status_name, category: job.status_category }]
        ).map((s) => (
          <Pressable
            key={s.key}
            accessibilityRole="button"
            accessibilityState={{ selected: s.key === job.status, disabled: !job.can.update }}
            disabled={!job.can.update || s.key === job.status}
            onPress={() => void changeStatus(s.key)}
            style={[
              css.chip,
              { borderColor: theme.colors.border },
              s.key === job.status ? { backgroundColor: theme.colors.brand } : null,
            ]}
          >
            <Text
              style={{
                color: s.key === job.status ? theme.colors.brandContrast : theme.colors.text,
                fontWeight: '600',
              }}
            >
              {s.name}
            </Text>
          </Pressable>
        ))}
      </View>

      <Text style={[css.label, { color: theme.colors.textMuted }]}>Conversation</Text>
      {job.comments.map((c) => (
        <View
          key={c.id}
          style={[
            css.comment,
            {
              backgroundColor: c.internal ? '#FFFBEB' : theme.colors.surface,
              borderColor: theme.colors.border,
            },
          ]}
        >
          <Text style={{ color: theme.colors.textMuted, fontSize: 12 }}>
            {c.author.name ?? 'Someone'}
            {c.internal ? ' · Internal note' : ''}
          </Text>
          <Text style={{ color: theme.colors.text }}>
            {c.deleted ? 'Removed' : plainMentions(c.body ?? '')}
          </Text>
        </View>
      ))}
      {job.can.comment ? (
        <View style={css.reply}>
          <TextInput
            accessibilityLabel="Comment"
            placeholder="Write an update"
            value={comment}
            onChangeText={setComment}
            multiline
            style={[css.input, { borderColor: theme.colors.border, color: theme.colors.text }]}
          />
          <Pressable
            accessibilityRole="button"
            onPress={() => void send()}
            style={[css.send, { backgroundColor: theme.colors.brand }]}
          >
            <Text style={{ color: theme.colors.brandContrast, fontWeight: '700' }}>Send</Text>
          </Pressable>
        </View>
      ) : null}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  screen: { padding: 16, gap: 12 },
  title: { fontSize: 20, fontWeight: '700' },
  body: { fontSize: 15, lineHeight: 22 },
  label: { fontSize: 13, fontWeight: '600', marginTop: 8 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: {
    borderWidth: 1,
    borderRadius: 20,
    paddingHorizontal: 14,
    paddingVertical: 10,
    minHeight: 44,
    justifyContent: 'center',
  },
  comment: { borderWidth: 1, borderRadius: 10, padding: 10, gap: 4 },
  reply: { gap: 8 },
  input: { borderWidth: 1, borderRadius: 10, padding: 10, minHeight: 72, textAlignVertical: 'top' },
  send: { borderRadius: 10, alignItems: 'center', paddingVertical: 12, minHeight: 44 },
});

import Ionicons from '@expo/vector-icons/Ionicons';
import { Pressable, Text, View } from 'react-native';
import type { Theme } from '@uwh/design-tokens';
import type { JobTask } from '@/lib/jobs';
import { Avatar } from '@/components/Avatar';

/** One task with a big tick box (48 pt touch target), its due date and owner. */
export function TaskRow({
  task,
  theme,
  canTick,
  onTick,
  showJob,
}: {
  task: JobTask;
  theme: Theme;
  canTick: boolean;
  onTick: () => void;
  showJob?: boolean;
}) {
  const due = task.due_at
    ? new Date(task.due_at).toLocaleString('en-ZA', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
      })
    : null;
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 8 }}>
      <Pressable
        accessibilityRole="checkbox"
        accessibilityState={{ checked: task.done, disabled: !canTick }}
        accessibilityLabel={task.title}
        disabled={!canTick}
        onPress={onTick}
        hitSlop={8}
        style={{
          width: 32,
          height: 32,
          alignItems: 'center',
          justifyContent: 'center',
          opacity: canTick ? 1 : 0.5,
        }}
      >
        <Ionicons
          name={task.done ? 'checkbox' : 'square-outline'}
          size={28}
          color={task.done ? theme.colors.brand : theme.colors.textMuted}
        />
      </Pressable>
      <View style={{ flex: 1, gap: 2 }}>
        <Text
          style={{
            color: task.done ? theme.colors.textMuted : theme.colors.text,
            fontSize: 16,
            fontWeight: task.done ? '400' : '600',
            textDecorationLine: task.done ? 'line-through' : 'none',
          }}
        >
          {task.title}
        </Text>
        {showJob && task.job ? (
          <Text style={{ color: theme.colors.textMuted, fontSize: 13 }}>
            {task.job.reference} · {task.job.title}
          </Text>
        ) : null}
        {due && !task.done ? (
          <Text
            style={{
              color: task.overdue ? theme.colors.danger : theme.colors.textMuted,
              fontSize: 13,
              fontWeight: task.overdue ? '700' : '400',
            }}
          >
            {task.overdue ? 'Late · ' : 'Due '}
            {due}
          </Text>
        ) : null}
        {task.done && task.done_by ? (
          <Text style={{ color: theme.colors.textMuted, fontSize: 12 }}>
            Done by {task.done_by}
          </Text>
        ) : null}
      </View>
      {task.owner ? <Avatar name={task.owner.name} size={28} /> : null}
    </View>
  );
}

import { useRef, useState } from 'react';
import { useNavigate } from 'react-router';
import { Button, Card } from '../../components/ui';
import { draftFromText, draftFromVoice, type DraftResult } from '../../lib/drafts';
import { useSubmit } from '../../lib/forms';
import { FormMessage } from '../auth/AuthLayout';

const example =
  'When a new urgent ticket comes in, give it to the least busy technician, tell the client we are on it, and if it is not closed in 4 working hours tell the support lead.';

/**
 * "Describe it": type or say what should happen and Claude drafts the workflow.
 * The draft opens in the builder; it never runs until someone checks it and switches it on.
 */
export function DescribeCard({
  companyId,
  workflowId,
  compact = false,
}: {
  companyId?: string;
  workflowId?: string;
  compact?: boolean;
}) {
  const navigate = useNavigate();
  const form = useSubmit();
  const [text, setText] = useState('');
  const [recording, setRecording] = useState(false);
  const recorder = useRef<MediaRecorder | null>(null);
  const chunks = useRef<Blob[]>([]);
  const canRecord =
    typeof window !== 'undefined' && 'MediaRecorder' in window && !!navigator.mediaDevices;
  const target = { companyId, workflowId };

  async function done(run: () => Promise<DraftResult>) {
    const result = await form.run(run);
    if (result)
      navigate(result.builder_url, { state: { drafted: result.transcript, at: Date.now() } });
  }

  async function startRecording() {
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
    const r = new MediaRecorder(stream);
    chunks.current = [];
    r.ondataavailable = (e) => chunks.current.push(e.data);
    r.onstop = () => {
      stream.getTracks().forEach((t) => t.stop());
      const blob = new Blob(chunks.current, { type: r.mimeType || 'audio/webm' });
      void done(() => draftFromVoice(blob, target));
    };
    recorder.current = r;
    r.start();
    setRecording(true);
  }

  function stopRecording() {
    recorder.current?.stop();
    setRecording(false);
  }

  return (
    <div data-guide={compact ? undefined : 'describe'}>
      <Card title={compact ? 'Ask for a change' : 'Describe it and Claude drafts it'}>
        <div className="flex flex-col gap-2">
          {compact ? null : (
            <p className="text-sm text-text-muted">
              Say what should happen in your own words. Claude drafts the steps; you check them,
              test, then switch it on. Only your words and your company’s terms are sent, never
              client details.
            </p>
          )}
          <textarea
            aria-label={compact ? 'What should change?' : 'What should happen?'}
            rows={compact ? 2 : 3}
            value={text}
            onChange={(e) => setText(e.target.value)}
            placeholder={
              compact ? 'For example: also tell the client when the job is closed' : example
            }
            className="rounded-md border border-border bg-surface p-2 text-sm"
          />
          <FormMessage
            message={
              form.message ??
              form.fieldErrors.text ??
              form.fieldErrors.audio ??
              form.fieldErrors.attachment_id
            }
          />
          <div className="flex flex-wrap items-center gap-2">
            <Button
              type="button"
              loading={form.busy && !recording}
              disabled={text.trim().length < 10}
              onClick={() => void done(() => draftFromText(text, target))}
            >
              {compact ? 'Draft the change' : 'Draft it'}
            </Button>
            {canRecord ? (
              <Button
                type="button"
                variant="secondary"
                onClick={() => void (recording ? stopRecording() : startRecording())}
              >
                {recording ? '■ Stop and draft' : '🎙 Say it'}
              </Button>
            ) : null}
            <label className="cursor-pointer text-sm underline">
              Upload a voice note
              <input
                type="file"
                accept="audio/*"
                className="sr-only"
                onChange={(e) => {
                  const f = e.target.files?.[0];
                  if (f) void done(() => draftFromVoice(f, target));
                }}
              />
            </label>
            {recording ? (
              <span role="status" className="text-sm text-danger">
                Recording…
              </span>
            ) : null}
          </div>
        </div>
      </Card>
    </div>
  );
}
